<?php

namespace App\Support;

use Illuminate\Support\Collection;
use InvalidArgumentException;

/**
 * A dashboard user's own arrangement of the game data: group, work out, keep and sort steps, checked against
 * config/recipes.php and run over hp.games. Totals and averages only, never a player's or a game's rows.
 *
 * Steps, in the order they run:
 *   { do: group, by: [hero, ...] }                    first, once; none is one row of everything
 *   { do: work_out, columns: [win_rate, ...] }
 *   { do: math, key: math_1, parts: [{ col: win_rate }, { op: - }, { num: 50 }] }   a column of their own (RecipeMath)
 *   { do: each_level, by: win_rate, direction: desc|asc }   with the level_build grouping: from each level 1 talent, the
 *                                                     best at 4 among games with it, then at 7 with both, up to 20
 *   { do: sort, by: games, direction: desc|asc }
 *   { do: keep, how: top, count: 7 }
 *   { do: keep, how: one_per, by: [talent_1, ...] }   the first of each, in the current order
 *   { do: keep, how: at_least|at_most, column: win_rate, value: 50 }
 *
 * compare: { who: everyone|player|same, player, filters } puts a second set of games beside the first, matched on the
 * grouping. Each column then has other_<column> (theirs) and diff_<column> (the first less theirs) to sort and keep by.
 */
class Recipe
{
    /** @var array<int, string> */
    private array $groups = [];

    /** @var array<int, string> worked out so far */
    private array $columns = ['games', 'win_rate'];

    /** @var array<int, string> shown, games always */
    private array $shown = [];

    /** @var array<int, array<string, mixed>> */
    private array $steps = [];

    private int $minGames;

    /** The most rows a Keep has left, null before a Keep: top */
    private ?int $rowsLeft = null;

    private bool $winChance = false;

    /** Its each_level step has run, or it needs none */
    private bool $levelsPicked = true;

    /** @var array<string, RecipeMath> by column */
    private array $math = [];

    /** @var array{who: string, player?: array, filters: array}|null */
    private ?array $compare = null;

    /**
     * @param  bool  $oneHero  The filters pick a hero
     * @param  bool  $player  One player's games, not everyone's
     *
     * @throws InvalidArgumentException with a message for the user
     */
    public function __construct(array $input, private bool $oneHero, private bool $player = false)
    {
        $steps = $input['steps'] ?? null;
        if (! is_array($steps) || ! array_is_list($steps) || count($steps) > config('recipes.max_steps')) {
            throw new InvalidArgumentException('A recipe has up to '.config('recipes.max_steps').' steps.');
        }

        $floor = config('recipes.min_games.'.($player ? 'player' : 'global'));
        $minGames = $input['min_games'] ?? $floor['default'];
        if (filter_var($minGames, FILTER_VALIDATE_INT) === false || $minGames < $floor['lowest'] || $minGames > 1_000_000) {
            throw new InvalidArgumentException('Minimum games is a number from '.$floor['lowest'].'.');
        }
        $this->minGames = (int) $minGames;

        $this->compare = $this->comparison($input['compare'] ?? null);

        foreach ($steps as $index => $step) {
            $this->steps[] = match (is_array($step) ? $step['do'] ?? null : null) {
                'group' => $this->groupStep($step, $index),
                'work_out' => $this->workOutStep($step),
                'math' => $this->mathStep($step),
                'each_level' => $this->eachLevelStep($step),
                'sort' => $this->sortStep($step),
                'keep' => $this->keepStep($step),
                default => throw new InvalidArgumentException('Step '.($index + 1).' is not one a recipe takes.'),
            };
        }

        if (! $this->levelsPicked) {
            throw new InvalidArgumentException('A build level by level needs a step for what makes a talent the best at each level.');
        }
        $this->shown = array_values(array_unique(['games', ...($this->shown ?: ['win_rate'])]));
        if (count($this->shown) > config('recipes.max_columns')) {
            throw new InvalidArgumentException('A recipe works out up to '.config('recipes.max_columns').' columns, games included.');
        }
        if (isset($this->compare['filters']['hero']) && $this->hasHero()) {
            throw new InvalidArgumentException('Comparing with another hero needs a grouping without heroes or talents.');
        }
    }

