<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Global\Concerns\HandlesAsyncGlobalQueries;
use App\Http\Controllers\Global\Concerns\ResolvesStatChange;
use App\Http\Controllers\Global\GlobalsInputValidationController;
use App\Models\BattlenetDashboardBoard;
use App\Models\BattlenetDashboardCard;
use App\Models\BattlenetPublishedBoard;
use App\Models\GameType;
use App\Models\HeroesDataTalent;
use App\Models\Map;
use App\Models\SeasonGameVersion;
use App\Rules\GameTypeInputValidation;
use App\Rules\SeasonInputValidation;
use App\Support\AnalyticalDb;
use App\Support\AnalyticalDbGlobalFilters;
use App\Support\AnalyticalDbPlayerFilters;
use App\Support\Recipe;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use InvalidArgumentException;

/**
 * Runs a dashboard user's recipe (App\Support\Recipe) over global games or one player's, with the global pages' filters, time limits,
 * queue and cache.
 */
class DashboardRecipeController extends GlobalsInputValidationController
{
    use HandlesAsyncGlobalQueries, ResolvesStatChange;

    public const ANALYTICALDB_PAGE = true;

    // Bump when the answer changes shape or maths
    private const CACHE_VERSION = 4;

    private const FILTERS = [
        'timeframe_type', 'timeframe', 'game_type', 'region', 'hero_level', 'hero', 'role', 'game_map', 'league_tier', 'hero_league_tier',
        'role_league_tier', 'map_league_tier', 'mirror', 'groupsize', 'rank_source', 'sl_rank',
    ];

    private const WIN_CHANCE = ['win_chance', 'win_chance_confidence', 'win_chance_games'];

    private const RANKS = [0 => 'Unranked', 1 => 'Bronze', 2 => 'Silver', 3 => 'Gold', 4 => 'Platinum', 5 => 'Diamond', 6 => 'Master'];

    private const HERO_LEVELS = [1 => '1-5', 5 => '5-10', 10 => '10-15', 15 => '15-25', 25 => '25-40', 40 => '40-60', 60 => '60-80', 80 => '80-100', 100 => '100+'];

    /** { filters: the global pages' filters or a player's, steps, min_games, compare } */
    public function run(Request $request): JsonResponse
    {
        return $this->answer($request->input('filters'), $request->only(['steps', 'min_games', 'compare']));
    }

    /** A shared board's viewers, logged in or not: only the recipe saved on one of its cards, with what they pick on the board as filters */
    public function shared(Request $request, string $token, int $cardId): JsonResponse
    {
        $board = BattlenetDashboardBoard::findShared($token);
        $card = BattlenetDashboardCard::where('board_id', $board->board_id)->findOrFail($cardId);
        if (config('dashboard.cards.'.$card->card_type.'.kind') !== 'recipe') {
            abort(404);
        }

        return $this->answer($request->input('filters'), $card->filters['recipe'] ?? []);
    }

    /** The same for a board sent for approval or approved, from its frozen copy */
    public function published(Request $request, int $id, string $copy, int $cardId): JsonResponse
    {
        $board = ($copy === 'live' ? BattlenetPublishedBoard::findLive($id) : BattlenetPublishedBoard::whereNotNull('waiting')->findOrFail($id))->{$copy}['board'] ?? abort(404);
        $card = collect($board['cards'])->firstWhere('id', $cardId);
        if (! $card || config('dashboard.cards.'.$card['card_type'].'.kind') !== 'recipe') {
            abort(404);
        }

        return $this->answer($request->input('filters'), $card['filters']['recipe'] ?? []);
    }

    /** The same for an example board (config/site_dashboard.php), whose cards are numbered from 1 as DashboardController::siteBoard has them */
    public function site(Request $request, string $board, int $cardId): JsonResponse
    {
        $cards = collect(config("site_dashboard.$board.pages"))->keys()->flatMap(fn ($name) => config("dashboard.blueprints.$name.cards"));
        $card = $cards->get($cardId - 1);
        $type = $card ? config('dashboard.cards.'.$card['type']) : null;
        if (($type['kind'] ?? null) !== 'recipe') {
            abort(404);
        }

        return $this->answer($request->input('filters'), $card['filters']['recipe'] ?? $type['default_filters']['recipe']);
    }

