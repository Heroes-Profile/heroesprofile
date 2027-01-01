<?php

namespace App\Support;

use App\Models\GameType;
use App\Services\GlobalDataService;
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
 *   { do: only, key: only_1, when: { game_length: [20, 25], map: [Sky Temple] }, columns: [win_rate, ...], min_games: 5 }
 *                                                     the same in only some of the games: only_1_win_rate. A row with
 *                                                     fewer of them than its minimum has just their games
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

    /** @var array<string, array{where: string, columns: array<int, string>, min_games: int}> by the step's key */
    private array $only = [];

    /** Every row of the games both teams' MMR is read from: the recipe's own, and the comparison's */
    private array $teamsWhere = [null, null];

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
                'only' => $this->onlyStep($step),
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
        $stat = self::onlyStat($column) ?? $column;
        // Everyone's latest MMR is just whoever played last
        if (in_array($stat, ['confidence', 'mmr'], true) || self::isMath($column)) {
            return [];
        }

        return in_array($stat, ['games', 'win_chance_games', 'win_chance_confidence'], true) ? ['other_'.$column] : ['other_'.$column, 'diff_'.$column];
    }

    /** A column of the user's own math */
    public static function isMath(string $column): bool
    {
        return (bool) preg_match('/^math_[1-9]\d?$/D', $column);
    }

    /** The stat an Only in column is (only_1_win_rate), or null when it isn't one */
    public static function onlyStat(string $column): ?string
    {
        return preg_match('/^only_[1-9]\d?_([a-z0-9_]+)$/D', $column, $match) && in_array($match[1], self::onlyStats(), true) ? $match[1] : null;
    }

    /** Those that make sense for some of a row's games. The rest are against every row, or of full builds */
    private static function onlyStats(): array
    {
        return array_keys(array_filter(config('recipes.columns'), fn ($column, $key) => ! isset($column['win_chance']) && ! in_array($key, ['share', 'share_first', 'vs_hero'], true), ARRAY_FILTER_USE_BOTH));
    }

    /** Whether it counts games, in all of them or only some */
    public static function isCount(string $column): bool
    {
        return (bool) preg_match('/^(other_)?(only_\d+_)?(win_chance_|distinct_)?games$/D', $column);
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
            'groups' => array_map(fn ($group) => ['title' => $group['title'], 'hero' => $group['hero'] ?? false, 'ordered' => $group['ordered'] ?? false, 'by_level' => $group['by_level'] ?? false, 'each' => isset($group['each']), 'teams' => $group['teams'] ?? false, 'player' => $group['player'] ?? false], config('recipes.groups')),
            'columns' => array_map(fn ($column) => ['title' => $column['title'], 'format' => $column['format'], 'win_chance' => isset($column['win_chance']), 'from_games' => isset($column['sql'])]
                + array_intersect_key($column, ['stat' => true, 'stat_title' => true, 'of' => true, 'heading' => true, 'player' => true]), config('recipes.columns')),
            'compared' => array_map(fn ($column) => self::comparable($column), array_combine(array_keys(config('recipes.columns')), array_keys(config('recipes.columns')))),
            'only' => array_map(fn ($only) => ['title' => $only['title']] + (isset($only['lookup']) ? ['lookup' => $only['lookup']]
                : ['values' => array_map(fn ($code, $name) => ['code' => $code, 'name' => $name], array_keys($only['values']), $only['values'])]), config('recipes.only')),
            'only_stats' => self::onlyStats(),
            'min_games' => config('recipes.min_games'),
            'compare_filters' => config('recipes.compare_filters'),
        ] + collect(config('recipes'))->only(['max_groups', 'max_steps', 'max_columns', 'max_only', 'max_math', 'max_math_parts', 'max_rows', 'max_most_played', 'max_win_chance_rows', 'max_design_rows', 'max_design_pieces'])->all();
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
        if ($this->player && $this->needsTeams($by)) {
            throw new InvalidArgumentException('Team MMR Difference is for everyone\'s games, not one player\'s.');
        }
        if (in_array('game', $by, true)) {
            if (! $this->player || $this->compare) {
                throw new InvalidArgumentException('Each Game is for one player\'s games, with nothing to compare them with.');
            }
            // Every row is one game
            $this->minGames = 1;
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

    /** Its name is only for the card */
    private function onlyStep(array $step): array
    {
        $key = $step['key'] ?? null;
        if (! is_string($key) || ! preg_match('/^only_[1-9]\d?$/D', $key) || isset($this->only[$key])) {
            throw new InvalidArgumentException('Only in: the step is not valid.');
        }
        if (! is_string($step['name'] ?? '') || mb_strlen($step['name'] ?? '') > 40) {
            throw new InvalidArgumentException('A name for some of the games is up to 40 characters.');
        }
        if (count($this->only) >= config('recipes.max_only')) {
            throw new InvalidArgumentException('A recipe has up to '.config('recipes.max_only').' Only in steps.');
        }
        if ($this->byLevel()) {
            throw new InvalidArgumentException('A build level by level can\'t use Only in.');
        }
        $columns = $this->names($step['columns'] ?? null, self::onlyStats(), 'Only in');
        if (! $this->player && array_filter($columns, fn ($column) => config("recipes.columns.$column.player"))) {
            throw new InvalidArgumentException('MMR Change is for one player\'s games.');
        }
        $lowest = config('recipes.min_games.'.($this->player ? 'player' : 'global').'.lowest');
        $minGames = filter_var($step['min_games'] ?? $this->minGames, FILTER_VALIDATE_INT);
        if ($minGames === false || $minGames < $lowest || $minGames > 1_000_000) {
            throw new InvalidArgumentException('Minimum games is a number from '.$lowest.'.');
        }

        $when = $step['when'] ?? null;
        if (! is_array($when) || $when === [] || array_diff(array_keys($when), array_keys(config('recipes.only')))) {
            throw new InvalidArgumentException('Only in: pick which games.');
        }
        ksort($when);
        $this->only[$key] = [
            'where' => implode(' AND ', array_map(fn ($of, $values) => $this->onlyWhere($of, $values), array_keys($when), $when)),
            'columns' => $columns,
            'min_games' => $minGames,
        ];
        $made = array_map(fn ($column) => $key.'_'.$column, $columns);
        array_push($this->columns, ...$made);
        array_push($this->shown, ...$made);

        return ['do' => 'only', 'key' => $key, 'when' => $when, 'columns' => $columns, 'min_games' => $minGames];
    }

    /** One of its conditions: games with any of the values */
    private function onlyWhere(string $of, mixed $values): string
    {
        $only = config("recipes.only.$of");
        $known = isset($only['values']) ? array_combine(array_keys($only['values']), array_keys($only['values'])) : null;
        $wrong = fn () => new InvalidArgumentException('Only in: pick which games.');
        if (! is_array($values) || ! array_is_list($values) || $values === [] || count($values) > 200 || array_filter($values, fn ($value) => ! is_string($value) && ! is_int($value))) {
            throw $wrong();
        }
        if (($only['lookup'] ?? null) === 'season') {
            $known = array_combine($values, $values);
            if (array_filter($values, fn ($value) => ! preg_match('/^\d{1,4}$/D', (string) $value))) {
                throw $wrong();
            }
        }
        $data = $known === null ? app(GlobalDataService::class) : null;
        $known ??= match ($only['lookup']) {
            'hero' => $data->getHeroes()->pluck('id', 'name')->all(),
            'role' => $data->getHeroes()->pluck('new_role', 'new_role')->all(),
            'map' => $data->getAllMapsKeyed()->pluck('map_id', 'name')->all(),
            'game_type' => GameType::pluck('type_id', 'short_name')->all(),
        };
        if (array_filter($values, fn ($value) => ! isset($known[$value]))) {
            throw $wrong();
        }
        $ids = array_map(fn ($value) => $known[$value], $values);
        $list = ($only['lookup'] ?? null) === 'role' ? implode(', ', array_map(fn ($role) => "'".addslashes($role)."'", $ids)) : AnalyticalDb::ints($ids);
        $where = isset($only['any']) ? "hasAny({$only['any']}, [$list])" : "{$only['sql']} IN ($list)";

        return isset($only['where']) ? "{$only['where']} AND $where" : $where;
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
    public function run(string $where, array $patches, ?string $compareWhere = null, ?string $teamsWhere = null, ?string $compareTeamsWhere = null): Collection
    {
        $this->teamsWhere = [$teamsWhere, $compareTeamsWhere];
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
            $rows = $this->withWinChance($rows, $compareWhere, 'o_', $this->otherMinGames($this->minGames))->map(fn ($row) => $row + [
                'd_win_chance' => $row['o_win_chance'] === null ? null : round($row['m_win_chance'] - $row['o_win_chance'], 2),
            ]);
        }

        return $this->finish($rows, array_slice($this->steps, $winChanceAt));
    }

    /**
     * Every row of the grouping with its columns worked out, less those under the minimum games.
     *
     * @param  bool  $theirs  The comparison's games
     */
    private function rowsSql(string $where, array $keys, bool $theirs = false): string
    {
        $minGames = $theirs ? $this->otherMinGames($this->minGames) : $this->minGames;
        $conditions = [$where, ...array_filter(array_map(fn ($group) => config("recipes.groups.$group.where"), $this->groups))];
        $select = array_map(fn ($sql, $alias) => "$sql AS $alias", $keys, array_keys($keys));
        $values = [];
        foreach ($this->columns as $column) {
            if ($stat = config("recipes.columns.$column.stat")) {
                $select[] = GlobalStatSql::sum($stat)." AS t_$column";
                $values[] = "t_$column / m_games AS m_$column";
            } elseif ($sql = config("recipes.columns.$column.sql")) {
                $select[] = str_replace(':least', (string) $minGames, $sql)." AS m_$column";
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
            'share_first' => (100 * $each)." * m_games / sum$first(m_games$only) OVER (".($keys ? 'PARTITION BY '.array_key_first($keys) : '').')',
            'vs_hero' => "100 * $rate - 100 * sum$first(m_wins$only) OVER ($hero) / sum$first(m_games$only) OVER ($hero)",
        ] as $column => $expression) {
            if (in_array($column, $this->columns, true)) {
                $values[] = "$expression AS m_$column";
            }
        }

        foreach ($this->only as $key => $only) {
            [$games, $wins] = ["m_{$key}_games", "w_$key"];
            $select[] = "countIf({$only['where']}) AS $games";
            $select[] = "sumIf(winner, {$only['where']}) AS $wins";
            $least = $theirs ? $this->otherMinGames($only['min_games']) : $only['min_games'];
            foreach (array_diff($only['columns'], ['games']) as $column) {
                $type = config("recipes.columns.$column");
                $made = "{$key}_$column";
                if (isset($type['stat'])) {
                    $select[] = GlobalStatSql::sum($type['stat'], $only['where'])." AS t_$made";
                } elseif (isset($type['only'])) {
                    $select[] = str_replace([':games', ':least'], [$only['where'], (string) $least], $type['only'])." AS t_$made";
                }
                $rate = "$wins / $games";
                $margin = "196 * sqrt($rate * (1 - $rate) / $games)";
                $value = match (true) {
                    isset($type['stat']) => "t_$made / $games",
                    isset($type['only']) => "t_$made",
                    $column === 'win_rate' => "100 * $rate",
                    $column === 'confidence' => $margin,
                    $column === 'win_rate_low' => "100 * $rate - $margin",
                };
                // Too few of them, or none, is no value
                $values[] = "if($games >= $least, $value, NULL) AS m_$made";
            }
        }

        $sql = 'SELECT '.implode(', ', [...$select, 'count() AS m_games', 'sum(winner) AS m_wins'])
            .' FROM '.$this->fromSql($theirs).' WHERE '.implode(' AND ', $conditions).($keys ? ' GROUP BY '.implode(', ', array_keys($keys)) : '');
        if ($this->byLevel()) {
            $sql = $this->pathsSql($sql);
        }

        return 'SELECT * FROM (SELECT *, '.implode(', ', $values)." FROM ($sql)) WHERE m_games >= $minGames";
    }

    /** One player's heroes by season, or their games over time: no longer than the player's own history */
    private function allOfPlayer(): bool
    {
        $dates = array_intersect($this->groups, ['game', 'day', 'week', 'month']);

        return $this->player && ((count($this->groups) === 2 && ! array_diff(['hero', 'season'], $this->groups))
            || (count($dates) === 1 && ! array_diff($this->groups, $dates, ['game_type'])));
    }

    private function needsTeams(array $groups): bool
    {
        return (bool) array_filter($groups, fn ($group) => config("recipes.groups.$group.teams"));
    }

    /**
     * hp.games, with gap_mmr when a grouping needs it: team 0's average MMR before the game less team 1's. Worked out of
     * all ten players, whichever of them the recipe's filters keep; games without everyone's MMR are left out.
     */
    private function fromSql(bool $theirs): string
    {
        if (! $this->needsTeams($this->groups)) {
            return 'hp.games';
        }
        $before = '40 * player_conservative_rating - player_change';

        return "hp.games INNER JOIN (SELECT replay_id AS gap_replay, avgIf($before, team = 0) - avgIf($before, team = 1) AS gap_mmr FROM hp.games"
            .' WHERE '.$this->teamsWhere[(int) $theirs].' GROUP BY replay_id HAVING count(player_change) = 10) AS gaps ON hp.games.replay_id = gap_replay';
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
    private function otherMinGames(int $minGames): int
    {
        $theyArePlayer = $this->compare['who'] !== 'everyone';

        return match (true) {
            $theyArePlayer === $this->player => $minGames,
            $theyArePlayer && $this->winChance => 1,
            $theyArePlayer => min($minGames, config('recipes.min_games.player.default')),
            default => max($minGames, config('recipes.min_games.global.lowest')),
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
            ]).' FROM ('.$this->rowsSql($where, $keys).") AS mine LEFT JOIN (SELECT $theirs FROM (".$this->rowsSql($compareWhere, $keys, true).')) AS theirs USING ('.implode(', ', array_keys($keys)).')';
        } else {
            $sql = $this->rowsSql($where, $keys);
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

        $limit = match (true) {
            $this->allOfPlayer() => 'max_player_rows',
            $ranks > 0 => 'max_most_played_rows',
            default => 'max_rows',
        };

        return "SELECT * FROM ($sql) ORDER BY ".implode(', ', $order).' LIMIT '.config("recipes.$limit");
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