    private function comparison(mixed $compare): ?array
    {
        if ($compare === null) {
            return null;
        }
        $who = is_array($compare) ? $compare['who'] ?? null : null;
        if (! in_array($who, $this->player ? ['everyone', 'player', 'same'] : ['everyone', 'player'], true)) {
            throw new InvalidArgumentException('Pick whose games to compare with.');
        }

        $filters = $compare['filters'] ?? [];
        if (! is_array($filters) || array_diff(array_keys($filters), config('recipes.compare_filters.'.($who === 'everyone' ? 'everyone' : 'player')))) {
            throw new InvalidArgumentException('The comparison\'s filters are not valid.');
        }
        $filters = array_filter($filters, fn ($value) => $value !== null && $value !== '' && $value !== []);
        if (isset($filters['previous_patch'])) {
            // Goes by the card's own timeframe, which a player's games have none of
            if ($filters['previous_patch'] !== true || $this->player) {
                throw new InvalidArgumentException('The comparison\'s filters are not valid.');
            }
            unset($filters['timeframe'], $filters['timeframe_type']);
        }
        ksort($filters);

        $player = $compare['player'] ?? null;
        if ($who === 'player') {
            if (! self::isPlayer($player)) {
                throw new InvalidArgumentException('Pick the player to compare with.');
            }

            return ['who' => $who, 'player' => ['battletag' => $player['battletag'], 'blizz_id' => (int) $player['blizz_id'], 'region' => (int) $player['region']], 'filters' => $filters];
        }

        return ['who' => $who, 'filters' => $filters];
    }

    /** { battletag, blizz_id, region }, as cards keep a player */
    public static function isPlayer(mixed $player): bool
    {
        return is_array($player) && ! array_diff(array_keys($player), ['battletag', 'blizz_id', 'region']) && count($player) === 3
            && is_string($player['battletag']) && $player['battletag'] !== '' && mb_strlen($player['battletag']) <= 100
            && filter_var($player['blizz_id'], FILTER_VALIDATE_INT) !== false
            && filter_var($player['region'], FILTER_VALIDATE_INT) !== false;
    }

    /** What a comparison adds for a column: theirs, and the difference unless it's games or a range */
    private static function comparable(string $column): array
    {
        if ($column === 'confidence' || self::isMath($column)) {
            return [];
        }

        return in_array($column, ['games', 'win_chance_games', 'win_chance_confidence'], true) ? ['other_'.$column] : ['other_'.$column, 'diff_'.$column];
    }

    /** A column of the user's own math */
    public static function isMath(string $column): bool
    {
        return (bool) preg_match('/^math_[1-9]\d?$/D', $column);
    }

    /** Columns with what the comparison adds after each */
    private function withCompared(array $columns): array
    {
        return $this->compare ? array_merge(...array_map(fn ($column) => [$column, ...self::comparable($column)], $columns)) : $columns;
    }

    /** A column's name in the query: m_ its own, o_ the comparison's, d_ the difference */
    public static function alias(string $column): string
    {
        return match (true) {
            str_starts_with($column, 'other_') => 'o_'.substr($column, 6),
            str_starts_with($column, 'diff_') => 'd_'.substr($column, 5),
            default => 'm_'.$column,
        };
    }

    /** What the editor offers: names, titles and limits, without the SQL */
    public static function editorOptions(): array
    {
        return [
            'groups' => array_map(fn ($group) => ['title' => $group['title'], 'hero' => $group['hero'] ?? false, 'ordered' => $group['ordered'] ?? false, 'by_level' => $group['by_level'] ?? false, 'each' => isset($group['each'])], config('recipes.groups')),
            'columns' => array_map(fn ($column) => ['title' => $column['title'], 'format' => $column['format'], 'win_chance' => isset($column['win_chance'])]
                + array_intersect_key($column, ['stat' => true, 'stat_title' => true, 'of' => true, 'player' => true]), config('recipes.columns')),
            'compared' => array_map(fn ($column) => self::comparable($column), array_combine(array_keys(config('recipes.columns')), array_keys(config('recipes.columns')))),
            'min_games' => config('recipes.min_games'),
            'compare_filters' => config('recipes.compare_filters'),
        ] + collect(config('recipes'))->only(['max_groups', 'max_steps', 'max_columns', 'max_math', 'max_math_parts', 'max_rows', 'max_most_played', 'max_win_chance_rows', 'max_design_rows', 'max_design_pieces'])->all();
    }