    private function answer(mixed $filters, array $input): JsonResponse
    {
        if (! is_array($filters)) {
            return $this->invalid('A recipe takes the site\'s filters.');
        }
        if (empty($filters['game_type']) && ! array_key_exists('player', $filters)) {
            $filters['game_type'] = $this->allGameTypes();
        }
        // Several come from every row of a linked card; one is as if it was picked
        foreach (['hero', 'role'] as $key) {
            if (is_array($filters[$key] ?? null) && count($filters[$key]) === 1) {
                $filters[$key] = reset($filters[$key]);
            }
        }

        try {
            if ($error = $this->filtersError($filters)) {
                return $this->invalid($error);
            }
            $recipe = $this->recipe($input, $filters);
            $sets = [$filters, ...($recipe->compare() ? [$this->compareFilters($filters, $recipe->compare())] : [])];
            if (isset($sets[1]) && $error = $this->filtersError(Arr::except($sets[1], 'apart'))) {
                return $this->invalid($error);
            }
        } catch (InvalidArgumentException $e) {
            return $this->invalid($e->getMessage());
        }

        // Private and banned accounts, as the player data routes refuse them. Before the cache: an answer may be there
        $players = array_filter(array_column($sets, 'player'));
        foreach ([...$players, ...array_filter(array_column($sets, 'friend'))] as $player) {
            if ($this->globalDataService->isHiddenFrom($player['blizz_id'], $player['region'], Auth::user())) {
                return response()->json(['status' => 'private'], 403);
            }
        }

        // A player's games go on with the latest patch
        $versions = $players ? $this->globalDataService->getTimeframeFilterValues('minor', [$this->globalDataService->getDefaultTimeframe()]) : [];
        foreach ($sets as $set) {
            if (empty($set['player'])) {
                $versions = array_values(array_unique([...$versions, ...$this->globalDataService->getTimeframeFilterValues($set['timeframe_type'], $set['timeframe'])]));
            }
        }

        // The steps as text: the cache key puts lists in order, and theirs matters
        $ask = new Request($filters + ['recipe' => $recipe->toJson()]);
        $question = array_map(fn ($player) => $player['blizz_id'].'|'.$player['region'], array_filter(Arr::only($filters, ['player', 'friend']))) + $ask->all();
        $cacheKey = $this->globalCacheKey('DashboardRecipe', SeasonGameVersion::whereIn('game_version', $versions)->pluck('id')->toArray(), $question, self::CACHE_VERSION);

        $response = $this->asyncGlobalResponse($ask, $cacheKey, $versions, 'executeRecipe');

        return $response instanceof JsonResponse ? $response : response()->json($response);
    }

    /** The queue's way in too, so it takes everything from the request */
    public function executeRecipe(Request $request): array
    {
        $filters = $request->except('recipe');
        $recipe = $this->recipe(json_decode($request['recipe'], true), $filters);
        $other = $recipe->compare() ? $this->compareFilters($filters, $recipe->compare()) : null;
        $patches = $this->patches($filters);

        return [
            'status' => 'success',
            // Shown as any build is
            'groups' => str_replace('level_build', 'build', $recipe->groups()),
            'columns' => $recipe->columns(),
            'min_games' => $recipe->minGames(),
            // Which patches 'the patch before' was
            'compared_timeframe' => empty($recipe->compare()['filters']['previous_patch']) ? null : $other['timeframe'],
            'rows' => $this->present($recipe, $recipe->run($this->where($filters), $patches->keys()->all(), $other ? $this->where($other) : null,
                $this->teamsWhere($filters), $other ? $this->teamsWhere($other) : null), $patches, $this->oneHero($filters)),
        ];
    }

    /** What's wrong with one set of games' filters: a player's (with player) or everyone's */
    private function filtersError(array $filters): ?string
    {
        $rules = $this->globalsValidationRules($filters['timeframe_type'] ?? null, $filters['timeframe'] ?? null);
        if (array_key_exists('player', $filters)) {
            if (! Recipe::isPlayer($filters['player'])) {
                return 'The player in this recipe is not valid.';
            }
            if (isset($filters['friend'])) {
                if (! Recipe::isPlayer($filters['friend'])) {
                    return 'The friend in this recipe is not valid.';
                }
                if ($this->samePlayer($filters['friend'], $filters['player'])) {
                    return 'Pick a friend other than the player.';
                }
            }
            unset($filters['player'], $filters['friend']);
            $rules = [
                'game_type' => ['sometimes', 'nullable', new GameTypeInputValidation],
                'season' => ['sometimes', 'nullable', new SeasonInputValidation],
                'start_date' => 'sometimes|nullable|date',
                'end_date' => 'sometimes|nullable|date',
            ] + Arr::only($rules, ['hero', 'role', 'game_map']);
        } else {
            $rules = Arr::only($rules, self::FILTERS);
        }
        foreach (['hero' => 'name', 'role' => 'new_role'] as $key => $column) {
            if (is_array($filters[$key] ?? null)) {
                $rules[$key] = 'list|max:200';
                $rules["$key.*"] = ['required', 'string', Rule::in($this->globalDataService->getHeroes()->pluck($column)->unique()->all())];
            }
        }
        // A card's maps can hold one that's no longer played, from a player's older games
        if (is_array($filters['game_map'] ?? null)) {
            $rules['game_map'] = 'list|max:200';
            $rules['game_map.*'] = ['required', 'string', Rule::in(Map::pluck('name')->all())];
        }
        if (array_diff(array_keys($filters), array_keys($rules))) {
            return 'A recipe takes the site\'s filters.';
        }

        $validator = Validator::make($filters, $rules);

        return $validator->fails() ? $validator->errors()->first() : null;
    }

