<?php

namespace App\Http\Controllers\V2\Player;

use App\Http\Controllers\Controller;
use App\Http\Controllers\V2\Player\Concerns\IncrementalPlayerCache;
use App\Models\GameType;
use App\Models\Map;
use App\Models\MasterMMRDataAR;
use App\Models\MasterMMRDataHL;
use App\Models\MasterMMRDataQM;
use App\Models\MasterMMRDataSL;
use App\Models\MasterMMRDataTL;
use App\Models\MasterMMRDataUD;
use App\Models\MMRTypeID;
use App\Models\Player;
use App\Models\PlayerStatsCache;
use App\Models\Replay;
use App\Rules\DateInputValidation;
use App\Rules\GameMapInputValidation;
use App\Rules\GameTypeInputValidation;
use App\Rules\HeroInputValidation;
use App\Rules\RoleInputValidation;
use App\Rules\SeasonInputValidation;
use App\Support\AnalyticalDb;
use App\Support\AnalyticalDbPlayerFilters;
use App\Support\GameLength;
use App\Support\GlobalCacheKey;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class PlayerHeroesMapsRolesController extends Controller
{
    use IncrementalPlayerCache;

    private const CACHE_TTL_SECONDS = 1200;

    // Bump when the stored state changes shape or maths
    private const CACHE_VERSION = 1;

    // All Maps also counts each hero's results per map (the heroes-by-maps view), so its states are rebuilt
    private const ALL_MAPS_CACHE_VERSION = 2;

    /** The Max columns the player pages offer, and the only columns findMatch may search. */
    private const FINDABLE_STATS = [
        'assists', 'clutch_heals', 'creep_damage', 'damage_taken', 'deaths', 'escapes',
        'experience_contribution', 'first_to_ten', 'game_length', 'healing', 'hero_damage',
        'highest_kill_streak', 'kills', 'merc_camp_captures', 'minion_damage', 'multikill',
        'outnumbered_deaths', 'physical_damage', 'protection_allies', 'regen_globes',
        'rooting_enemies', 'self_healing', 'siege_damage', 'silencing_enemies', 'spell_damage',
        'structure_damage', 'stunning_enemies', 'summon_damage', 'takedowns',
        'teamfight_damage_taken', 'teamfight_escapes', 'teamfight_healing',
        'teamfight_hero_damage', 'time_cc_enemy_heroes', 'time_on_fire', 'time_spent_dead',
        'town_kills', 'vengeance', 'watch_tower_captures', 'meta_experience',
    ];

    /** Summed, averaged and maxed per group, in the order the response lists them. */
    private const STATS = [
        'kills', 'assists', 'takedowns', 'deaths', 'highest_kill_streak', 'hero_damage', 'siege_damage',
        'structure_damage', 'minion_damage', 'creep_damage', 'summon_damage', 'time_cc_enemy_heroes', 'healing',
        'self_healing', 'damage_taken', 'experience_contribution', 'town_kills', 'time_spent_dead',
        'merc_camp_captures', 'watch_tower_captures', 'meta_experience', 'protection_allies', 'silencing_enemies',
        'rooting_enemies', 'stunning_enemies', 'clutch_heals', 'escapes', 'vengeance', 'outnumbered_deaths',
        'teamfight_escapes', 'teamfight_healing', 'teamfight_damage_taken', 'teamfight_hero_damage', 'multikill',
        'physical_damage', 'spell_damage', 'regen_globes', 'first_to_ten', 'time_on_fire', 'game_length',
    ];

    // Solo is stored as stack_size 0 or 1
    private const STACK_SIZES = ['one' => [0, 1], 'two' => [2], 'three' => [3], 'four' => [4], 'five' => [5]];

    /** What latestGames keeps of a game, in the order it lists them. */
    private const LATEST_GAME_FIELDS = [
        'replayID', 'hero', 'game_date', 'game_map', 'game_type', 'game_length', 'new_role',
        'player_conservative_rating', 'player_change', 'hero_conservative_rating', 'hero_change',
        'role_conservative_rating', 'role_change', 'map_conservative_rating', 'map_change',
        'winner', 'kills', 'assists', 'deaths',
        'level_one', 'level_four', 'level_seven', 'level_ten', 'level_thirteen', 'level_sixteen', 'level_twenty',
    ];

    private const TALENT_LEVELS = ['level_one', 'level_four', 'level_seven', 'level_ten', 'level_thirteen', 'level_sixteen', 'level_twenty'];

    private const LATEST_GAMES = 7;

    public function getData(Request $request)
    {
        $validationRules = [
            'battletag' => 'required|string',
            'blizz_id' => 'required|integer',
            'region' => 'required|integer',
            'minimumgames' => 'integer',
            'type' => 'required|in:all,single',
            'page' => 'required|in:hero,map,role',
            'game_type' => ['sometimes', 'nullable', new GameTypeInputValidation],
            'hero' => ['sometimes', 'nullable', new HeroInputValidation],
            'role' => ['sometimes', 'nullable', new RoleInputValidation],
            'game_map' => ['sometimes', 'nullable', new GameMapInputValidation],
            'season' => ['sometimes', 'nullable', new SeasonInputValidation],
            'start_date' => ['sometimes', 'nullable', new DateInputValidation],
            'end_date' => ['sometimes', 'nullable', new DateInputValidation],
        ];

        $validator = Validator::make($request->all(), $validationRules);

        // JSON in every environment: a redirect home would hand the page the home page's HTML as data
        if ($validator->fails()) {
            return response()->json([
                'data' => $request->all(),
                'status' => 'failure to validate inputs',
            ], 422);
        }

        $filters = $this->filters($request);

        return response()->json($this->respond($request, $filters, $this->analyticalDbState($filters), $this->analyticalDbSeasonHistory($filters)));
    }

    /** The page's filters on hp.games; season history leaves out the season and date range */
    private function analyticalDbWhere(array $filters, bool $withDates = true): string
    {
        $where = AnalyticalDbPlayerFilters::where((int) $filters['blizz_id'], (int) $filters['region'], $filters['game_type'],
            $withDates ? $filters['season'] : [], $withDates ? $filters['start_date'] : null, $withDates ? $filters['end_date'] : null);

        if (($filters['type'] == 'single' && $filters['page'] == 'hero') || ($filters['type'] == 'all' && $filters['hero'])) {
            $where .= ' AND hero = '.(int) $filters['hero'];
        }
        if ($this->roleFiltered($filters)) {
            $where .= " AND role = '".addslashes((string) $filters['role'])."'";
        }
        if ($filters['game_map']) {
            $where .= ' AND game_map IN ('.AnalyticalDb::ints($filters['game_map']).')';
        }

        return $where;
    }

    /**
     * The season id a game falls in (start inclusive, end exclusive); NULL outside every season. Season dates overlap:
     * mergeGames gave an overlapping game to the newest season, seasonHistoryState to the oldest ($oldestFirst).
     */
    private function analyticalDbSeasonSql(bool $oldestFirst = false): string
    {
        $cases = collect($this->globalDataService->getSeasonsData())
            ->when($oldestFirst, fn ($seasons) => $seasons->sortBy('id'))
            ->filter(fn ($season) => $season->start_date && $season->end_date)
            ->map(fn ($season) => "game_date >= '".Carbon::parse($season->start_date)->toDateTimeString()."' AND game_date < '"
                .Carbon::parse($season->end_date)->toDateTimeString()."', ".(int) $season->id);

        return $cases->isEmpty() ? 'CAST(NULL AS Nullable(UInt16))' : 'multiIf('.$cases->implode(', ').', NULL)';
    }

    /** mergeGames' state from analyticaldb's hp.games, counted there instead of row by row. Groups and side tables keep the order MySQL read rows in (player.blizzid_hero: hero, then replay). */
    private function analyticalDbState(array $filters): array
    {
        $single = $filters['type'] == 'single';
        // fetchGames joins scores and talents
        $where = $this->analyticalDbWhere($filters).' AND has_scores = 1 AND has_talents = 1';
        $groupBy = ['hero' => 'hero', 'map' => 'game_map', 'role' => 'role'][$filters['page']];
        $state = ['groups' => [], 'maps' => [], 'heroes' => [], 'seasons' => [], 'latest' => [], 'builds' => [], 'season_builds' => []];

        $columns = [];
        foreach (self::STACK_SIZES as $size => $stackSizes) {
            // in_array() matched a NULL stack_size to 0, so it counts as solo
            $columns[] = 'countIf(winner = 1 AND ifNull(stack_size, 0) IN ('.AnalyticalDb::ints($stackSizes).")) AS stack_{$size}_wins";
            $columns[] = 'countIf(winner = 0 AND ifNull(stack_size, 0) IN ('.AnalyticalDb::ints($stackSizes).")) AS stack_{$size}_losses";
        }
        foreach (self::STATS as $stat) {
            $column = $stat === 'game_length' ? AnalyticalDbPlayerFilters::playedLength() : $stat;
            $columns[] = "ifNull(sum({$column}), 0) AS sum_{$stat}, count({$column}) AS count_{$stat}, max({$column}) AS max_{$stat}";
        }

        $groups = AnalyticalDb::rows("SELECT {$groupBy} AS group_key, argMin(hero, (hero, replay_id)) AS first_hero,
                argMin(game_map, (hero, replay_id)) AS first_map, argMin(role, (hero, replay_id)) AS first_role,
                countIf(winner = 1) AS wins, countIf(winner = 0) AS losses, ".implode(', ', $columns)."
            FROM hp.games WHERE {$where} GROUP BY group_key ORDER BY min((hero, replay_id))");

        foreach ($groups as $row) {
            $group = [
                'hero' => (int) $row->first_hero,
                'game_map' => (int) $row->first_map,
                'new_role' => $row->first_role,
                'wins' => (int) $row->wins,
                'losses' => (int) $row->losses,
                'stacks' => [],
                'stats' => [],
            ];
            foreach (array_keys(self::STACK_SIZES) as $size) {
                $group['stacks'][$size] = [(int) $row->{"stack_{$size}_wins"}, (int) $row->{"stack_{$size}_losses"}];
            }
            foreach (self::STATS as $stat) {
                $max = $row->{"max_{$stat}"};
                $group['stats'][$stat] = [(int) $row->{"sum_{$stat}"}, (int) $row->{"count_{$stat}"}, is_null($max) ? null : (int) $max];
            }
            $state['groups'][$row->group_key] = $group;
        }

        if (! $single && $filters['page'] != 'map') {
            return $state;
        }

        $mapHeroes = AnalyticalDb::rows("SELECT game_map, hero, count() AS games, countIf(winner = 1) AS wins, countIf(winner = 0) AS losses,
                toString(max(game_date)) AS latest_game
            FROM hp.games WHERE {$where} GROUP BY game_map, hero ORDER BY min((hero, replay_id))");

        if (! $single) {
            // hero id => [wins, losses] per map
            foreach ($mapHeroes as $row) {
                $state['groups'][$row->game_map]['heroes'][$row->hero] = [(int) $row->wins, (int) $row->losses];
            }

            return $state;
        }

        // [games, wins, losses, latest game_date]
        $addToSideTable = function (?array &$counts, $row) {
            $counts ??= [0, 0, 0, null];
            $counts[0] += (int) $row->games;
            $counts[1] += (int) $row->wins;
            $counts[2] += (int) $row->losses;
            $counts[3] = is_null($counts[3]) || $row->latest_game > $counts[3] ? $row->latest_game : $counts[3];
        };
        foreach ($mapHeroes as $row) {
            $addToSideTable($state['maps'][$row->game_map], $row);
            $addToSideTable($state['heroes'][$row->hero], $row);
        }

        foreach (AnalyticalDb::rows('SELECT '.$this->analyticalDbSeasonSql()." AS season_id, count() AS games,
                countIf(winner = 1) AS wins, countIf(winner = 0) AS losses
            FROM hp.games WHERE {$where} GROUP BY season_id ORDER BY min((hero, replay_id))") as $row) {
            $state['seasons'][is_null($row->season_id) ? '' : (int) $row->season_id] = [(int) $row->games, (int) $row->wins, (int) $row->losses];
        }

        // Ratings are set at insert, so a game without one is pending unless the calculator gave up on it
        $state['latest'] = AnalyticalDb::rows('SELECT replay_id AS replayID, hero, toString(game_date) AS game_date, game_map, game_type,
                '.AnalyticalDbPlayerFilters::playedLength().' AS game_length, role AS new_role,
                player_conservative_rating, player_change, hero_conservative_rating, hero_change,
                role_conservative_rating, role_change, map_conservative_rating, map_change,
                winner, kills, assists, deaths, '.implode(', ', self::TALENT_LEVELS).", mmr_status
            FROM hp.games WHERE {$where} ORDER BY game_date DESC, replay_id LIMIT ".self::LATEST_GAMES)
            ->map(function ($row) {
                $game = $row->toArray();
                if ((int) $game['mmr_status'] === -1) {
                    $game['mmr_failed'] = true;
                }
                unset($game['mmr_status']);

                return $game;
            })->all();

        if ($filters['page'] == 'hero') {
            // Full builds only, as mergeGames skips a game with an empty level; the top build's tie goes to the first played
            $currentSeason = collect($this->globalDataService->getSeasonsData())->first();
            $inSeason = "game_date >= '".Carbon::parse($currentSeason->start_date)->toDateTimeString()."' AND game_date <= '"
                .Carbon::parse($currentSeason->end_date)->toDateTimeString()."'";
            $builds = AnalyticalDb::rows('SELECT '.implode(', ', self::TALENT_LEVELS).", count() AS games, countIf(winner = 1) AS wins,
                    min(replay_id) AS first_replay, countIf({$inSeason}) AS season_games, countIf({$inSeason} AND winner = 1) AS season_wins,
                    minIf(replay_id, {$inSeason}) AS season_first_replay
                FROM hp.games WHERE {$where} AND ".collect(self::TALENT_LEVELS)->map(fn ($level) => "{$level} != 0")->implode(' AND ').'
                GROUP BY '.implode(', ', self::TALENT_LEVELS));

            $buildKey = fn ($row) => implode('|', array_map(fn ($level) => $row->$level, self::TALENT_LEVELS));
            foreach ($builds->sortBy('first_replay') as $row) {
                $state['builds'][$buildKey($row)] = [(int) $row->games, (int) $row->wins];
            }
            foreach ($builds->where('season_games', '>', 0)->sortBy('season_first_replay') as $row) {
                $state['season_builds'][$buildKey($row)] = [(int) $row->season_games, (int) $row->season_wins];
            }
        }

        return $state;
    }

    /** seasonHistoryState's totals from hp.games; that query joined neither scores nor talents */
    private function analyticalDbSeasonHistory(array $filters): ?array
    {
        if ($filters['type'] != 'single') {
            return null;
        }

        return AnalyticalDb::rows('SELECT '.$this->analyticalDbSeasonSql(oldestFirst: true).' AS season_id, count() AS games, countIf(winner = 1) AS wins
            FROM hp.games WHERE '.$this->analyticalDbWhere($filters, false).' GROUP BY season_id HAVING season_id IS NOT NULL')
            ->mapWithKeys(fn ($row) => [(int) $row->season_id => ['games' => (int) $row->games, 'wins' => (int) $row->wins]])
            ->all();
    }

    /** Counts every game in full, stores the state and answers from it. */
    public function executeGetData(Request $request)
    {
        $filters = $this->filters($request);

        $state = $this->buildState(
            $this->paramsHash($request),
            (int) $request['blizz_id'],
            (int) $request['region'],
            fn ($since, $until) => $this->fetchGames($filters, $since, $until),
            fn ($state, $rows) => $this->mergeGames($state, $rows, $filters)
        );

        return $this->respond($request, $filters, $state, $this->seasonHistoryState($request, $filters));
    }

    /** The request's filters as the queries use them. */
    private function filters(Request $request): array
    {
        $type = $request['type'];
        $page = $request['page'];

        // The single map page names its one map; every other page's map filter is a
        // multi-select.
        if ($type == 'single' && $page == 'map') {
            $game_map = $request['game_map'] ? Map::where('name', $request['game_map'])->pluck('map_id')->first() : null;
        } else {
            $game_map = $request['game_map'] ? $this->globalDataService->getGameMapFilterValues((array) $request['game_map']) : null;
        }

        return [
            'blizz_id' => $request['blizz_id'],
            'region' => $request['region'],
            'type' => $type,
            'page' => $page,
            'game_type' => $request['game_type'] ? GameType::whereIn('short_name', (array) $request['game_type'])->pluck('type_id')->toArray() : null,
            'hero' => $request['hero'] ? $this->globalDataService->getHeroes()->keyBy('name')[$request['hero']]->id : null,
            'role' => $request['role'],
            'game_map' => $game_map,
            'season' => $request['season'],
            'start_date' => $request['start_date'],
            'end_date' => $request['end_date'],
        ];
    }

    private function roleFiltered(array $filters): bool
    {
        return ($filters['type'] == 'single' && $filters['page'] == 'role') || ($filters['type'] == 'all' && $filters['role']);
    }

    /** Game type, hero, role and map. */
    private function applyPageFilters($query, array $filters): void
    {
        $query->where(function ($query) use ($filters) {
            if (is_null($filters['game_type'])) {
                $query->whereNot('game_type', 0);
            } else {
                $query->whereIn('game_type', $filters['game_type']);
            }
        })
            ->when(($filters['type'] == 'single' && $filters['page'] == 'hero') || ($filters['type'] == 'all' && $filters['hero']), function ($query) use ($filters) {
                return $query->where('hero', $filters['hero']);
            })
            ->when($this->roleFiltered($filters), function ($query) use ($filters) {
                return $query->where('new_role', $filters['role']);
            })
            ->when($filters['game_map'], function ($query) use ($filters) {
                return is_array($filters['game_map'])
                    ? $query->whereIn('game_map', $filters['game_map'])
                    : $query->where('game_map', $filters['game_map']);
            });
    }

    /** Everything but the season and date range, which the season history ignores. */
    private function applyFilters($query, array $filters): void
    {
        $query->where('region', $filters['region'])
            ->where('blizz_id', $filters['blizz_id']);
        $this->applyPageFilters($query, $filters);
        $this->globalDataService->excludeDuplicateReplays($query);
    }

    private function addedBetween($query, ?string $since, string $until): void
    {
        $query->when($since, fn ($query) => $query->where('replay.date_added', '>', $since))
            ->where('replay.date_added', '<=', $until);
    }

    /** The page's filters for the check for newer games, which has replay ⨝ player only. */
    private function newGamesFilter(array $filters, bool $withSeason): callable
    {
        return function ($query) use ($filters, $withSeason) {
            if ($this->roleFiltered($filters)) {
                $query->join('heroes', 'heroes.id', '=', 'player.hero');
            }

            $this->applyPageFilters($query, $filters);

            if ($withSeason) {
                $this->globalDataService->applySeasonsOrDateRange($query, $filters['season'], $filters['start_date'], $filters['end_date']);
            }
        };
    }

    private function fetchGames(array $filters, ?string $since, string $until)
    {
        return Replay::join('player', 'player.replayID', '=', 'replay.replayID')
            ->join('scores', function ($join) {
                $join->on('scores.replayID', '=', 'replay.replayID')
                    ->on('scores.battletag', '=', 'player.battletag');
            })
            ->join('talents', function ($join) {
                $join->on('talents.replayID', '=', 'replay.replayID')
                    ->on('talents.battletag', '=', 'player.battletag');
            })
            ->join('heroes', 'heroes.id', '=', 'player.hero')
            ->tap(fn ($query) => $this->applyFilters($query, $filters))
            ->tap(fn ($query) => $this->globalDataService->applySeasonsOrDateRange($query, $filters['season'], $filters['start_date'], $filters['end_date']))
            ->tap(fn ($query) => $this->addedBetween($query, $since, $until))
            ->select([
                'replay.replayID',
                'hero',
                'hero_level',
                'game_date',
                'game_map',
                'game_type',
                DB::raw(GameLength::playedSql('game_length', 'game_type').' as game_length'),
                'stack_size',
                'mastery_taunt',
                'new_role',
                'player_conservative_rating',
                'player_change',
                'hero_conservative_rating',
                'hero_change',
                'role_conservative_rating',
                'role_change',
                'map_conservative_rating',
                'map_change',
                'winner',
                'kills',
                'assists',
                'takedowns',
                'deaths',
                'highest_kill_streak',
                'hero_damage',
                'siege_damage',
                'structure_damage',
                'minion_damage',
                'creep_damage',
                'summon_damage',
                'time_cc_enemy_heroes',
                'healing',
                'self_healing',
                'damage_taken',
                'experience_contribution',
                'town_kills',
                'time_spent_dead',
                'merc_camp_captures',
                'watch_tower_captures',
                'meta_experience',
                'protection_allies',
                'silencing_enemies',
                'rooting_enemies',
                'stunning_enemies',
                'clutch_heals',
                'escapes',
                'vengeance',
                'outnumbered_deaths',
                'teamfight_escapes',
                'teamfight_healing',
                'teamfight_damage_taken',
                'teamfight_hero_damage',
                'multikill',
                'physical_damage',
                'spell_damage',
                'regen_globes',
                'first_to_ten',
                'time_on_fire',
                'level_one', 'level_four', 'level_seven', 'level_ten', 'level_thirteen', 'level_sixteen', 'level_twenty',
            ])
            ->toBase()
            ->get();
    }

    /**
     * Adds games to the state. Per group (hero, map or role): results, stack sizes and per stat the sum, non-null
     * count and max. Single pages also keep the map and hero side tables, per-season counts, the newest games and
     * build counts. Counts follow the Collection calls they replace (loose where(), strict === for seasons).
     */
    private function mergeGames(?array $state, $rows, array $filters): array
    {
        $single = $filters['type'] == 'single';
        $heroPage = $single && $filters['page'] == 'hero';
        $groupBy = ['hero' => 'hero', 'map' => 'game_map', 'role' => 'new_role'][$filters['page']];

        $state ??= ['groups' => [], 'maps' => [], 'heroes' => [], 'seasons' => [], 'latest' => [], 'builds' => [], 'season_builds' => []];

        $seasons = $this->globalDataService->getSeasonsData();
        $currentSeason = collect($seasons)->first();

        foreach ($rows as $row) {
            $group = &$state['groups'][$row->$groupBy ?? ''];
            $group ??= [
                'hero' => $row->hero,
                'game_map' => $row->game_map,
                'new_role' => $row->new_role,
                'wins' => 0,
                'losses' => 0,
                'stacks' => array_fill_keys(array_keys(self::STACK_SIZES), [0, 0]),
                'stats' => array_fill_keys(self::STATS, [0, 0, null]),
            ];
            $this->addToGroup($group, $row);

            if (! $single && $filters['page'] == 'map') {
                $heroResults = &$group['heroes'][$row->hero];
                $heroResults ??= [0, 0];
                $heroResults[0] += $row->winner == 1 ? 1 : 0;
                $heroResults[1] += $row->winner == 0 ? 1 : 0;
                unset($heroResults);
            }
            unset($group);

            if (! $single) {
                continue;
            }

            $this->addToSideTable($state['maps'][$row->game_map], $row);
            $this->addToSideTable($state['heroes'][$row->hero], $row);

            $seasonId = null;
            foreach ($seasons as $season) {
                if ($row->game_date >= $season->start_date && $row->game_date < $season->end_date) {
                    $seasonId = $season->id;
                    break;
                }
            }
            $seasonCounts = &$state['seasons'][$seasonId ?? ''];
            $seasonCounts ??= [0, 0, 0];
            $seasonCounts[0]++;
            $seasonCounts[1] += $row->winner === 1 ? 1 : 0;
            $seasonCounts[2] += $row->winner === 0 ? 1 : 0;
            unset($seasonCounts);

            $state['latest'][] = array_intersect_key((array) $row, array_flip(self::LATEST_GAME_FIELDS));

            if ($heroPage) {
                $talents = array_map(fn ($level) => $row->$level, self::TALENT_LEVELS);

                if (! in_array(0, $talents)) {
                    $build = implode('|', $talents);
                    $this->addBuild($state['builds'][$build], $row);

                    if ($row->game_date >= $currentSeason->start_date && $row->game_date <= $currentSeason->end_date) {
                        $this->addBuild($state['season_builds'][$build], $row);
                    }
                }
            }
        }

        if ($single) {
            $state['latest'] = collect($state['latest'])->sortByDesc('game_date')->take(self::LATEST_GAMES)->values()->all();
        }

        return $state;
    }

    private function addToGroup(array &$group, $row): void
    {
        $group['wins'] += $row->winner == 1 ? 1 : 0;
        $group['losses'] += $row->winner == 0 ? 1 : 0;

        foreach (self::STACK_SIZES as $size => $stackSizes) {
            if (in_array($row->stack_size, $stackSizes)) {
                $group['stacks'][$size][0] += $row->winner == 1 ? 1 : 0;
                $group['stacks'][$size][1] += $row->winner == 0 ? 1 : 0;
                break;
            }
        }

        foreach (self::STATS as $stat) {
            $value = $row->$stat;
            $totals = &$group['stats'][$stat];
            $totals[0] = $totals[0] + $value;
            $totals[1] += is_null($value) ? 0 : 1;
            $totals[2] = is_null($totals[2]) || $value > $totals[2] ? $value : $totals[2];
            unset($totals);
        }
    }

    /** [games, wins, losses, latest game_date] */
    private function addToSideTable(?array &$counts, $row): void
    {
        $counts ??= [0, 0, 0, null];
        $counts[0]++;
        $counts[1] += $row->winner == 1 ? 1 : 0;
        $counts[2] += $row->winner == 0 ? 1 : 0;
        $counts[3] = is_null($counts[3]) || $row->game_date > $counts[3] ? $row->game_date : $counts[3];
    }

    /** [games, wins], as talentBuilds counts them */
    private function addBuild(?array &$counts, $row): void
    {
        $counts ??= [0, 0];
        $counts[0]++;
        $counts[1] += $row->winner == 1 ? 1 : 0;
    }

    /** The response, built from the state with today's MMR, rank tiers and minimum games. */
    private function respond(Request $request, array $filters, array $state, ?array $seasonHistoryTotals): array
    {
        $battletag = $request['battletag'];
        $blizz_id = $request['blizz_id'];
        $region = $request['region'];
        $type = $filters['type'];
        $page = $filters['page'];
        $hero = $filters['hero'];
        $role = $filters['role'];
        $game_type = $filters['game_type'];
        $minimum_games = $request['minimumgames'];

        $heroData = $this->globalDataService->getHeroes();
        $heroData = $heroData->keyBy('id');

        $maps = $this->globalDataService->getAllMapsKeyed();

        $talentData = $this->globalDataService->getAllTalentsKeyed();

        $gameTypes = $this->globalDataService->getGameTypeIDtoString();

        $qm_mmr_data = null;
        $ud_mmr_data = null;
        $hl_mmr_data = null;
        $tl_mmr_data = null;
        $sl_mmr_data = null;
        $ar_mmr_data = null;

        $seasonData = $this->globalDataService->getSeasonsData();
        $newSeasonData = null;
        $seasonHistory = null;
        $latestGames = null;
        $topBuild = null;
        $topBuildSeason = null;
        $mapWinRateFiltered = null;
        $heroWinRateFiltered = null;

        $mapData = null;
        $heroDataStats = null;

        if ($type == 'single') {
            $filterByType = $hero;
            if ($page == 'role') {
                $filterByType = MMRTypeID::select('mmr_type_id')->filterByName($role)->first()->mmr_type_id;
            } elseif ($page == 'map') {
                // Brawl maps have no map rating, so no rows
                $filterByType = $this->globalDataService->getMMRTypeValue($request['game_map']);
            }

            $qm_mmr_data = MasterMMRDataQM::select('conservative_rating', 'win', 'loss')->filterByType($filterByType)->filterByGametype(1)->filterByBlizzID($blizz_id)->filterByRegion($region)->first();
            if ($qm_mmr_data) {
                $qm_mmr_data->rank_tier = $this->globalDataService->calculateSubTier($this->globalDataService->getRankTiers(1, $filterByType), $qm_mmr_data->mmr);
            }

            $ud_mmr_data = MasterMMRDataUD::select('conservative_rating', 'win', 'loss')->filterByType($filterByType)->filterByGametype(2)->filterByBlizzID($blizz_id)->filterByRegion($region)->first();
            if ($ud_mmr_data) {
                $ud_mmr_data->rank_tier = $this->globalDataService->calculateSubTier($this->globalDataService->getRankTiers(2, $filterByType), $ud_mmr_data->mmr);
            }

            $hl_mmr_data = MasterMMRDataHL::select('conservative_rating', 'win', 'loss')->filterByType($filterByType)->filterByGametype(3)->filterByBlizzID($blizz_id)->filterByRegion($region)->first();
            if ($hl_mmr_data) {
                $hl_mmr_data->rank_tier = $this->globalDataService->calculateSubTier($this->globalDataService->getRankTiers(3, $filterByType), $hl_mmr_data->mmr);
            }

            $tl_mmr_data = MasterMMRDataTL::select('conservative_rating', 'win', 'loss')->filterByType($filterByType)->filterByGametype(4)->filterByBlizzID($blizz_id)->filterByRegion($region)->first();
            if ($tl_mmr_data) {
                $tl_mmr_data->rank_tier = $this->globalDataService->calculateSubTier($this->globalDataService->getRankTiers(4, $filterByType), $tl_mmr_data->mmr);
            }

            $sl_mmr_data = MasterMMRDataSL::select('conservative_rating', 'win', 'loss')->filterByType($filterByType)->filterByGametype(5)->filterByBlizzID($blizz_id)->filterByRegion($region)->first();
            if ($sl_mmr_data) {
                $sl_mmr_data->rank_tier = $this->globalDataService->calculateSubTier($this->globalDataService->getRankTiers(5, $filterByType), $sl_mmr_data->mmr);
            }
            $ar_mmr_data = MasterMMRDataAR::select('conservative_rating', 'win', 'loss')->filterByType($filterByType)->filterByGametype(6)->filterByBlizzID($blizz_id)->filterByRegion($region)->first();

            if ($ar_mmr_data) {
                $ar_mmr_data->rank_tier = $this->globalDataService->calculateSubTier($this->globalDataService->getRankTiers(6, $filterByType), $ar_mmr_data->mmr);
            }

            if ($page == 'hero') {
                $topBuild = $this->topBuild($state['builds'], $heroData[$hero], $talentData);

                // The same from this season's games only
                $topBuildSeason = $this->topBuild($state['season_builds'], $heroData[$hero], $talentData);
            }

            $latestGames = collect($state['latest'])->map(function ($game) use ($heroData, $maps, $talentData, $gameTypes) {
                $game['game_type'] = $gameTypes[$game['game_type']];
                $game['hero'] = $heroData[$game['hero']];
                $game['game_map'] = $maps[$game['game_map']];
                foreach (self::TALENT_LEVELS as $level) {
                    $game[$level] = $game[$level] && isset($talentData[$game[$level]]) ? $talentData[$game[$level]] : null;
                }

                // Null until the game is rated; map MMR stays null for brawls
                $game['mmr_status'] = $game['player_conservative_rating'] !== null ? 'rated' : (! empty($game['mmr_failed']) ? 'failed' : 'pending');
                unset($game['mmr_failed']);
                foreach (['player', 'hero', 'role', 'map'] as $type) {
                    $rating = $game["{$type}_conservative_rating"];
                    $game["{$type}_mmr"] = $rating === null ? null : round(1800 + 40 * $rating);
                    $game["{$type}_change"] = $rating === null ? null : round($game["{$type}_change"], 2);
                }

                return $game;
            });

            // Games outside every season count under no id, labelled with the oldest season's year
            $oldestSeason = collect($seasonData)->last();
            $newSeasonData = collect($state['seasons'])->map(function ($counts, $id) use ($seasonData, $oldestSeason) {
                [$gamesPlayed, $wins, $losses] = $counts;
                $season = $id === '' ? null : collect($seasonData)->first(fn ($season) => $season->id == $id);

                $winRate = ($wins / $gamesPlayed) * 100;

                return [
                    'id' => $season?->id,
                    'x_label' => ($season ?? $oldestSeason)->year.' Season '.$season?->season,
                    'season' => $season?->season,
                    'year' => ($season ?? $oldestSeason)->year,
                    'wins' => $wins,
                    'losses' => $losses,
                    'games_played' => $gamesPlayed,
                    'win_rate' => round($winRate, 2),
                ];
            })->sortBy('id');

            $seasonHistory = $this->seasonHistory($seasonHistoryTotals ?? [], $seasonData);

            $mapData = collect($state['maps'])->map(function ($counts, $map) use ($battletag, $blizz_id, $region, $maps) {
                [$gamesPlayed, $wins, $losses, $latestGameDate] = $counts;
                $winRate = ($gamesPlayed > 0) ? ($wins / $gamesPlayed) * 100 : 0;

                return [
                    'battletag' => $battletag,
                    'blizz_id' => $blizz_id,
                    'region' => $region,

                    'name' => $maps[$map]['name'],
                    'game_map' => $maps[$map],
                    'games_played' => $gamesPlayed,
                    'latest_game' => $latestGameDate,
                    'wins' => $wins,
                    'losses' => $losses,
                    'win_rate' => round($winRate, 2),
                ];

            });

            $mapWinRateFiltered = $mapData->filter(function ($data) {
                return $data['games_played'] > 5;
            });

            if ($mapWinRateFiltered->count() < 3) {
                $mapWinRateFiltered = $mapData->filter(function ($data) {
                    return $data['games_played'] > 2;
                });
            }

            if ($mapWinRateFiltered->count() < 3) {
                $mapWinRateFiltered = $mapData->filter(function ($data) {
                    return $data['games_played'] > 0;
                });
            }

            $heroDataStats = collect($state['heroes'])->map(function ($counts, $hero) use ($battletag, $blizz_id, $region, $heroData) {
                [$gamesPlayed, $wins, $losses, $latestGameDate] = $counts;
                $winRate = ($gamesPlayed > 0) ? ($wins / $gamesPlayed) * 100 : 0;

                return [
                    'battletag' => $battletag,
                    'blizz_id' => $blizz_id,
                    'region' => $region,

                    'name' => $heroData[$hero]['name'],
                    'hero' => $heroData[$hero],
                    'games_played' => $gamesPlayed,
                    'latest_game' => $latestGameDate,
                    'wins' => $wins,
                    'losses' => $losses,
                    'win_rate' => round($winRate, 2),
                ];

            });

            $heroWinRateFiltered = $heroDataStats->filter(function ($data) {
                return $data['games_played'] > 5;
            });

            if ($heroWinRateFiltered->count() < 3) {
                $heroWinRateFiltered = $heroDataStats->filter(function ($data) {
                    return $data['games_played'] > 2;
                });
            }

            if ($heroWinRateFiltered->count() < 3) {
                $heroWinRateFiltered = $heroDataStats->filter(function ($data) {
                    return $data['games_played'] > 0;
                });
            }

        } else {

            if (in_array(1, $game_type)) {
                $qm_mmr_data = MasterMMRDataQM::select('name', 'conservative_rating', 'win', 'loss')
                    ->join('mmr_type_ids', 'mmr_type_ids.mmr_type_id', '=', 'master_mmr_data_qm.type_value')
                    ->whereIn('type_value', function ($query) {
                        $query->select('mmr_type_id')
                            ->from('heroesprofile.mmr_type_ids')
                            ->whereIn('name', function ($subQuery) {
                                $subQuery->select('name')
                                    ->from('heroesprofile.heroes');
                            });
                    })
                    ->filterByGametype(1)
                    ->filterByBlizzID($blizz_id)
                    ->filterByRegion($region)
                    ->get();
            }

            if (in_array(2, $game_type)) {

                $ud_mmr_data = MasterMMRDataUD::select('name', 'conservative_rating', 'win', 'loss')
                    ->join('mmr_type_ids', 'mmr_type_ids.mmr_type_id', '=', 'master_mmr_data_ud.type_value')
                    ->whereIn('type_value', function ($query) {
                        $query->select('mmr_type_id')
                            ->from('heroesprofile.mmr_type_ids')
                            ->whereIn('name', function ($subQuery) {
                                $subQuery->select('name')
                                    ->from('heroesprofile.heroes');
                            });
                    })
                    ->filterByGametype(2)
                    ->filterByBlizzID($blizz_id)
                    ->filterByRegion($region)
                    ->get();
            }

            if (in_array(3, $game_type)) {

                $hl_mmr_data = MasterMMRDataHL::select('name', 'conservative_rating', 'win', 'loss')
                    ->join('mmr_type_ids', 'mmr_type_ids.mmr_type_id', '=', 'master_mmr_data_hl.type_value')
                    ->whereIn('type_value', function ($query) {
                        $query->select('mmr_type_id')
                            ->from('heroesprofile.mmr_type_ids')
                            ->whereIn('name', function ($subQuery) {
                                $subQuery->select('name')
                                    ->from('heroesprofile.heroes');
                            });
                    })
                    ->filterByGametype(3)
                    ->filterByBlizzID($blizz_id)
                    ->filterByRegion($region)
                    ->get();
            }

            if (in_array(4, $game_type)) {

                $tl_mmr_data = MasterMMRDataTL::select('name', 'conservative_rating', 'win', 'loss')
                    ->join('mmr_type_ids', 'mmr_type_ids.mmr_type_id', '=', 'master_mmr_data_tl.type_value')
                    ->whereIn('type_value', function ($query) {
                        $query->select('mmr_type_id')
                            ->from('heroesprofile.mmr_type_ids')
                            ->whereIn('name', function ($subQuery) {
                                $subQuery->select('name')
                                    ->from('heroesprofile.heroes');
                            });
                    })
                    ->filterByGametype(4)
                    ->filterByBlizzID($blizz_id)
                    ->filterByRegion($region)
                    ->get();
            }

            if (in_array(5, $game_type)) {

                $sl_mmr_data = MasterMMRDataSL::select('name', 'conservative_rating', 'win', 'loss')
                    ->join('mmr_type_ids', 'mmr_type_ids.mmr_type_id', '=', 'master_mmr_data_sl.type_value')
                    ->whereIn('type_value', function ($query) {
                        $query->select('mmr_type_id')
                            ->from('heroesprofile.mmr_type_ids')
                            ->whereIn('name', function ($subQuery) {
                                $subQuery->select('name')
                                    ->from('heroesprofile.heroes');
                            });
                    })
                    ->filterByGametype(5)
                    ->filterByBlizzID($blizz_id)
                    ->filterByRegion($region)
                    ->get();
            }

            if (in_array(6, $game_type)) {

                $ar_mmr_data = MasterMMRDataAR::select('name', 'conservative_rating', 'win', 'loss')
                    ->join('mmr_type_ids', 'mmr_type_ids.mmr_type_id', '=', 'master_mmr_data_ar.type_value')
                    ->whereIn('type_value', function ($query) {
                        $query->select('mmr_type_id')
                            ->from('heroesprofile.mmr_type_ids')
                            ->whereIn('name', function ($subQuery) {
                                $subQuery->select('name')
                                    ->from('heroesprofile.heroes');
                            });
                    })
                    ->filterByGametype(6)
                    ->filterByBlizzID($blizz_id)
                    ->filterByRegion($region)
                    ->get();
            }
        }

        $returnData = collect($state['groups'])->map(function ($group) use ($type, $battletag, $blizz_id, $region, $heroData, $qm_mmr_data, $ud_mmr_data, $hl_mmr_data, $tl_mmr_data, $sl_mmr_data, $ar_mmr_data, $newSeasonData, $seasonHistory, $mapData, $mapWinRateFiltered, $latestGames, $topBuild, $topBuildSeason, $page, $heroWinRateFiltered, $heroDataStats, $maps) {
            $stats = $group['stats'];
            $sum = fn ($stat) => $stats[$stat][0];
            // Collection avg(): nulls skipped, null with no values (rounds to 0)
            $avg = fn ($stat) => $stats[$stat][1] ? $stats[$stat][0] / $stats[$stat][1] : null;

            $deaths = $sum('deaths');

            $wins = $group['wins'];
            $losses = $group['losses'];
            $games_played = $wins + $losses;

            $combined_healing = $avg('healing') + $avg('self_healing');

            if ($page == 'hero') {
                $name = $heroData[$group['hero']]['name'];
            } elseif ($page == 'map') {
                $name = $maps[$group['game_map']]['name'];
            } elseif ($page == 'role') {
                $name = $group['new_role'];
            }

            $groupHero = $heroData[$group['hero']];

            $data = [
                'battletag' => $battletag,
                'blizz_id' => $blizz_id,
                'region' => $region,

                'name' => $name,
                'hero' => $groupHero,
                'game_map' => $maps[$group['game_map']],
                'wins' => $wins,
                'losses' => $losses,
                'games_played' => $games_played,
                'kda' => $deaths > 0 ? round($sum('takedowns') / $deaths, 2) : $sum('takedowns'),
                'kdr' => $deaths > 0 ? round($sum('kills') / $deaths, 2) : $sum('kills'),
                'win_rate' => $games_played > 0 ? round(($wins / $games_played) * 100, 2) : 0,
                'qm_mmr_data' => $type == 'single' ? $qm_mmr_data : $this->getHeroDataForAll($groupHero, $qm_mmr_data),
                'ud_mmr_data' => $type == 'single' ? $ud_mmr_data : $this->getHeroDataForAll($groupHero, $ud_mmr_data),
                'hl_mmr_data' => $type == 'single' ? $hl_mmr_data : $this->getHeroDataForAll($groupHero, $hl_mmr_data),
                'tl_mmr_data' => $type == 'single' ? $tl_mmr_data : $this->getHeroDataForAll($groupHero, $tl_mmr_data),
                'sl_mmr_data' => $type == 'single' ? $sl_mmr_data : $this->getHeroDataForAll($groupHero, $sl_mmr_data),
                'ar_mmr_data' => $type == 'single' ? $ar_mmr_data : $this->getHeroDataForAll($groupHero, $ar_mmr_data),
                'qm_rank_tier' => $type == 'single' ? ($qm_mmr_data->rank_tier ?? null) : $this->getHeroDataForAllRankTier($groupHero, $qm_mmr_data, 1),
                'ud_rank_tier' => $type == 'single' ? ($ud_mmr_data->rank_tier ?? null) : $this->getHeroDataForAllRankTier($groupHero, $ud_mmr_data, 2),
                'hl_rank_tier' => $type == 'single' ? ($hl_mmr_data->rank_tier ?? null) : $this->getHeroDataForAllRankTier($groupHero, $hl_mmr_data, 3),
                'tl_rank_tier' => $type == 'single' ? ($tl_mmr_data->rank_tier ?? null) : $this->getHeroDataForAllRankTier($groupHero, $tl_mmr_data, 4),
                'sl_rank_tier' => $type == 'single' ? ($sl_mmr_data->rank_tier ?? null) : $this->getHeroDataForAllRankTier($groupHero, $sl_mmr_data, 5),
                'ar_rank_tier' => $type == 'single' ? ($ar_mmr_data->rank_tier ?? null) : $this->getHeroDataForAllRankTier($groupHero, $ar_mmr_data, 6),
            ];

            foreach ($group['stacks'] as $size => [$stackWins, $stackLosses]) {
                $total = $stackWins + $stackLosses;
                $data["stack_size_{$size}_wins"] = $stackWins;
                $data["stack_size_{$size}_losses"] = $stackLosses;
                $data["stack_size_{$size}_total"] = $total;
                $data["stack_size_{$size}_win_rate"] = $total > 0 ? round(($stackWins / $total) * 100, 2) : 0;
            }

            foreach (self::STATS as $stat) {
                $data['max_'.$stat] = $stats[$stat][2];
            }

            $data['combined_healing'] = round($combined_healing, 2);
            foreach (self::STATS as $stat) {
                $data['avg_'.$stat] = round($avg($stat) ?? 0, 2);
            }

            foreach (self::STATS as $stat) {
                $data['sum_'.$stat] = $sum($stat);
            }

            // hero id => [wins, losses] on this map
            if ($type == 'all' && $page == 'map') {
                $data['hero_results'] = (object) ($group['heroes'] ?? []);
            }

            return $data + [
                'season_win_rate_data' => $newSeasonData,
                'season_history' => $seasonHistory,

                'map_data' => $mapData ? $mapData->sortBy('name')->values() : null,
                'map_data_top_played' => $mapData ? $mapData->sortByDesc('games_played')->values() : null,
                'map_data_top_win_rate' => $mapWinRateFiltered ? $mapWinRateFiltered->sortByDesc('win_rate')->values() : null,
                'map_data_top_latest_played' => $mapData ? $mapData->sortByDesc('latest_game')->values() : null,

                'hero_data_top_played' => $heroDataStats ? $heroDataStats->sortByDesc('games_played')->values() : null,
                'hero_data_top_win_rate' => $heroWinRateFiltered ? $heroWinRateFiltered->sortByDesc('win_rate')->values() : null,
                'hero_data_top_latest_played' => $heroDataStats ? $heroDataStats->sortByDesc('latest_game')->values() : null,
                'hero_data_all_heroes' => $heroDataStats ? $heroDataStats->sortBy('name')->values() : null,

                'latestGames' => $latestGames,
                'top_build' => $topBuild,
                'top_build_season' => $topBuildSeason,
            ];
        })->values()->sortBy('name')->values()->all();

        if ($minimum_games && $minimum_games > 0) {
            $filteredData = array_filter($returnData, function ($item) use ($minimum_games) {
                return $item['games_played'] >= $minimum_games;
            });

            $returnData = array_values($filteredData);
        }

        return $returnData;
    }

    /** The most played build as talentBuilds()[0] gives it: the first counted wins a tie. */
    private function topBuild(array $builds, $hero, $talentData): ?array
    {
        $top = null;

        foreach ($builds as $build => [$games, $wins]) {
            $talents = explode('|', $build);

            foreach ($talents as $talent) {
                if (! $talentData->has($talent)) {
                    continue 2;
                }
            }

            if (! $top || $games > $top[1]) {
                $top = [$talents, $games, $wins];
            }
        }

        if (! $top) {
            return null;
        }

        [$talents, $games, $wins] = $top;
        $data = ['wins' => $wins, 'losses' => $games - $wins, 'games_played' => $games];

        foreach (self::TALENT_LEVELS as $index => $level) {
            $data[$level] = $talentData[$talents[$index]];
        }

        $data['win_rate'] = round(($wins / $games) * 100, 2);
        $data['hero'] = $hero;

        return $data;
    }

    /**
     * latestGames can hold games stored before their MMR was calculated, at 1800. Swaps in the calculated ratings once
     * they exist, as the profile does, so each is looked up until it lands.
     */
    private function refreshPendingRatings(string $paramsHash, array $state, $blizz_id): array
    {
        $pending = array_filter($state['latest'] ?? [], fn ($game) => round(1800 + 40 * $game['player_conservative_rating']) == 1800 && empty($game['mmr_failed']));

        if (! $pending) {
            return $state;
        }

        $found = Player::join('replay', 'replay.replayID', '=', 'player.replayID')
            ->select('player.replayID', 'player.player_conservative_rating', 'player.player_change', 'player.hero_conservative_rating', 'player.hero_change', 'player.role_conservative_rating', 'player.role_change', 'player.map_conservative_rating', 'player.map_change', 'replay.mmr_ran')
            ->whereIn('player.replayID', array_column($pending, 'replayID'))
            ->where('player.blizz_id', $blizz_id)
            ->get();
        $ratings = $found->reject(fn ($rating) => round(1800 + 40 * $rating->player_conservative_rating) == 1800)->keyBy('replayID');
        // The calculator couldn't rate these, so they never will be: stop looking
        $failed = $found->where('mmr_ran', -1)->pluck('replayID')->flip();

        if ($ratings->isEmpty() && $failed->isEmpty()) {
            return $state;
        }

        $apply = function (array $state) use ($ratings, $failed) {
            foreach ($state['latest'] as &$game) {
                if ($failed->has($game['replayID'])) {
                    $game['mmr_failed'] = true;
                }

                if (! $rating = $ratings->get($game['replayID'])) {
                    continue;
                }

                foreach (['player', 'hero', 'role', 'map'] as $type) {
                    $game["{$type}_conservative_rating"] = $rating->{"{$type}_conservative_rating"};
                    $game["{$type}_change"] = $rating->{"{$type}_change"};
                }
            }
            unset($game);

            return $state;
        };

        // Under the state lock and onto the stored row, so games added meanwhile aren't overwritten
        $this->withStateLock($paramsHash, function () use ($paramsHash, $apply) {
            $row = PlayerStatsCache::where('params_hash', $paramsHash)->first();

            if ($row) {
                $row->update(['data' => json_encode($apply(json_decode($row->data, true)))]);
            }
        });

        return $apply($state);
    }

    /**
     * Season history ignores the season and date filters, so it is its own row, shared by every season filter.
     * Totals per season id: ['games' => n, 'wins' => n]. Null for all pages.
     */
    private function seasonHistoryState(Request $request, array $filters): ?array
    {
        if ($filters['type'] != 'single') {
            return null;
        }

        $paramsHash = $this->seasonHistoryHash($request);
        $fetch = fn ($since, $until) => Replay::join('player', 'player.replayID', '=', 'replay.replayID')
            ->join('heroes', 'heroes.id', '=', 'player.hero')
            ->tap(fn ($query) => $this->applyFilters($query, $filters))
            ->tap(fn ($query) => $this->addedBetween($query, $since, $until))
            ->select('game_date', 'winner')
            ->toBase()
            ->get();
        $merge = fn ($totals, $games) => $this->mergeSeasonHistory($totals, $games);

        return $this->currentState($paramsHash, (int) $request['blizz_id'], (int) $request['region'], $this->newGamesFilter($filters, false), $fetch, $merge)
            ?? $this->buildState($paramsHash, (int) $request['blizz_id'], (int) $request['region'], $fetch, $merge);
    }

    private function mergeSeasonHistory(?array $totals, $games): array
    {
        $totals ??= [];
        $seasons = collect($this->globalDataService->getSeasonsData())->sortBy('id')->values();

        foreach ($games as $game) {
            $season = $seasons->first(fn ($season) => $game->game_date >= $season->start_date && $game->game_date < $season->end_date);
            if (! $season) {
                continue;
            }
            $totals[$season->id]['games'] = ($totals[$season->id]['games'] ?? 0) + 1;
            $totals[$season->id]['wins'] = ($totals[$season->id]['wins'] ?? 0) + ($game->winner == 1 ? 1 : 0);
        }

        return $totals;
    }

    /**
     * Win rate per season over all of the player's seasons, ignoring the season and date
     * filters. Runs from their first season to their latest; seasons in between with no
     * games have a null win rate.
     */
    private function seasonHistory(array $totals, $seasons): array
    {
        $seasons = collect($seasons)->sortBy('id')->values();

        if (! $totals) {
            return [];
        }

        return $seasons
            ->whereBetween('id', [min(array_keys($totals)), max(array_keys($totals))])
            ->map(function ($season) use ($totals) {
                $games = $totals[$season->id]['games'] ?? 0;
                $wins = $totals[$season->id]['wins'] ?? 0;

                return [
                    'id' => $season->id,
                    'x_label' => 'S'.$season->season.' '.$season->year,
                    'games_played' => $games,
                    'wins' => $wins,
                    'losses' => $games - $wins,
                    'win_rate' => $games ? round($wins / $games * 100, 2) : null,
                ];
            })
            ->values()
            ->all();
    }

    private function paramsHash(Request $request): string
    {
        return hash('sha256', json_encode(GlobalCacheKey::normalize([
            'blizz_id' => $request['blizz_id'],
            'region' => $request['region'],
            'type' => $request['type'],
            'page' => $request['page'],
            'game_type' => $request['game_type'],
            'hero' => $request['hero'],
            'role' => $request['role'],
            'game_map' => $request['game_map'],
            'season' => $request['season'],
            'start_date' => $request['start_date'],
            'end_date' => $request['end_date'],
            'version' => $request['type'] == 'all' && $request['page'] == 'map' ? self::ALL_MAPS_CACHE_VERSION : self::CACHE_VERSION,
            'seasons' => $this->seasonDatesKey(),
        ])));
    }

    private function seasonHistoryHash(Request $request): string
    {
        return hash('sha256', json_encode(GlobalCacheKey::normalize([
            'part' => 'season_history',
            'blizz_id' => $request['blizz_id'],
            'region' => $request['region'],
            'type' => $request['type'],
            'page' => $request['page'],
            'game_type' => $request['game_type'],
            'hero' => $request['hero'],
            'role' => $request['role'],
            'game_map' => $request['game_map'],
            'version' => self::CACHE_VERSION,
            'seasons' => $this->seasonDatesKey(),
        ])));
    }

    public function getHeroDataForAll($hero, $data, $field = 'mmr')
    {
        if (! is_null($data) && $hero) {
            $mmrDataset = $data->where('name', $hero->name)->first();
            if (! is_null($mmrDataset) && isset($mmrDataset->{$field})) {
                return $mmrDataset->{$field};
            }

            if (! is_null($mmrDataset) && $field === 'mmr') {
                return $mmrDataset->mmr;
            }
        }

        return null;
    }

    public function getHeroDataForAllRankTier($hero, $data, $gameType)
    {
        if (! is_null($data) && $hero) {
            $mmrDataset = $data->where('name', $hero->name)->first();
            if (! is_null($mmrDataset)) {
                $mmr = $mmrDataset->mmr;

                return $this->globalDataService->calculateSubTier($this->globalDataService->getRankTiers($gameType, $hero->id), $mmr);
            }
        }

        return null;
    }

    public function findMatch(Request $request)
    {
        // return response()->json($request->all());

        $validationRules = [
            'battletag' => 'required|string',
            'blizz_id' => 'required|integer',
            'region' => 'required|integer',
            'game_type' => ['sometimes', 'nullable', new GameTypeInputValidation],
            'hero' => ['sometimes', 'nullable', new HeroInputValidation],
            'game_map' => ['sometimes', 'nullable', new GameMapInputValidation],
            'season' => ['sometimes', 'nullable', new SeasonInputValidation],
            'start_date' => ['sometimes', 'nullable', new DateInputValidation],
            'end_date' => ['sometimes', 'nullable', new DateInputValidation],
            // Used as a column name, so only the stats the page offers.
            'role' => ['sometimes', 'nullable', new RoleInputValidation],
            'stat' => ['required', 'string', Rule::in(array_map(fn ($stat) => 'max_'.$stat, self::FINDABLE_STATS))],
            'value' => 'required|integer',
        ];

        $validator = Validator::make($request->all(), $validationRules);

        if ($validator->fails()) {
            return [
                'data' => $request->all(),
                'errors' => $validator->errors()->all(),
                'status' => 'failure to validate inputs',
            ];
        }

        $battletag = $request['battletag'];
        $blizz_id = $request['blizz_id'];
        $region = $request['region'];
        $type = $request['type'];

        if ($type == 'all') {
            $game_type = $request['game_type'] ? GameType::whereIn('short_name', (array) $request['game_type'])->pluck('type_id')->toArray() : null;
        } else {
            $game_type = $request['game_type'] ? GameType::where('short_name', $request['game_type'])->pluck('type_id')->first() : null;
        }

        $hero = $request['hero'] ? $this->globalDataService->getHeroes()->keyBy('name')[$request['hero']]->id : null;
        $minimum_games = $request['minimumgames'];
        $page = $request['page'];
        $role = $request['role'];
        // The single map page names its one map; the other pages send the multi-select
        if ($type == 'single' && $page == 'map') {
            $game_map = $request['game_map'] ? Map::where('name', $request['game_map'])->pluck('map_id')->first() : null;
        } else {
            $game_map = $request['game_map'] ? $this->globalDataService->getGameMapFilterValues((array) $request['game_map']) : null;
        }
        $season = $request['season'];
        $startDate = $request['start_date'];
        $endDate = $request['end_date'];
        $stat = str_replace('max_', '', $request['stat']);
        $value = (int) $request['value'];

        // Joins scores; the role filter applies on every page
        $where = AnalyticalDbPlayerFilters::where((int) $blizz_id, (int) $region, $game_type, $season, $startDate, $endDate).' AND has_scores = 1';
        if (($type == 'single' && $page == 'hero') || ! is_null($hero)) {
            $where .= ' AND hero = '.(int) $hero;
        }
        if ($role) {
            $where .= " AND role = '".addslashes((string) $role)."'";
        }
        if ($game_map) {
            $where .= ' AND game_map IN ('.AnalyticalDb::ints($game_map).')';
        }
        $where .= ' AND '.($stat === 'game_length' ? AnalyticalDbPlayerFilters::playedLength() : $stat).' = '.$value;

        return AnalyticalDb::rows('SELECT replay_id FROM hp.games WHERE '.$where.' ORDER BY replay_id LIMIT 1')->first()?->replay_id;
    }
}