    /** The recipe in one form, whatever the input's extras. As text: the order of its steps is part of the question */
    public function toJson(): string
    {
        return json_encode(['steps' => $this->steps, 'min_games' => $this->minGames] + ($this->compare ? ['compare' => $this->compare] : []));
    }

    /** @return array<int, string> */
    public function groups(): array
    {
        return $this->groups;
    }

    /** @return array<int, string> */
    public function columns(): array
    {
        return $this->withCompared($this->shown);
    }

    public function compare(): ?array
    {
        return $this->compare;
    }

    public function minGames(): int
    {
        return $this->minGames;
    }

    private function groupStep(array $step, int $index): array
    {
        if ($index !== 0) {
            throw new InvalidArgumentException('Group by is the first step, once.');
        }
        $by = $this->names($step['by'] ?? null, array_keys(config('recipes.groups')), 'Group by');
        if (count($by) > config('recipes.max_groups')) {
            throw new InvalidArgumentException('Group by takes up to '.config('recipes.max_groups').' things.');
        }
        if (array_filter($by, fn ($group) => config("recipes.groups.$group.by_level"))) {
            if (count($by) > 1 || ! $this->oneHero) {
                throw new InvalidArgumentException('A build level by level is for one hero, with nothing else to group by.');
            }
            $this->levelsPicked = false;
        }
        if ($each = array_filter($by, fn ($group) => config("recipes.groups.$group.each"))) {
            if (count($each) > 1) {
                throw new InvalidArgumentException('Group by allies or enemies, not both.');
            }
            // A row for every hero with or against every hero is a lot of reading
            if (! $this->oneHero && (! $this->player || ($this->compare['who'] ?? null) === 'everyone')) {
                throw new InvalidArgumentException('Everyone\'s allies and enemies are for one hero: pick it in the card\'s options, or link a Hero Picker.');
            }
        }
        $this->groups = $by;

        return ['do' => 'group', 'by' => $by];
    }

    private function workOutStep(array $step): array
    {
        $columns = $this->names($step['columns'] ?? null, array_keys(config('recipes.columns')), 'Work out');
        foreach ($columns as $column) {
            if ($column === 'vs_hero' && ! ($this->hasHero() ? $this->groups !== ['hero'] : $this->oneHero && $this->groups)) {
                throw new InvalidArgumentException("\"vs the Hero's Average\" needs a hero, and something else to group by.");
            }
            if (config("recipes.columns.$column.player") && ! $this->player) {
                throw new InvalidArgumentException('MMR Change is for one player\'s games.');
            }
            if (config("recipes.columns.$column.sql") && $this->byLevel()) {
                throw new InvalidArgumentException('A build level by level works out averages only.');
            }
            if (config("recipes.columns.$column.win_chance")) {
                $most = config('recipes.max_win_chance_rows');
                if ($this->groups !== ['build'] || $this->rowsLeft === null || $this->rowsLeft > $most) {
                    throw new InvalidArgumentException("Win chance is for full builds, after a step that keeps the top $most or fewer.");
                }
                $this->winChance = true;
            }
        }
        $this->columns = array_values(array_unique([...$this->columns, ...$columns]));
        $this->shown = array_values(array_unique([...$this->shown, ...$columns]));

        return ['do' => 'work_out', 'columns' => $columns];
    }

    /** Its name and how it shows are only for the card */
    private function mathStep(array $step): array
    {
        $key = $step['key'] ?? null;
        if (! is_string($key) || ! self::isMath($key) || isset($this->math[$key])) {
            throw new InvalidArgumentException('Calculate: the column is not valid.');
        }
        if (! is_string($step['name'] ?? '') || mb_strlen($step['name'] ?? '') > 40 || ! in_array($step['format'] ?? 'number', ['number', 'percent'], true)) {
            throw new InvalidArgumentException('A column\'s name is up to 40 characters.');
        }
        if (count($this->math) >= config('recipes.max_math')) {
            throw new InvalidArgumentException('A recipe calculates up to '.config('recipes.max_math').' columns.');
        }

        $this->math[$key] = new RecipeMath($step['parts'] ?? null, $this->withCompared($this->columns));
        $this->columns[] = $key;
        $this->shown[] = $key;

        return ['do' => 'math', 'key' => $key, 'parts' => $this->math[$key]->parts()];
    }