    /** None picked means all of them */
    private function allGameTypes(): array
    {
        return GameType::whereNotIn('type_id', [-1, 0])->pluck('short_name')->all();
    }

    /** The comparison's games: the card's filters where they apply to them, then its own */
    private function compareFilters(array $filters, array $compare): array
    {
        $own = $compare['filters'];
        $shared = ['hero', 'role', 'game_map', 'game_type'];
        $player = isset($filters['player']);

        if ($compare['who'] === 'everyone') {
            if (! empty($own['previous_patch'])) {
                unset($own['previous_patch']);
                $own['timeframe'] = $this->previousTimeframes($filters['timeframe_type'], $filters['timeframe'])
                    ?? throw new InvalidArgumentException('There\'s no patch before this one to compare with.');
                $own['timeframe_type'] = $filters['timeframe_type'];
            }
            $set = $own + Arr::only($filters, $player ? $shared : self::FILTERS);
            if (empty($own['timeframe'])) {
                $set['timeframe'] = $player ? [$this->globalDataService->getDefaultTimeframe()] : $filters['timeframe'];
                $set['timeframe_type'] = $player ? 'minor' : $filters['timeframe_type'];
            }
            // All of a player's game types are all of everyone's
            if (empty($set['game_type'])) {
                $set['game_type'] = $this->allGameTypes();
            }

            return $set;
        }

        // Seasons or dates of its own take the place of either
        $when = Arr::only($own, ['season', 'start_date', 'end_date']) ? [] : ['season', 'start_date', 'end_date'];

        $set = ['player' => $compare['player'] ?? $filters['player']] + $own + Arr::only($filters, $player ? [...$shared, ...$when] : $shared);
        if (! empty($filters['friend']) && ! $this->samePlayer($filters['friend'], $set['player'])) {
            $set['friend'] = $filters['friend'];
            // Their other games, with nothing else to tell them apart, are the ones without the friend
            $set['apart'] = $compare['who'] === 'same' && ! $own;
        }

        return $set;
    }

    private function samePlayer(array $one, array $other): bool
    {
        return (int) $one['blizz_id'] === (int) $other['blizz_id'] && (int) $one['region'] === (int) $other['region'];
    }

    /** The patches a set of games can be from, oldest first: id => version */
    private function patches(array $filters): Collection
    {
        $query = isset($filters['player'])
            ? SeasonGameVersion::query()
            : SeasonGameVersion::whereIn('game_version', $this->globalDataService->getTimeframeFilterValues($filters['timeframe_type'], $filters['timeframe']));

        return $query->pluck('game_version', 'id')->sort(fn ($a, $b) => version_compare($a, $b));
    }

    private function where(array $filters): string
    {
        if (isset($filters['player'])) {
            // Counted as the player hero, map and role pages count: games with scores and talents
            $where = AnalyticalDbPlayerFilters::where((int) $filters['player']['blizz_id'], (int) $filters['player']['region'],
                empty($filters['game_type']) ? null : $this->globalDataService->getGameTypeFilterValues($filters['game_type']),
                $filters['season'] ?? [], $filters['start_date'] ?? null, $filters['end_date'] ?? null).' AND has_scores = 1 AND has_talents = 1';
            if (! empty($filters['game_map'])) {
                $where .= ' AND game_map IN ('.AnalyticalDb::ints($this->globalDataService->getGameMapFilterValues($filters['game_map'])).')';
            }
            // On the same team, not only in the same game
            if (! empty($filters['friend'])) {
                $where .= ' AND (replay_id, team) '.(empty($filters['apart']) ? 'IN' : 'NOT IN').' (SELECT replay_id, team FROM hp.games WHERE blizz_id = '
                    .(int) $filters['friend']['blizz_id'].' AND region = '.(int) $filters['friend']['region'].')';
            }
        } else {
            $where = $this->analyticalDbFilters(new Request($filters), $this->patches($filters)->keys()->all())->where().$this->groupSizeWhere($filters['groupsize'] ?? null);
        }
        if (! empty($filters['hero'])) {
            $where .= ' AND hero IN ('.AnalyticalDb::ints(array_map(fn ($hero) => $this->globalDataService->getHeroFilterValue($hero), (array) $filters['hero'])).')';
        }
        if (! empty($filters['role'])) {
            $where .= ' AND role IN ('.implode(', ', array_map(fn ($role) => "'".addslashes($role)."'", (array) $filters['role'])).')';
        }

        return $where;
    }

