<?php

namespace App\Http\Controllers\V2\Player;

use App\Http\Controllers\Controller;
use App\Http\Controllers\V2\Player\Concerns\IncrementalPlayerCache;
use App\Models\GameType;
use App\Models\Map;
use App\Models\PlayerStatsCache;
use App\Rules\DateInputValidation;
use App\Rules\GameMapInputValidation;
use App\Rules\GameTypeInputValidation;
use App\Rules\HeroInputValidation;
use App\Rules\SeasonInputValidation;
use App\Support\AnalyticalDb;
use App\Support\AnalyticalDbPlayerFilters;
use App\Support\GlobalCacheKey;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class PlayerTalentsController extends Controller
{
    use IncrementalPlayerCache;

    // In the params hashes: a new version is a new row, built in full
    private const TALENTS_CACHE_VERSION = 1;

    private const BUILDS_CACHE_VERSION = 2;

    private const LEVELS = ['level_one' => 1, 'level_four' => 4, 'level_seven' => 7, 'level_ten' => 10, 'level_thirteen' => 13, 'level_sixteen' => 16, 'level_twenty' => 20];

    // The game types the hero picker's build list has a column for, as on /Global/Talents
    private const BUILDS_ALL_GAME_TYPES = ['qm', 'sl', 'ar'];

    public function show(Request $request, $battletag, $blizz_id, $region)
    {

        $validationRules = [
            'battletag' => 'required|string',
            'blizz_id' => 'required|integer',
            'region' => 'required|integer',
        ];

        if (request()->has('hero')) {
            $validationRules['hero'] = ['sometimes', 'nullable', new HeroInputValidation];
        }

        $validator = Validator::make(compact('battletag', 'blizz_id', 'region'), $validationRules);

        if ($validator->fails()) {
            if (config('app.env') === 'production') {
                return \Redirect::to('/');
            } else {
                return [
                    'data' => $request->all(),
                    'status' => 'failure to validate inputs',
                ];
            }
        }

        $userinput = $this->globalDataService->getHeroModel($request['hero']);

        return view('Player.talentData')->with([
            'bladeGlobals' => $this->globalDataService->getBladeGlobals(),
            'playerloadsetting' => $this->globalDataService->getPlayerLoadSettings(),

            'userinput' => $userinput,
            'battletag' => $battletag,
            'blizz_id' => $blizz_id,
            'region' => $region,
            'filters' => $this->globalDataService->getFilterData(),
            'talentimages' => $this->globalDataService->getPreloadTalentImageUrls(),
            'patreon' => $this->globalDataService->checkIfSiteFlair($blizz_id, $region),
            'heroes' => $this->globalDataService->getHeroes(),
            'gametypedefault' => $this->globalDataService->getPlayerGameTypeDefault(),
        ]);
    }

    public function getPlayerTalentData(Request $request)
    {
        // return response()->json($request->all());

        $validationRules = [
            'battletag' => 'required|string',
            'blizz_id' => 'required|integer',
            'region' => 'required|integer',
            'game_type' => ['required', new GameTypeInputValidation],
            'hero' => ['required', new HeroInputValidation],
            'season' => ['sometimes', 'nullable', new SeasonInputValidation],
            'game_map' => ['sometimes', 'nullable', new GameMapInputValidation],
            'start_date' => ['sometimes', 'nullable', new DateInputValidation],
            'end_date' => ['sometimes', 'nullable', new DateInputValidation],
        ];

        $validator = Validator::make($request->all(), $validationRules);

        if ($validator->fails()) {
            return [
                'data' => $request->all(),
                'errors' => $validator->errors()->all(),
                'status' => 'failure to validate inputs',
            ];
        }

        $blizz_id = (int) $request['blizz_id'];
        $region = (int) $request['region'];
        $gameType = GameType::whereIn('short_name', (array) $request['game_type'])->pluck('type_id')->toArray();
        $hero = $this->globalDataService->getHeroes()->keyBy('name')[$request['hero']]->id;
        $season = $request['season'];
        $game_map = $request['game_map'] ? Map::whereIn('name', $request['game_map'])->pluck('map_id')->toArray() : null;
        $startDate = $request['start_date'];
        $endDate = $request['end_date'];

        $filters = function ($query) use ($hero, $gameType, $season, $game_map, $startDate, $endDate) {
            $query->where('player.hero', $hero)
                ->whereIn('replay.game_type', $gameType)
                ->when(! is_null($game_map), fn ($query) => $query->whereIn('replay.game_map', $game_map));
            $this->globalDataService->applySeasonsOrDateRange($query, $season, $startDate, $endDate, 'replay.game_date');
        };
        $fetch = fn (?string $since, string $until) => $this->talentRows($blizz_id, $region, $filters, $since, $until);
        $merge = fn (?array $state, $rows) => $this->addTalentCounts($state, $rows);

        $paramsHash = hash('sha256', json_encode(GlobalCacheKey::normalize([
            'page' => 'player_talents',
            'version' => self::TALENTS_CACHE_VERSION,
            'blizz_id' => $blizz_id,
            'region' => $region,
            'game_type' => $gameType,
            'hero' => $hero,
            'season' => $season,
            'season_dates' => $this->seasonFilterKey($season),
            'game_map' => $game_map,
            'start_date' => $startDate,
            'end_date' => $endDate,
        ])));

        $state = $this->addTalentCounts(null, $this->analyticalDbTalentRows(
            AnalyticalDbPlayerFilters::where($blizz_id, $region, $gameType, $season, $startDate, $endDate)
            .' AND hero = '.(int) $hero
            .(is_null($game_map) ? '' : ' AND game_map IN ('.AnalyticalDb::ints($game_map).')')
        ));

        $talentData = $this->globalDataService->getAllTalentsKeyed();

        $heroData = $this->globalDataService->getHeroes();
        $heroData = $heroData->keyBy('id');

        return [
            'talentData' => $this->getHeroTalentData($state['talents'], $talentData),
            'buildData' => $this->playerTalentBuilds($state['builds'], $heroData[$hero], $talentData),
        ];
    }

    /**
     * talentRows from analyticaldb's hp.games, as one row per game type and set of talents with its games and wins.
     * Oldest replay first, so the counts fill in the order the per-game rows did.
     */
    private function analyticalDbTalentRows(string $where)
    {
        return AnalyticalDb::rows('SELECT game_type, '.implode(', ', array_keys(self::LEVELS)).', count() AS games, countIf(winner = 1) AS wins
            FROM hp.games WHERE '.$where.' AND has_talents = 1
            GROUP BY game_type, '.implode(', ', array_keys(self::LEVELS)).'
            ORDER BY min(replay_id)');
    }

    /** One row per game: game type, result and the seven talents, for replays added in (since, until]. */
    private function talentRows(int $blizz_id, int $region, callable $filters, ?string $since, string $until)
    {
        return DB::table('replay')
            ->join('player', 'player.replayID', '=', 'replay.replayID')
            ->join('talents', function ($join) {
                $join->on('talents.replayID', '=', 'replay.replayID')
                    ->on('talents.battletag', '=', 'player.battletag');
            })
            ->select([
                'replay.game_type AS game_type',
                'player.winner AS winner',
                'talents.level_one AS level_one',
                'talents.level_four AS level_four',
                'talents.level_seven AS level_seven',
                'talents.level_ten AS level_ten',
                'talents.level_thirteen AS level_thirteen',
                'talents.level_sixteen AS level_sixteen',
                'talents.level_twenty AS level_twenty',
            ])
            ->where('player.blizz_id', $blizz_id)
            ->where('replay.region', $region)
            ->tap($filters)
            ->when(! is_null($since), fn ($query) => $query->where('replay.date_added', '>', $since))
            ->where('replay.date_added', '<=', $until)
            ->tap(fn ($query) => $this->globalDataService->excludeDuplicateReplays($query))
            ->get();
    }

    /**
     * Adds games to the Talents tables state: talents ['level|talent'] => [games, wins], builds ['t1|...|t20'] => [games, wins].
     * Talents are checked against the game data on read, so a talent added to it later shows up.
     */
    private function addTalentCounts(?array $state, $rows): array
    {
        $state ??= ['talents' => [], 'builds' => []];

        foreach ($rows as $row) {
            // A grouped row (analyticalDbTalentRows) counts its games; a per-game row counts one
            $games = (int) ($row->games ?? 1);
            $won = isset($row->wins) ? (int) $row->wins : ($row->winner == 1 ? 1 : 0);
            $talents = [];

            foreach (self::LEVELS as $levelKey => $level) {
                $talentId = (int) $row->$levelKey;

                if ($talentId === 0) {
                    continue;
                }

                $talents[] = $talentId;
                $count = &$state['talents'][$level.'|'.$talentId];
                $count ??= [0, 0];
                $count[0] += $games;
                $count[1] += $won;
                unset($count);
            }

            if (count($talents) === count(self::LEVELS)) {
                $count = &$state['builds'][implode('|', $talents)];
                $count ??= [0, 0];
                $count[0] += $games;
                $count[1] += $won;
                unset($count);
            }
        }

        return $state;
    }

    /** A talent no longer in the game, picked at a tier it's no longer on, or with no game data (no title or description). */
    private function isOldTalent($talent, int $level): bool
    {
        return ($talent['status'] ?? null) === 'removed'
            || empty($talent['title']) || empty($talent['description'])
            || ($talent['level'] != 0 && $talent['level'] != $level);
    }

    /**
     * The player's most played builds, as talentBuilds() gives them: up to 7 with only current talents, then up to 7
     * with an old one, flagged outdated, their old talents marked removed. The page hides the outdated ones unless asked,
     * and lists them after the current ones, so an old build is never the top one.
     */
    private function playerTalentBuilds(array $buildCounts, $hero, $talentData): array
    {
        $levels = self::LEVELS;
        $builds = [];

        foreach ($buildCounts as $key => [$games, $wins]) {
            $talents = array_combine(array_keys($levels), explode('|', $key));

            if (collect($talents)->contains(fn ($talentId) => ! $talentData->has($talentId))) {
                continue;
            }

            $builds[] = ['wins' => $wins, 'losses' => $games - $wins, 'games_played' => $games, 'talents' => $talents];
        }

        usort($builds, fn ($a, $b) => $b['games_played'] - $a['games_played']);

        $current = [];
        $outdated = [];

        foreach ($builds as $build) {
            $data = ['wins' => $build['wins'], 'losses' => $build['losses'], 'games_played' => $build['games_played'], 'outdated' => false];

            foreach ($build['talents'] as $levelKey => $talentId) {
                $talent = $talentData[$talentId];
                if ($this->isOldTalent($talent, $levels[$levelKey])) {
                    $talent = array_merge($talent->toArray(), ['status' => 'removed']);
                    $data['outdated'] = true;
                }
                $data[$levelKey] = $talent;
            }

            $data['win_rate'] = round(($build['wins'] / $build['games_played']) * 100, 2);
            $data['hero'] = $hero;

            if ($data['outdated']) {
                if (count($outdated) < 7) {
                    $outdated[] = $data;
                }
            } elseif (count($current) < 7) {
                $current[] = $data;
            }

            if (count($current) >= 7 && count($outdated) >= 7) {
                break;
            }
        }

        return array_merge($current, $outdated);
    }

    private function getHeroTalentData(array $talentCounts, $talentData)
    {
        $returnData = [];

        // Tier from the replay slot, so a talent that moved tiers counts under each
        foreach ($talentCounts as $key => [$games, $wins]) {
            [$level, $talentId] = array_map('intval', explode('|', $key));

            if (! $talentData->has($talentId)) {
                continue;
            }

            $returnData[] = ['wins' => $wins, 'losses' => $games - $wins, 'level' => $level, 'talent' => $talentData[$talentId]];
        }

        $formattedData = [];
        $levelTotals = [];

        foreach ($returnData as $data) {
            $levelTotals[$data['level']] = ($levelTotals[$data['level']] ?? 0) + $data['wins'] + $data['losses'];
        }

        foreach ($returnData as $data) {
            $level = $data['level'];
            $talent = $data['talent'];

            if ($this->isOldTalent($talent, $level)) {
                $talent = array_merge($talent->toArray(), ['status' => 'removed']);
            }

            $formattedData[$level][] = [
                'win_rate' => ($data['wins'] + $data['losses']) > 0 ? round(($data['wins'] / ($data['wins'] + $data['losses'])) * 100, 2) : 0,
                'wins' => $data['wins'],
                'losses' => $data['losses'],
                'sort' => $data['talent']['sort'],
                'level' => $level,
                'popularity' => round((($data['losses'] + $data['wins']) / $levelTotals[$level]) * 100, 2),
                'games_played' => $data['wins'] + $data['losses'],
                'talentInfo' => $talent,
            ];
        }

        return $formattedData;
    }

    /**
     * Ids of the heroes the player has QM, SL or ARAM games on, all time or in the given season, with every one's
     * builds from one query. The page only asks per hero for heroes missing from builds, so it asks for none.
     */
    public function getPlayerTalentBuildHeroes(Request $request)
    {
        $validator = Validator::make($request->all(), $this->buildsValidationRules());

        if ($validator->fails()) {
            return [
                'data' => $request->all(),
                'errors' => $validator->errors()->all(),
                'status' => 'failure to validate inputs',
            ];
        }

        $season = $request['season'];

        $where = AnalyticalDbPlayerFilters::where((int) $request['blizz_id'], (int) $request['region'], $this->buildsGameTypes()->keys()->all(), $season);
        $heroIds = AnalyticalDb::rows("SELECT DISTINCT hero FROM hp.games WHERE $where ORDER BY hero")
            ->pluck('hero')
            ->values();

        $levels = implode(', ', array_keys(self::LEVELS));
        $rows = AnalyticalDb::rows("SELECT hero, game_type, $levels, count() AS games, countIf(winner = 1) AS wins
            FROM hp.games WHERE $where AND has_talents = 1 GROUP BY hero, game_type, $levels")->groupBy('hero');

        // A hero with no complete build is an empty entry, so the page doesn't ask for it again
        $heroes = $this->globalDataService->getHeroes()->keyBy('id');
        $builds = [];
        foreach ($heroIds as $heroId) {
            if ($heroes->has($heroId)) {
                $builds[$heroes[$heroId]->name] = $this->topBuilds($this->addBuildCounts([], $rows->get($heroId, collect())), $heroes[$heroId]) ?: new \stdClass;
            }
        }

        return [
            'heroes' => $heroIds,
            'builds' => $builds ?: new \stdClass,
        ];
    }

    /**
     * Builds for every hero whose stored counts already include the player's latest game,
     * read in one query, so a repeat visit only asks for the heroes with something new.
     */
    private function upToDateHeroBuilds(Request $request, $heroIds): array
    {
        if (! $this->globalDataService->usesProductionCaching() || $heroIds->isEmpty()) {
            return [];
        }

        $heroes = $this->globalDataService->getHeroes()->keyBy('id');
        $hashes = $heroIds->filter(fn ($heroId) => $heroes->has($heroId))
            ->mapWithKeys(fn ($heroId) => [$this->heroBuildsParamsHash($request, $heroId) => $heroId]);

        $rows = PlayerStatsCache::whereIn('params_hash', $hashes->keys())
            ->whereNotNull('counted_until')
            ->get();

        $until = $this->globalDataService->countCutoff();
        $oldest = $rows->min('counted_until');

        if ($until && $oldest && $oldest < $until) {
            if ($this->globalDataService->hasGamesAddedBetween((int) $request['blizz_id'], (int) $request['region'], $oldest, $until, $this->heroBuildsFilters($request))) {
                // Only the rows already counted up to the cutoff; the page asks for the rest one by one
                $rows = $rows->filter(fn ($row) => $row->counted_until >= $until);
            } else {
                // Nothing new on any hero: move old cutoffs up, as currentState() does, so the next check looks at fewer replays
                PlayerStatsCache::whereIn('params_hash', $rows->pluck('params_hash'))
                    ->where('counted_until', '<=', Carbon::parse($until)->subSeconds($this->cutoffRefreshSeconds)->toDateTimeString())
                    ->update(['counted_until' => $until]);
            }
        }

        $builds = [];

        foreach ($rows as $row) {
            $hero = $heroes[$hashes[$row->params_hash]];
            // Heroes with no complete build still count as done: an empty entry, not a re-request
            $builds[$hero->name] = $this->topBuilds(json_decode($row->data, true) ?? [], $hero) ?: new \stdClass;
        }

        return $builds;
    }

    /**
     * One hero's most played build per game type, for the Talents hero picker.
     *
     * The cache keeps every build's [games, wins] rather than the answer, so a new game
     * only adds its replays to the counts instead of rescanning the hero. Uploaded
     * replays never change, so counted games never need recounting.
     */
    public function getPlayerTalentBuildHero(Request $request)
    {
        $validator = Validator::make($request->all(), $this->buildsValidationRules() + [
            'hero' => ['required', new HeroInputValidation],
        ]);

        if ($validator->fails()) {
            return [
                'data' => $request->all(),
                'errors' => $validator->errors()->all(),
                'status' => 'failure to validate inputs',
            ];
        }

        $hero = $this->globalDataService->getHeroes()->keyBy('name')[$request['hero']];

        return response()->json($this->topBuilds($this->addBuildCounts([], $this->analyticalDbTalentRows(
            AnalyticalDbPlayerFilters::where((int) $request['blizz_id'], (int) $request['region'], $this->buildsGameTypes()->keys()->all(), $request['season'])
            .' AND hero = '.(int) $hero->id
        )), $hero));

        $blizz_id = (int) $request['blizz_id'];
        $region = (int) $request['region'];
        $paramsHash = $this->heroBuildsParamsHash($request, $hero->id);
        $filters = $this->heroBuildsFilters($request, $hero->id);
        $merge = fn (?array $counts, $rows) => $this->addBuildCounts($counts ?? [], $rows);

        // X-Player-Cache says which path ran: miss (full count), update (new games added) or hit
        $cacheState = 'hit';
        $fetch = function (?string $since, string $until) use ($blizz_id, $region, $filters, &$cacheState) {
            $cacheState = $since === null ? 'miss' : 'update';

            return $this->talentRows($blizz_id, $region, $filters, $since, $until);
        };

        if (! $this->globalDataService->usesProductionCaching()) {
            return $this->topBuilds($this->buildState($paramsHash, $blizz_id, $region, $fetch, $merge, false), $hero);
        }

        $counts = $this->currentState($paramsHash, $blizz_id, $region, $filters, $fetch, $merge)
            ?? $this->buildState($paramsHash, $blizz_id, $region, $fetch, $merge);

        return response()->json($this->topBuilds($counts, $hero))->header('X-Player-Cache', $cacheState);
    }

    private function buildsValidationRules(): array
    {
        return [
            'battletag' => 'required|string',
            'blizz_id' => 'required|integer',
            'region' => 'required|integer',
            'season' => ['sometimes', 'nullable', new SeasonInputValidation],
        ];
    }

    /** type_id => short name, for the game types the build list has a column for */
    private function buildsGameTypes()
    {
        return GameType::whereIn('short_name', self::BUILDS_ALL_GAME_TYPES)->pluck('short_name', 'type_id');
    }

    /** The builds picker's game types and season, and the hero when given, on a replay ⨝ player query. */
    private function heroBuildsFilters(Request $request, ?int $heroId = null): callable
    {
        $season = $request['season'];
        $gameTypes = $this->buildsGameTypes()->keys();

        return function ($query) use ($season, $gameTypes, $heroId) {
            $query->whereIn('replay.game_type', $gameTypes)
                ->when(! is_null($heroId), fn ($query) => $query->where('player.hero', $heroId));
            $this->globalDataService->applySeasonsOrDateRange($query, $season, null, null, 'replay.game_date');
        };
    }

    /**
     * Adds games to the counts: [game type]['t1|t4|t7|t10|t13|t16|t20'] => [games, wins].
     * Builds missing a talent are left out, as talentBuilds() does.
     */
    private function addBuildCounts(array $counts, $rows): array
    {
        $gameTypes = $this->buildsGameTypes();
        $levels = ['level_one', 'level_four', 'level_seven', 'level_ten', 'level_thirteen', 'level_sixteen', 'level_twenty'];

        foreach ($rows as $row) {
            $talents = array_map(fn ($level) => (int) $row->$level, $levels);

            if (in_array(0, $talents, true) || ! isset($gameTypes[$row->game_type])) {
                continue;
            }

            $build = &$counts[$gameTypes[$row->game_type]][implode('|', $talents)];
            $build ??= [0, 0];
            $build[0] += (int) ($row->games ?? 1);
            $build[1] += isset($row->wins) ? (int) $row->wins : ($row->winner == 1 ? 1 : 0);
            unset($build);
        }

        return $counts;
    }

    /** The hero's most played build per game type, shaped like talentBuilds() output for the page. */
    private function topBuilds(array $counts, $hero): array
    {
        $talentData = $this->globalDataService->getAllTalentsKeyed();
        $levels = ['level_one', 'level_four', 'level_seven', 'level_ten', 'level_thirteen', 'level_sixteen', 'level_twenty'];

        $returnData = [];

        foreach ($counts as $gameType => $builds) {
            $top = null;

            foreach ($builds as $key => [$games, $wins]) {
                $talents = explode('|', $key);

                if (collect($talents)->contains(fn ($talent) => ! $talentData->has($talent))) {
                    continue;
                }
                // Never an old build as the hero's top one
                if (collect($talents)->contains(fn ($talent, $index) => $this->isOldTalent($talentData[$talent], [1, 4, 7, 10, 13, 16, 20][$index]))) {
                    continue;
                }
                // Most games, then most wins, then the key, so ties always pick the same build
                if ($top === null || $games > $top[1] || ($games === $top[1] && ($wins > $top[2] || ($wins === $top[2] && strcmp($key, $top[0]) < 0)))) {
                    $top = [$key, $games, $wins, $talents];
                }
            }

            if ($top === null) {
                continue;
            }

            [, $games, $wins, $talents] = $top;
            $build = [
                'wins' => $wins,
                'losses' => $games - $wins,
                'games_played' => $games,
            ];
            foreach ($levels as $index => $level) {
                $build[$level] = $talentData[$talents[$index]];
            }
            $build['win_rate'] = round(($wins / $games) * 100, 2);
            $build['hero'] = $hero;

            $returnData[$gameType] = [$build];
        }

        return $returnData;
    }

    private function heroBuildsParamsHash(Request $request, int $heroId): string
    {
        return hash('sha256', json_encode(GlobalCacheKey::normalize([
            'page' => 'talent_build_counts_hero',
            'version' => self::BUILDS_CACHE_VERSION,
            'blizz_id' => $request['blizz_id'],
            'region' => $request['region'],
            'season' => $request['season'],
            'season_dates' => $this->seasonFilterKey($request['season']),
            'hero' => $heroId,
        ])));
    }
}