    /** Before it, rows are every path up to a level; after it, one build for each level 1 talent */
    private function eachLevelStep(array $step): array
    {
        if ($this->levelsPicked) {
            throw new InvalidArgumentException('Best at each level is for a build level by level, once.');
        }
        $this->levelsPicked = true;
        $sort = $this->sortStep($step);

        return ['do' => 'each_level', 'by' => $sort['by'], 'direction' => $sort['direction']];
    }

    private function sortStep(array $step): array
    {
        $this->afterLevels('Sort');
        $ordered = array_filter($this->groups, fn ($group) => config("recipes.groups.$group.ordered"));
        $by = $this->names([$step['by'] ?? null], [...$this->withCompared($this->columns), ...$ordered], 'Sort')[0];
        $direction = $step['direction'] ?? 'desc';
        if (! in_array($direction, ['asc', 'desc'], true)) {
            throw new InvalidArgumentException('Sort is high or low first.');
        }

        return ['do' => 'sort', 'by' => $by, 'direction' => $direction];
    }

    private function keepStep(array $step): array
    {
        $how = $step['how'] ?? null;
        if (in_array($how, ['top', 'most_played', 'one_per'], true)) {
            $this->afterLevels('Keep');
        }
        if ($how === 'top') {
            $count = filter_var($step['count'] ?? null, FILTER_VALIDATE_INT);
            if ($count === false || $count < 1 || $count > config('recipes.max_rows')) {
                throw new InvalidArgumentException('Keep the top 1 to '.config('recipes.max_rows').'.');
            }
            $this->rowsLeft = min($this->rowsLeft ?? $count, $count);

            return ['do' => 'keep', 'how' => 'top', 'count' => $count];
        }
        if ($how === 'most_played') {
            $count = filter_var($step['count'] ?? null, FILTER_VALIDATE_INT);
            if ($count === false || $count < 1 || $count > config('recipes.max_most_played')) {
                throw new InvalidArgumentException('Keep the 1 to '.config('recipes.max_most_played').' most played.');
            }

            return ['do' => 'keep', 'how' => 'most_played', 'of' => $this->names([$step['of'] ?? null], array_keys($this->perColumns()), 'Keep the most played')[0], 'count' => $count];
        }
        if ($how === 'one_per') {
            return ['do' => 'keep', 'how' => 'one_per', 'by' => $this->names($step['by'] ?? null, array_keys($this->perColumns()), 'Keep one per')];
        }
        if ($how === 'at_least' || $how === 'at_most') {
            $column = $this->names([$step['column'] ?? null], $this->withCompared($this->columns), 'Keep')[0];
            $value = $step['value'] ?? null;
            if (! is_numeric($value) || abs((float) $value) > 1e12) {
                throw new InvalidArgumentException('Keep needs a number to compare with.');
            }

            return ['do' => 'keep', 'how' => $how, 'column' => $column, 'value' => (float) $value];
        }

        throw new InvalidArgumentException('Keep is the top rows, the most played, one per something, or rows at least or at most a number.');
    }

    /** Every path is still a row: an order of them, or the first few, would cut builds short */
    private function afterLevels(string $what): void
    {
        if (! $this->levelsPicked) {
            throw new InvalidArgumentException("$what: goes after Best at each level.");
        }
    }

    /** One or more distinct names from a list */
    private function names(mixed $names, array $allowed, string $what): array
    {
        if (! is_array($names) || $names === [] || array_filter($names, fn ($name) => ! is_string($name) || ! in_array($name, $allowed, true))) {
            throw new InvalidArgumentException("$what: pick from what the steps before it have.");
        }

        return array_values(array_unique($names));
    }

    private function hasHero(): bool
    {
        return (bool) array_filter($this->groups, fn ($group) => $group === 'hero' || config("recipes.groups.$group.hero"));
    }