    /** Everyone's games with every player in them, whatever the filters pick of a game's players; null for a player's */
    private function teamsWhere(array $filters): ?string
    {
        return isset($filters['player']) ? null : (new AnalyticalDbGlobalFilters(
            $this->patches($filters)->keys()->all(), $this->globalDataService->getGameTypeFilterValues($filters['game_type']),
        ))->where(mirror: false);
    }

    /** The one hero its games are of, if there's one */
    private function oneHero(array $filters): ?string
    {
        return is_string($filters['hero'] ?? null) && $filters['hero'] !== '' ? $filters['hero'] : null;
    }

    private function recipe(array $input, array $filters): Recipe
    {
        $recipe = new Recipe($input, $this->oneHero($filters) !== null, isset($filters['player']));
        if (($filters['rank_source'] ?? null) === 'sl' && in_array('rank', $recipe->groups(), true)) {
            throw new InvalidArgumentException('Group by Player Rank uses Heroes Profile ranks, so it can\'t be filtered by Storm League rank.');
        }

        return $recipe;
    }

    /**
     * Each row as { keys: { hero: name, map: name, ... }, values: { games: 120, ... } }. A talent key is the talent, and
     * a build key its talents by level_one ... level_twenty, as the Talents page's builds have them.
     */
    private function present(Recipe $recipe, Collection $rows, Collection $patches, ?string $hero): array
    {
        $levels = config('recipes.levels');
        $heroes = $this->globalDataService->getHeroes()->pluck('name', 'id');
        $maps = $this->globalDataService->getAllMapsKeyed()->pluck('name', 'map_id');
        $gameTypes = in_array('game_type', $recipe->groups(), true) ? GameType::pluck('name', 'type_id') : collect();
        $ids = $rows->flatMap(fn ($row) => array_map(fn ($level) => (int) ($row['g_'.$level] ?? 0), $levels))->filter()->unique()->values();
        $talents = $ids->isEmpty() ? collect() : HeroesDataTalent::withAllStatuses()->whereIn('talent_id', $ids)->get()->keyBy('talent_id');

        return $rows->map(function ($row) use ($recipe, $levels, $heroes, $maps, $gameTypes, $talents, $patches, $hero) {
            $talent = fn ($level) => $talents[(int) $row['g_'.$level]] ?? null;
            $heroName = isset($row['g_hero']) ? $heroes[(int) $row['g_hero']] ?? null : $hero;
            $keys = $heroName ? ['hero' => $heroName] : [];
            foreach (str_replace('level_build', 'build', $recipe->groups()) as $group) {
                $keys[$group] = match ($group) {
                    'hero' => $heroName,
                    'map' => $maps[(int) $row['g_map']] ?? null,
                    'role' => $row['g_role'],
                    'game_type' => $gameTypes[(int) $row['g_game_type']] ?? null,
                    'patch' => $patches[(int) $row['g_patch']] ?? null,
                    'rank' => self::RANKS[(int) $row['g_rank']] ?? null,
                    'season' => (int) $row['g_season'],
                    'party_size', 'enemy_party', 'team_setup', 'enemy_setup', 'setup_matchup', 'team_mmr_gap', 'game_length', 'evenness' => (int) $row['g_'.$group],
                    'day', 'week', 'month' => (string) $row['g_'.$group],
                    'game' => "{$row['g_game_parsed']} {$row['g_game_date']} {$row['g_game']}",
                    'ally', 'enemy' => $heroes[(int) $row['g_'.$group]] ?? null,
                    'hero_level' => self::HERO_LEVELS[(int) $row['g_hero_level']] ?? null,
                    'build' => array_combine($levels, array_map($talent, $levels)),
                    default => $talent($levels[(int) substr($group, strlen('talent_'))]),
                };
            }

            $values = [];
            // Win chance comes with its games and confidence, for the builds list
            $columns = array_unique([...$recipe->columns(), ...array_filter(self::WIN_CHANCE, fn ($key) => isset($row['m_'.$key]))]);
            foreach ($columns as $key) {
                $value = $row[Recipe::alias($key)] ?? null;
                $values[$key] = $value === null ? null : (Recipe::isCount($key) ? (int) $value : round((float) $value, Recipe::isMath($key) ? 4 : 2));
            }

            return ['keys' => $keys, 'values' => $values];
        })->values()->all();
    }

    private function invalid(string $message): JsonResponse
    {
        return response()->json(['status' => 'invalid', 'message' => __($message)], 422);
    }
}
