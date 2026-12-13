<?php

namespace App\Http\Controllers\V1\Player;

use App\Http\Controllers\Controller;
use App\Models\BattletagNotAllowedDownloadReplay;
use App\Models\GameType;
use App\Models\Map;
use App\Models\PlayerStatsCache;
use App\Rules\DateInputValidation;
use App\Rules\GameMapInputValidation;
use App\Rules\GameTypeInputValidation;
use App\Rules\HeroInputByIDValidation;
use App\Rules\RoleInputValidation;
use App\Rules\SeasonInputValidation;
use App\Services\GlobalQueryService;
use App\Support\AnalyticalDb;
use App\Support\GameLength;
use App\Support\GlobalCacheKey;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class PlayerMatchHistory extends Controller
{
    private const CACHE_TTL_SECONDS = 1200;

    /**
     * Every stat column on `scores`.
     *
     * The join was commented out here for a long time, so match history carried
     * no stat line at all. The public API's `players/matches` replaces the old
     * `/Player/Replays`, which did return these — without them a caller has to
     * fetch each match separately to get a stat it used to receive in bulk.
     *
     * The site's own match history does not render them yet.
     */
    private const SCORE_COLUMNS = [
        'level', 'kills', 'assists', 'takedowns', 'deaths', 'highest_kill_streak',
        'hero_damage', 'siege_damage', 'structure_damage', 'minion_damage',
        'creep_damage', 'summon_damage', 'time_cc_enemy_heroes', 'healing',
        'self_healing', 'damage_taken', 'experience_contribution', 'town_kills',
        'time_spent_dead', 'merc_camp_captures', 'watch_tower_captures',
        'meta_experience', 'match_award', 'protection_allies', 'silencing_enemies',
        'rooting_enemies', 'stunning_enemies', 'clutch_heals', 'escapes',
        'vengeance', 'outnumbered_deaths', 'teamfight_escapes', 'teamfight_healing',
        'teamfight_damage_taken', 'teamfight_hero_damage', 'multikill',
        'physical_damage', 'spell_damage', 'regen_globes', 'first_to_ten',
        'time_on_fire',
    ];

    public function show(Request $request, $battletag, $blizz_id, $region)
    {
        $validationRules = [
            'battletag' => 'required|string',
            'blizz_id' => 'required|integer',
            'region' => 'required|integer',
        ];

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

        $showcustomgames = $this->globalDataService->showcustomgames($battletag, $blizz_id, $region);
        $gametypedefault = $this->globalDataService->getPlayerGameTypeDefault();

        return view('Player.matchHistory')->with([
            'bladeGlobals' => $this->globalDataService->getBladeGlobals(),
            'playerloadsetting' => $this->globalDataService->getPlayerLoadSettings(),
            'playermatchtablestyle' => $this->globalDataService->getPlayerMatchStyle(),
            'battletag' => $battletag,
            'blizz_id' => $blizz_id,
            'region' => $region,
            'filters' => $this->globalDataService->getFilterData(),
            'gametypedefault' => $gametypedefault,
            'patreon' => $this->globalDataService->checkIfSiteFlair($blizz_id, $region),
            'showcustomgames' => $showcustomgames,
            'urlparameters' => $request->query(),
            'analyticsCutover' => config('analytics.cutover'),
            'replayDownloadBlocked' => Auth::check() && BattletagNotAllowedDownloadReplay::where('battletag', Auth::user()->battletag)->exists(),
        ]);
    }

    public function showLatest(Request $request, $battletag, $blizz_id, $region)
    {
        $validationRules = [
            'battletag' => 'required|string',
            'blizz_id' => 'required|integer',
            'region' => 'required|integer',
        ];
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

        // Custom game pages are for opted-in participants only.
        $latest_replay = AnalyticalDb::rows('SELECT replay_id AS replayID FROM hp.games WHERE blizz_id = '.(int) $blizz_id
            .' AND region = '.(int) $region.' AND game_type != 0 AND is_duplicate = 0 ORDER BY game_date DESC, replay_id DESC LIMIT 1')->first();
        if ($latest_replay) {
            return \Redirect::to('/Match/Single/'.$latest_replay->replayID);
        } else {
            return;
        }
    }

    public function getData(Request $request)
    {

        // return response()->json($request->all());

        $validationRules = [
            'battletag' => 'required|string',
            'blizz_id' => 'required|integer',
            'region' => 'required|integer',
            'game_type' => ['required', new GameTypeInputValidation],
            'role' => ['sometimes', 'nullable', new RoleInputValidation],
            'hero' => ['sometimes', 'nullable', new HeroInputByIDValidation],
            'game_map' => ['sometimes', 'nullable', new GameMapInputValidation],
            'season' => ['sometimes', 'nullable', new SeasonInputValidation],
            'start_date' => ['sometimes', 'nullable', new DateInputValidation],
            'end_date' => ['sometimes', 'nullable', new DateInputValidation],
            'stack_size' => ['sometimes', 'nullable', 'string', 'in:All,Solo,Duo,3 Players,4 Players,5 Players'],
            'pagination_page' => 'required|integer|min:1',
            'ff_blizzid' => 'sometimes|nullable|integer',
            'ff_region' => 'sometimes|nullable|integer',
            'links' => 'sometimes|array',
            'links.path' => 'required_with:links|string',
            'links.query' => 'sometimes|array',
        ];

        $validator = Validator::make($request->all(), $validationRules);

        if ($validator->fails()) {
            return [
                'data' => $request->all(),
                'errors' => $validator->errors()->all(),
                'status' => 'failure to validate inputs',
            ];
        }

        $ff_blizzid = $request['ff_blizzid'] ?? null;
        $ff_region = $request['ff_region'] ?? null;

        // Filtering by a second account reveals which games they were in, so they are
        // held to the same privacy rule as the player.
        if ($ff_blizzid && $ff_region
            && $this->globalDataService->isHiddenFrom($ff_blizzid, $ff_region, Auth::user())) {
            return response()->json(['status' => 'private'], 403);
        }

        if (! $this->globalDataService->usesProductionCaching()) {
            return response()->json($this->executeGetData($request));
        }

        $paramsHash = $this->paramsHash($request);

        $dbCache = PlayerStatsCache::where('params_hash', $paramsHash)->first();

        if ($dbCache) {
            $latestReplayId = $this->getLatestReplayId($request);

            if (! $latestReplayId || $dbCache->latest_replayID >= $latestReplayId) {
                return response()->json(json_decode($dbCache->data, true));
            }
        }

        if (! $this->globalDataService->isGlobalAsyncEnabled()) {
            return response()->json($this->executeGetData($request));
        }

        return app(GlobalQueryService::class)->dispatchAsync(
            'PlayerMatchHistory|'.$paramsHash,
            static::class,
            'executeGetData',
            $request->all(),
            self::CACHE_TTL_SECONDS
        );
    }

    public function executeGetData(Request $request)
    {
        $battletag = $request['battletag'];
        $blizz_id = $request['blizz_id'];
        $region = $request['region'];

        $game_type = GameType::whereIn('short_name', (array) $request['game_type'])->pluck('type_id')->toArray();
        $role = $request['role'];
        $hero = $request['hero'];
        $game_map = $request['game_map'] ? Map::whereIn('name', $request['game_map'])->pluck('map_id')->toArray() : null;
        $season = $request['season'];
        $startDate = $request['start_date'];
        $endDate = $request['end_date'];
        $stack_size = match ($request['stack_size'] ?? null) {
            'Solo' => [0, 1],
            'Duo' => 2,
            '3 Players' => 3,
            '4 Players' => 4,
            '5 Players' => 5,
            default => null,
        };

        $ff_blizzid = $request['ff_blizzid'] ?? null;
        $ff_region = $request['ff_region'] ?? null;

        $pagination_page = $request['pagination_page'];
        $perPage = 100;

        // Taken before the queries, so a game uploaded mid-query isn't stamped as included.
        $latestReplayId = $this->getLatestReplayId($request) ?? 0;

        // One row per game: the player's row on hp.games
        $where = $this->analyticalDbWhere((int) $blizz_id, (int) $region, $game_type, $season, $startDate, $endDate,
            $game_map, $role, $hero, $stack_size, $ff_blizzid, $ff_region);

        // The total is the same on every page, so it's kept apart from the page cache
        // and only recounted once the player has a newer game.
        $totalHash = $this->totalHash($request);
        $cachedTotal = PlayerStatsCache::where('params_hash', $totalHash)->first();

        if ($cachedTotal && (int) $cachedTotal->latest_replayID === $latestReplayId) {
            $total = (int) json_decode($cachedTotal->data);
        } else {
            $total = (int) AnalyticalDb::rows('SELECT count() AS total FROM hp.games WHERE '.$where)->first()->total;

            PlayerStatsCache::updateOrCreate(
                ['params_hash' => $totalHash],
                [
                    'blizz_id' => $blizz_id,
                    'region' => $region,
                    'latest_replayID' => $latestReplayId,
                    'data' => json_encode($total),
                ]
            );
        }

        $rows = AnalyticalDb::rows('SELECT replay_id AS replayID, game_type, toString(game_date) AS game_date, game_map, winner, hero,
                player_conservative_rating, player_change, hero_conservative_rating, hero_change, role_conservative_rating,
                role_change, map_conservative_rating, map_change, role, level_one, level_four, level_seven, level_ten,
                level_thirteen, level_sixteen, level_twenty, '.implode(', ', self::SCORE_COLUMNS).'
            FROM hp.games WHERE '.$where.' ORDER BY game_date DESC, replay_id DESC
            LIMIT '.$perPage.' OFFSET '.(((int) $pagination_page - 1) * $perPage));

        $result = new LengthAwarePaginator($rows, $total, $perPage, $pagination_page, ['pageName' => 'page']);

        $heroData = $this->globalDataService->getHeroes();
        $heroData = $heroData->keyBy('id');

        $talentData = $this->globalDataService->getAllTalentsKeyed();

        $maps = $this->globalDataService->getAllMapsKeyed();

        $modifiedResult = $result->map(function ($item) use ($heroData, $talentData, $maps) {
            $item->hero_id = $item->hero;
            $item->hero = $heroData[$item->hero];

            $item->game_type_id = $item->game_type;
            $item->game_type = $this->globalDataService->getGameTypeIDtoString()[$item->game_type];

            $item->game_map = $maps[$item->game_map];

            $item->player_mmr = round(1800 + (40 * $item->player_conservative_rating));
            $item->player_change = $item->player_change;
            $item->hero_mmr = round(1800 + (40 * $item->hero_conservative_rating));
            $item->hero_change = $item->hero_change;
            $item->role_mmr = round(1800 + (40 * $item->role_conservative_rating));
            $item->role_change = $item->role_change;
            // A game whose MMR is not calculated yet has no map rating
            $item->map_mmr = $item->map_conservative_rating === null ? null : round(1800 + (40 * $item->map_conservative_rating));
            $item->map_change = $item->map_conservative_rating === null ? null : $item->map_change;

            if ($item->level_one) {
                if ($item->level_one != 0) {
                    $item->level_one = $talentData->has($item->level_one) ? $talentData[$item->level_one] : null;
                }
            }

            if ($item->level_four) {
                if ($item->level_four != 0) {
                    $item->level_four = $talentData->has($item->level_four) ? $talentData[$item->level_four] : null;
                }
            }

            if ($item->level_seven) {
                if ($item->level_seven != 0) {
                    $item->level_seven = $talentData->has($item->level_seven) ? $talentData[$item->level_seven] : null;
                }
            }

            if ($item->level_ten) {
                if ($item->level_ten != 0) {
                    $item->level_ten = $talentData->has($item->level_ten) ? $talentData[$item->level_ten] : null;
                }
            }

            if ($item->level_thirteen) {
                if ($item->level_thirteen != 0) {
                    $item->level_thirteen = $talentData->has($item->level_thirteen) ? $talentData[$item->level_thirteen] : null;
                }
            }

            if ($item->level_sixteen) {
                if ($item->level_sixteen != 0) {
                    $item->level_sixteen = $talentData->has($item->level_sixteen) ? $talentData[$item->level_sixteen] : null;
                }
            }

            if ($item->level_twenty) {
                if ($item->level_twenty != 0) {
                    $item->level_twenty = $talentData->has($item->level_twenty) ? $talentData[$item->level_twenty] : null;
                }
            }

            $item->winner = $item->winner;

            return $item;
        });

        // Built in the worker, where the current URL is the worker's own. The public
        // API passes its path and the caller's filters so its page links keep them.
        if ($request['links']) {
            $result->setPageName('pagination_page');
            $result->withPath($request['links']['path'])->appends($request['links']['query'] ?? []);
        } else {
            $result->withPath(url('/api/v1/player/match/history'));
        }

        $returnData = $result->toArray();

        PlayerStatsCache::updateOrCreate(
            ['params_hash' => $this->paramsHash($request)],
            [
                'blizz_id' => $request['blizz_id'],
                'region' => $request['region'],
                'latest_replayID' => $latestReplayId,
                'data' => json_encode($returnData),
            ]
        );

        return $returnData;
    }

    /**
     * Both teams, game length and whether the replay can still be downloaded, for the
     * matches on one page. Kept out of the shared page cache because hidden players
     * depend on the viewer and replay files expire.
     */
    public function getMatchDetails(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'blizz_id' => 'required|integer',
            'region' => 'required|integer',
            'replayIDs' => 'required|array|max:100',
            'replayIDs.*' => 'integer',
        ]);

        if ($validator->fails()) {
            return [
                'data' => $request->all(),
                'errors' => $validator->errors()->all(),
                'status' => 'failure to validate inputs',
            ];
        }

        $blizz_id = $request['blizz_id'];
        $region = $request['region'];
        $showCustomGames = $this->globalDataService->showcustomgames(null, $blizz_id, $region);

        // Only games this player was in
        $replays = AnalyticalDb::rows('SELECT replay_id AS replayID, game_type, game_length, toString(date_added) AS date_added, team
            FROM hp.games WHERE replay_id IN ('.AnalyticalDb::ints($request['replayIDs']).') AND blizz_id = '.(int) $blizz_id
            .' AND region = '.(int) $region.($showCustomGames ? '' : ' AND game_type != 0').' ORDER BY replay_id')->keyBy('replayID');

        $playerRows = $replays->isEmpty() ? collect() : AnalyticalDb::rows('SELECT replay_id AS replayID, blizz_id, hero, team, party,
                hero_level, mastery_taunt, player_conservative_rating, battletag AS player_id
            FROM hp.games WHERE replay_id IN ('.AnalyticalDb::ints($replays->keys()->all()).') ORDER BY replay_id, battletag, hero');
        $battletags = $playerRows->isEmpty() ? collect() : DB::table('battletags')
            ->whereIn('player_id', $playerRows->pluck('player_id')->unique()->all())
            ->get(['player_id', 'battletag', 'account_level'])
            ->keyBy('player_id');
        // Joined battletags: a player without a battletags row isn't listed
        $players = $playerRows->filter(fn ($player) => isset($battletags[$player->player_id]))->map(function ($player) use ($battletags) {
            $row = $player->toArray();
            unset($row['player_id']);
            $row['battletag'] = $battletags[$player->player_id]->battletag;
            $row['account_level'] = $battletags[$player->player_id]->account_level;

            return (object) $row;
        })->groupBy('replayID');

        $heroData = $this->globalDataService->getHeroes()->keyBy('id');

        return $replays->map(fn ($replay) => [
            'game_length' => GameLength::played($replay->game_length, $replay->game_type),
            'downloadable' => $this->globalDataService->replayFileIsRetained($replay->date_added),
            'players' => $this->globalDataService->formatMatchPlayers(
                ($players[$replay->replayID] ?? collect())->map(fn ($player) => (array) $player)->all(),
                $blizz_id,
                $region,
                $heroData
            ),
        ]);
    }

    /** The match history filters on hp.games */
    private function analyticalDbWhere(int $blizz_id, int $region, array $game_type, $season, $startDate, $endDate,
        ?array $game_map, $role, $hero, $stack_size, $ff_blizzid, $ff_region): string
    {
        $parts = [
            'blizz_id = '.$blizz_id,
            $game_type ? 'game_type IN ('.AnalyticalDb::ints($game_type).')' : '0',
            'region = '.$region,
            $this->globalDataService->seasonsOrDateRangeSql($season, $startDate, $endDate),
            'is_duplicate = 0',
        ];
        if (! is_null($game_map)) {
            $parts[] = $game_map ? 'game_map IN ('.AnalyticalDb::ints($game_map).')' : '0';
        }
        if (! is_null($role)) {
            $parts[] = "role = '".addslashes($role)."'";
        }
        if (! is_null($hero)) {
            $parts[] = 'hero = '.(int) $hero;
        }
        if (! is_null($stack_size)) {
            $parts[] = 'stack_size IN ('.AnalyticalDb::ints($stack_size).')';
        }
        if ($ff_blizzid && $ff_region) {
            $parts[] = 'region = '.(int) $ff_region.' AND replay_id IN (SELECT replay_id FROM hp.games WHERE blizz_id = '.(int) $ff_blizzid
                .' AND region = '.(int) $ff_region.')';
        }

        return implode(' AND ', $parts);
    }

    private function paramsHash(Request $request): string
    {
        return hash('sha256', json_encode(GlobalCacheKey::normalize([
            'page' => 'match_history',
            ...$this->filterParams($request),
            'pagination_page' => $request['pagination_page'],
            'links' => $request['links'],
        ])));
    }

    private function totalHash(Request $request): string
    {
        return hash('sha256', json_encode(GlobalCacheKey::normalize([
            'page' => 'match_history_total',
            ...$this->filterParams($request),
        ])));
    }

    private function filterParams(Request $request): array
    {
        return [
            'blizz_id' => $request['blizz_id'],
            'region' => $request['region'],
            'game_type' => $request['game_type'],
            'role' => $request['role'],
            'hero' => $request['hero'],
            'game_map' => $request['game_map'],
            'season' => $request['season'],
            'start_date' => $request['start_date'],
            'end_date' => $request['end_date'],
            'stack_size' => $request['stack_size'],
            'ff_blizzid' => $request['ff_blizzid'],
            'ff_region' => $request['ff_region'],
        ];
    }

    private function getLatestReplayId(Request $request): ?int
    {
        return $this->globalDataService->latestPlayerReplayId(
            $request['blizz_id'],
            $request['region'],
            $request['game_type'],
            $request['season'],
            $request['start_date'],
            $request['end_date']
        );
    }
}