    /** Key column => its SQL: the hero first, then each grouping's. */
    private function keys(): array
    {
        $keys = $this->hasHero() ? config('recipes.groups.hero.columns') : [];
        foreach ($this->groups as $group) {
            $keys += config("recipes.groups.$group.columns");
        }

        return $keys;
    }

    /** What "one per" can use => its key column: the groupings, and a build's talents one by one */
    private function perColumns(): array
    {
        $columns = [];
        foreach (config('recipes.groups') as $name => $group) {
            if (count($group['columns']) === 1 && isset($this->keys()[array_key_first($group['columns'])])) {
                $columns[$name] = array_key_first($group['columns']);
            }
        }

        return $columns;
    }

    /**
     * Its rows, in their final order: the g_ key columns and m_<column> values.
     *
     * @param  string  $where  The filters on hp.games
     * @param  array<int, int>  $patches  The filters' game_version_ids, oldest patch first
     * @param  string|null  $compareWhere  The comparison's filters
     */
    public function run(string $where, array $patches, ?string $compareWhere = null): Collection
    {
        $winChanceAt = count($this->steps);
        foreach ($this->steps as $index => $step) {
            if ($step['do'] === 'each_level') {
                $paths = AnalyticalDb::rows($this->sql($where, $compareWhere, $patches, array_slice($this->steps, 0, $index), $step))->map(fn ($row) => $row->toArray());

                return $this->finish($this->followLevels($paths, $step), array_slice($this->steps, $index + 1));
            }
            if ($step['do'] === 'work_out' && array_filter($step['columns'], fn ($column) => config("recipes.columns.$column.win_chance"))) {
                $winChanceAt = $index;
                break;
            }
        }

        $sql = $this->sql($where, $compareWhere, $patches, array_slice($this->steps, 0, $winChanceAt));
        $rows = AnalyticalDb::rows($sql)->map(fn ($row) => $row->toArray());

        if (! $this->winChance) {
            return $rows;
        }

        $rows = $this->withWinChance($rows, $where);
        if ($this->compare && $compareWhere !== null) {
            $rows = $this->withWinChance($rows, $compareWhere, 'o_', $this->otherMinGames())->map(fn ($row) => $row + [
                'd_win_chance' => $row['o_win_chance'] === null ? null : round($row['m_win_chance'] - $row['o_win_chance'], 2),
            ]);
        }

        return $this->finish($rows, array_slice($this->steps, $winChanceAt));
    }

    /** Every row of the grouping with its columns worked out, less those under the minimum games */
    private function rowsSql(string $where, array $keys, int $minGames): string
    {
        $conditions = [$where, ...array_filter(array_map(fn ($group) => config("recipes.groups.$group.where"), $this->groups))];
        $select = array_map(fn ($sql, $alias) => "$sql AS $alias", $keys, array_keys($keys));
        $values = [];
        foreach ($this->columns as $column) {
            if ($stat = config("recipes.columns.$column.stat")) {
                $select[] = GlobalStatSql::sum($stat)." AS t_$column";
                $values[] = "t_$column / m_games AS m_$column";
            } elseif ($sql = config("recipes.columns.$column.sql")) {
                $select[] = "$sql AS m_$column";
            }
        }

        // Against the hero's own rows; with one hero picked or no hero at all, against every row
        $hero = isset($keys['g_hero']) ? 'PARTITION BY g_hero' : '';
        // By level, against the hero's games at level 1: every deeper path is in one of those
        $first = $this->byLevel() ? 'If' : '';
        $only = $first ? ', g_level_four = 0' : '';
        // Heroes themselves are a share of everyone's games, a hero's talents and builds of the hero's
        $share = array_filter($this->groups, fn ($group) => config("recipes.groups.$group.hero")) ? $hero : '';
        // A game is in several of the rows of its allies or enemies
        $each = max([1, ...array_map(fn ($group) => config("recipes.groups.$group.each", 1), $this->groups)]);
        $rate = 'm_wins / m_games';
        $margin = "196 * sqrt($rate * (1 - $rate) / m_games)";
        foreach ([
            'win_rate' => "100 * $rate",
            'confidence' => $margin,
            'win_rate_low' => "100 * $rate - $margin",
            'share' => (100 * $each)." * m_games / sum$first(m_games$only) OVER ($share)",
            'vs_hero' => "100 * $rate - 100 * sum$first(m_wins$only) OVER ($hero) / sum$first(m_games$only) OVER ($hero)",
        ] as $column => $expression) {
            if (in_array($column, $this->columns, true)) {
                $values[] = "$expression AS m_$column";
            }
        }

        $sql = 'SELECT '.implode(', ', [...$select, 'count() AS m_games', 'sum(winner) AS m_wins'])
            .' FROM hp.games WHERE '.implode(' AND ', $conditions).($keys ? ' GROUP BY '.implode(', ', array_keys($keys)) : '');
        if ($this->byLevel()) {
            $sql = $this->pathsSql($sql);
        }

        return 'SELECT * FROM (SELECT *, '.implode(', ', $values)." FROM ($sql)) WHERE m_games >= $minGames";
    }

    private function byLevel(): bool
    {
        return (bool) array_filter($this->groups, fn ($group) => config("recipes.groups.$group.by_level"));
    }

    /**
     * Each build's totals counted towards its path at every level it reached, so one read of the games answers all
     * seven levels. A path's levels past its own are 0.
     */
    private function pathsSql(string $builds): string
    {
        $levels = array_map(fn ($level) => 'g_'.$level, array_values(config('recipes.levels')));
        $totals = ['m_games', 'm_wins', ...array_map(fn ($column) => "t_$column", array_filter($this->columns, fn ($column) => config("recipes.columns.$column.stat")))];
        $path = array_map(fn ($level, $index) => "if(p_level > $index, $level, 0) AS p_$index", $levels, array_keys($levels));
        $names = array_map(fn ($level, $index) => "p_$index AS $level", $levels, array_keys($levels));

        return 'SELECT g_hero, '.implode(', ', $names).', '.implode(', ', array_map(fn ($total) => "s_$total AS $total", $totals)).' FROM ('
            .'SELECT g_hero, '.implode(', ', $path).', '.implode(', ', array_map(fn ($total) => "sum($total) AS s_$total", $totals))
            // Up to the first level without a talent
            .' FROM (SELECT *, arrayJoin(range(1, 1 + if(indexOf(['.implode(', ', $levels).'], 0) = 0, 7, indexOf(['.implode(', ', $levels)."], 0) - 1))) AS p_level FROM ($builds))"
            .' GROUP BY g_hero, p_level, '.implode(', ', array_map(fn ($index) => "p_$index", array_keys($levels))).')';
    }

    /**
     * From each level 1 talent, on to the best path a level longer until none has enough games.
     *
     * @param  Collection  $paths  The best next level of each path (sql())
     */
    private function followLevels(Collection $paths, array $step): Collection
    {
        $levels = array_values(config('recipes.levels'));
        $next = [];
        $starts = [];
        foreach ($paths as $row) {
            $path = array_filter(array_map(fn ($level) => (int) $row['g_'.$level], $levels));
            if (count($path) === 1) {
                $starts[] = $row;
            } else {
                $next[implode('-', array_slice($path, 0, -1))] = [implode('-', $path), $row];
            }
        }

        $builds = collect($starts)->map(function ($row) use ($next) {
            $path = (string) (int) $row['g_level_one'];
            while (isset($next[$path])) {
                [$path, $row] = $next[$path];
            }

            return $row;
        });

        return $this->finish($builds->sortByDesc('m_games')->values(), [['do' => 'sort'] + $step]);
    }

    /**
     * One player's games beside everyone's can't share a minimum: few rows of a player's reach a global one. With win
     * chance the rows are a few popular builds, so any they've played show, with their games and range beside them
     */
    private function otherMinGames(): int
    {
        $theyArePlayer = $this->compare['who'] !== 'everyone';

        return match (true) {
            $theyArePlayer === $this->player => $this->minGames,
            $theyArePlayer && $this->winChance => 1,
            $theyArePlayer => min($this->minGames, config('recipes.min_games.player.default')),
            default => max($this->minGames, config('recipes.min_games.global.lowest')),
        };
    }

    /**
     * The query for the steps before win chance.
     *
     * @param  array|null  $eachLevel  That step, when it's next: the best next level of each path, all of them
     */
    private function sql(string $where, ?string $compareWhere, array $patches, array $steps, ?array $eachLevel = null): string
    {
        $keys = $this->keys();
        if ($this->compare && $compareWhere !== null) {
            // One row of everything still needs something to match on
            $keys = $keys ?: ['g_all' => 'materialize(1)'];
            // Win chance's are added after it (withWinChance)
            $extra = array_merge(...array_map(fn ($column) => config("recipes.columns.$column.win_chance") ? [] : self::comparable($column), $this->columns));
            $other = array_filter($extra, fn ($column) => str_starts_with($column, 'other_'));
            $diff = array_diff($extra, $other);
            // Nullable: a row they have none of has no value, not a 0
            $theirs = implode(', ', [...array_keys($keys), ...array_map(fn ($column) => 'toNullable(m_'.substr($column, 6).') AS '.self::alias($column), $other)]);
            $sql = 'SELECT mine.*, '.implode(', ', [
                ...array_map(fn ($column) => 'theirs.'.self::alias($column).' AS '.self::alias($column), $other),
                ...array_map(fn ($column) => 'mine.m_'.substr($column, 5).' - theirs.o_'.substr($column, 5).' AS '.self::alias($column), $diff),
            ]).' FROM ('.$this->rowsSql($where, $keys, $this->minGames).") AS mine LEFT JOIN (SELECT $theirs FROM (".$this->rowsSql($compareWhere, $keys, $this->otherMinGames()).')) AS theirs USING ('.implode(', ', array_keys($keys)).')';
        } else {
            $sql = $this->rowsSql($where, $keys, $this->minGames);
        }

        // Ties go by the order before, then the keys, as the Talents page breaks them
        $order = ['m_games DESC', ...array_keys($keys)];
        $sorts = $ranks = 0;
        foreach ($steps as $step) {
            if ($step['do'] === 'sort') {
                $sorts++;
                $by = in_array($step['by'], $this->groups, true) ? array_key_first(config("recipes.groups.{$step['by']}.columns")) : self::alias($step['by']);
                // Patch ids aren't always in release order
                $by = $by === 'g_patch' ? 'indexOf(['.AnalyticalDb::ints($patches).'], g_patch)' : $by;
                $order = [$by.($step['direction'] === 'asc' ? ' ASC' : ' DESC'), ...$order];
            } elseif ($step['do'] === 'math') {
                $sql = 'SELECT *, '.$this->math[$step['key']]->sql().' AS '.self::alias($step['key'])." FROM ($sql)";
            } elseif ($step['do'] === 'keep' && $step['how'] === 'most_played') {
                $key = $this->perColumns()[$step['of']];
                $rank = 'k_rank_'.(++$ranks);
                $sql = "SELECT * EXCEPT (k_total) FROM (SELECT *, dense_rank() OVER (ORDER BY k_total DESC, $key) AS $rank FROM (SELECT *, sum(m_games) OVER (PARTITION BY $key) AS k_total FROM ($sql))) WHERE $rank <= {$step['count']}";
                // Most played first, after any sort of its own
                array_splice($order, $sorts + $ranks - 1, 0, $rank);
            } elseif ($step['do'] === 'keep') {
                $sql = match ($step['how']) {
                    'top' => "SELECT * FROM ($sql) ORDER BY ".implode(', ', $order).' LIMIT '.$step['count'],
                    'one_per' => "SELECT * FROM ($sql) ORDER BY ".implode(', ', $order).' LIMIT 1 BY '.implode(', ', array_map(fn ($name) => $this->perColumns()[$name], $step['by'])),
                    default => "SELECT * FROM ($sql) WHERE ".self::alias($step['column']).' '.($step['how'] === 'at_least' ? '>=' : '<=').' '.sprintf('%.6F', $step['value']),
                };
            }
        }

        if ($eachLevel) {
            $by = self::alias($eachLevel['by']);
            $levels = array_map(fn ($level) => 'g_'.$level, array_values(config('recipes.levels')));
            // Its path before its own last level; level 1 talents are all kept
            $before = array_map(fn ($level, $index) => $index === 0 ? $level : 'if('.($levels[$index + 1] ?? 0)." != 0, $level, 0)", $levels, array_keys($levels));

            return "SELECT * FROM ($sql) WHERE $by IS NOT NULL ORDER BY $by ".($eachLevel['direction'] === 'asc' ? 'ASC' : 'DESC').', '.implode(', ', $order)
                .' LIMIT 1 BY indexOf(['.implode(', ', $levels).'], 0), '.implode(', ', $before);
        }

        return "SELECT * FROM ($sql) ORDER BY ".implode(', ', $order).' LIMIT '.config($ranks ? 'recipes.max_most_played_rows' : 'recipes.max_rows');
    }

    /** The Talents page's numbers on each build, from these games; none for a build under the minimum games in them */
    private function withWinChance(Collection $rows, string $where, string $alias = 'm_', int $minGames = 0): Collection
    {
        if ($rows->isEmpty()) {
            return $rows;
        }

        $levels = config('recipes.levels');
        $builds = $rows->map(fn ($row) => (object) (['hero' => (int) $row['g_hero']] + collect($levels)->mapWithKeys(fn ($level) => [$level => (int) $row['g_'.$level]])->all()));
        $paths = $builds->map(fn ($build) => [$build->hero, $build->level_one, $build->level_four, $build->level_seven, $build->level_ten])->all();
        $games = AnalyticalDb::rows(BuildWinChance::pathsSql($where, ['hero'], $paths, $builds->pluck('hero')->unique()->values()->all()))
            ->map(fn ($row) => (object) ([
                'level_thirteen' => $row->t13, 'level_sixteen' => $row->t16, 'level_twenty' => $row->t20,
            ] + $row->toArray()))->groupBy('hero');
        $chances = $builds->groupBy('hero')->map(fn ($heroBuilds, $hero) => BuildWinChance::compute($heroBuilds, $games->get($hero, collect())));

        return $rows->map(function ($row, $index) use ($builds, $chances, $levels, $alias, $minGames) {
            $build = $builds[$index];
            $summary = BuildWinChance::summary($chances[$build->hero][implode('-', array_map(fn ($level) => $build->{$level}, $levels))]);
            foreach (config('recipes.columns') as $column => $type) {
                if (isset($type['win_chance'])) {
                    $row[$alias.$column] = $summary['games_played'] < $minGames ? null : $summary[$type['win_chance']];
                }
            }

            return $row;
        });
    }

    /** The steps after win chance, on the few rows left. Sorts are stable, so ties keep the order before */
    private function finish(Collection $rows, array $steps): Collection
    {
        $sorted = in_array('sort', array_column(array_slice($this->steps, 0, count($this->steps) - count($steps)), 'do'), true);
        foreach ($steps as $step) {
            if ($step['do'] === 'sort') {
                $sorted = true;
                // No value goes last either way, as in the query
                [$with, $without] = $rows->partition(fn ($row) => $row[self::alias($step['by'])] !== null);
                $rows = $with->sortBy(fn ($row) => (float) $row[self::alias($step['by'])], SORT_REGULAR, $step['direction'] === 'desc')->values()->concat($without->values());
            } elseif ($step['do'] === 'math') {
                $rows = $rows->map(fn ($row) => $row + [self::alias($step['key']) => $this->math[$step['key']]->value($row)]);
            } elseif ($step['do'] === 'keep' && $step['how'] === 'most_played') {
                $key = $this->perColumns()[$step['of']];
                $rank = $rows->groupBy($key)->map(fn ($of, $id) => [-$of->sum('m_games'), $id])->sort()->keys()->take($step['count'])->flip();
                $rows = $rows->filter(fn ($row) => $rank->has($row[$key]));
                $rows = $sorted ? $rows : $rows->sortBy(fn ($row) => $rank[$row[$key]])->values();
            } elseif ($step['do'] === 'keep') {
                $rows = match ($step['how']) {
                    'top' => $rows->take($step['count']),
                    'one_per' => $rows->unique(fn ($row) => implode('-', array_map(fn ($name) => $row[$this->perColumns()[$name]], $step['by']))),
                    'at_least' => $rows->filter(fn ($row) => $row[self::alias($step['column'])] !== null && $row[self::alias($step['column'])] >= $step['value']),
                    'at_most' => $rows->filter(fn ($row) => $row[self::alias($step['column'])] !== null && $row[self::alias($step['column'])] <= $step['value']),
                };
            }
        }

        return $rows->values();
    }
}
