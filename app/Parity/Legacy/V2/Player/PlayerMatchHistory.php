<?php

/*
 * Frozen copy of app/Http/Controllers/V2/Player/PlayerMatchHistory.php before the analyticaldb port (MySQL path only), for
 * php artisan analyticaldb:parity. Caching off, counted up to the newest game. Delete with the parity command.
 */

namespace App\Parity\Legacy\V2\Player;

use App\Http\Controllers\Controller;
use App\Models\BattletagNotAllowedDownloadReplay;
use App\Models\GameType;
use App\Models\Map;
use App\Parity\Legacy\V2\Player\Concerns\IncrementalPlayerCache;
use App\Rules\DateInputValidation;
use App\Rules\GameMapInputValidation;
use App\Rules\GameTypeInputValidation;
use App\Rules\HeroInputByIDValidation;
use App\Rules\RoleInputValidation;
use App\Rules\SeasonInputValidation;
use App\Services\GlobalQueryService;
use App\Support\GameLength;
use App\Support\GlobalCacheKey;
use App\Support\MmrStatus;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class PlayerMatchHistory extends Controller
{
    use IncrementalPlayerCache;

    private const CACHE_TTL_SECONDS = 1200;

    // Bump when the stored list changes shape: a new version is a new cache row
    private const CACHE_VERSION = 1;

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

    /**
     * Qualified, because `level` and `match_award` are not unique across the
     * joined tables.
     *
     * @return array<int, string>
     */
    private static function scoreColumns(): array
    {
        return array_map(
            fn (string $column) => 'scores.'.$column.' AS '.$column,
            self::SCORE_COLUMNS
        );
    }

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

        $latest_replay = DB::table('replay')
            ->join('player', 'player.replayID', '=', 'replay.replayID')
            ->select([
                'replay.replayID AS replayID',
            ])
            ->where('blizz_id', $blizz_id)
            ->where('region', $region)
            // Custom game pages are for opted-in participants only.
            ->where('game_type', '<>', 0)
            ->tap(fn ($query) => $this->globalDataService->excludeDuplicateReplays($query))
            ->orderByDesc('game_date')
            ->first();
        if ($latest_replay) {
            return \Redirect::to('/Match/Single/'.$latest_replay->replayID);
        } else {
            return;
        }
    }

    public function getData(Request $request)
    {

        // One hero or role, or several
        foreach (['role', 'hero'] as $field) {
            if (! is_null($request[$field]) && ! is_array($request[$field])) {
                $request->merge([$field => [$request[$field]]]);
            }
        }

        $validationRules = [
            'battletag' => 'required|string',
            'blizz_id' => 'required|integer',
            'region' => 'required|integer',
            'game_type' => ['required', new GameTypeInputValidation],
            'role' => 'sometimes|nullable|array',
            'role.*' => [new RoleInputValidation],
            'hero' => 'sometimes|nullable|array',
            'hero.*' => [new HeroInputByIDValidation],
            'game_map' => ['sometimes', 'nullable', new GameMapInputValidation],
            'season' => ['sometimes', 'nullable', new SeasonInputValidation],
            'start_date' => ['sometimes', 'nullable', new DateInputValidation],
            'end_date' => ['sometimes', 'nullable', new DateInputValidation],
            'stack_size' => ['sometimes', 'nullable', 'string', 'in:All,Solo,Duo,3 Players,4 Players,5 Players'],
            'result' => 'sometimes|nullable|in:win,loss',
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

        if (! false) {
            return response()->json($this->executeGetData($request));
        }

        $state = $this->currentState($this->listHash($request), (int) $request['blizz_id'], (int) $request['region'],
            $this->listFilters($request), $this->listFetch($request), $this->listMerge());

        if ($state !== null) {
            return response()->json($this->pageData($request, $state));
        }

        if (! $this->globalDataService->isGlobalAsyncEnabled()) {
            return response()->json($this->executeGetData($request));
        }

        return app(GlobalQueryService::class)->dispatchAsync(
            'PlayerMatchHistory|'.$this->paramsHash($request),
            static::class,
            'executeGetData',
            $request->all(),
            self::CACHE_TTL_SECONDS
        );
    }

    public function executeGetData(Request $request)
    {
        $store = false;
        $state = $this->buildState($store ? $this->listHash($request) : '', (int) $request['blizz_id'], (int) $request['region'],
            $this->listFetch($request), $this->listMerge(), $store);

        return $this->pageData($request, $state);
    }

    /** The filters on replay ⨝ player, without the player and region */
    private function listFilters(Request $request): callable
    {
        $game_type = GameType::whereIn('short_name', (array) $request['game_type'])->pluck('type_id')->toArray();
        $role = $request['role'] ? (array) $request['role'] : null;
        $hero = $request['hero'] ? (array) $request['hero'] : null;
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
        $winner = match ($request['result'] ?? null) {
            'win' => 1,
            'loss' => 0,
            default => null,
        };
        $ff_blizzid = $request['ff_blizzid'] ?? null;
        $ff_region = $request['ff_region'] ?? null;

        return function ($query) use ($game_type, $role, $hero, $game_map, $season, $startDate, $endDate, $stack_size, $winner, $ff_blizzid, $ff_region) {
            $query->whereIn('replay.game_type', $game_type)
                ->tap(function ($query) use ($season, $startDate, $endDate) {
                    $this->globalDataService->applySeasonsOrDateRange($query, $season, $startDate, $endDate, 'replay.game_date');
                })
                ->when(! is_null($game_map), function ($query) use ($game_map) {
                    return $query->whereIn('replay.game_map', $game_map);
                })
                ->when(! is_null($role), function ($query) use ($role) {
                    return $query->join('heroes', 'heroes.id', '=', 'player.hero')
                        ->whereIn('heroes.new_role', $role);
                })
                ->when(! is_null($hero), function ($query) use ($hero) {
                    return $query->whereIn('player.hero', $hero);
                })
                ->when(! is_null($stack_size), function ($query) use ($stack_size) {
                    return is_array($stack_size)
                        ? $query->whereIn('player.stack_size', $stack_size)
                        : $query->where('player.stack_size', $stack_size);
                })
                ->when(! is_null($winner), fn ($query) => $query->where('player.winner', $winner))
                ->when($ff_blizzid && $ff_region, function ($query) use ($ff_blizzid, $ff_region) {
                    return $query->where('replay.region', $ff_region)
                        ->whereExists(fn ($sub) => $sub->select(DB::raw(1))
                            ->from('player as ff')
                            ->whereColumn('ff.replayID', 'replay.replayID')
                            ->where('ff.blizz_id', $ff_blizzid));
                });
        };
    }

    /** The player's games added in the window, as [replayID, game_date] */
    private function listFetch(Request $request): callable
    {
        $filters = $this->listFilters($request);

        return fn (?string $since, string $until) => DB::table('replay')
            ->join('player', 'player.replayID', '=', 'replay.replayID')
            ->where('player.blizz_id', $request['blizz_id'])
            ->where('replay.region', $request['region'])
            ->tap(fn ($query) => $this->globalDataService->excludeDuplicateReplays($query))
            ->tap($filters)
            ->when($since, fn ($query) => $query->where('replay.date_added', '>', $since))
            ->where('replay.date_added', '<=', $until)
            ->get(['replay.replayID', 'replay.game_date']);
    }

    /** Every game for the filters as [replayID, game_date], newest first; a page is a slice of it */
    private function listMerge(): callable
    {
        return fn (?array $state, $rows) => collect($state ?? [])
            ->concat($rows->map(fn ($row) => [(int) $row->replayID, $row->game_date]))
            ->sortBy([[1, 'desc'], [0, 'desc']])
            ->values()
            ->all();
    }

    /** One page of the list, with its rows read fresh, so ratings calculated since are shown */
    private function pageData(Request $request, array $state): array
    {
        $blizz_id = $request['blizz_id'];
        $pagination_page = $request['pagination_page'];
        $perPage = 100;
        $total = count($state);

        $replayIds = collect($state)->slice(($pagination_page - 1) * $perPage, $perPage)->pluck(0)->values();

        $rows = $replayIds->isEmpty() ? collect() : DB::table('replay')
            ->join('player', 'player.replayID', '=', 'replay.replayID')
            ->leftJoin('scores', function ($join) {
                $join->on('scores.replayID', '=', 'replay.replayID')
                    ->on('scores.battletag', '=', 'player.battletag');
            })
            ->leftJoin('talents', function ($join) {
                $join->on('talents.replayID', '=', 'replay.replayID')
                    ->on('talents.battletag', '=', 'player.battletag');
            })
            ->join('heroes', 'heroes.id', '=', 'player.hero')
            ->select([
                'replay.replayID AS replayID',
                'replay.game_type AS game_type',
                'replay.game_date as game_date',
                'replay.game_map AS game_map',
                'replay.mmr_ran AS mmr_ran',
                'player.winner AS winner',
                'player.hero AS hero',
                'player_conservative_rating',
                'player_change',
                'hero_conservative_rating',
                'hero_change',
                'role_conservative_rating',
                'role_change',
                'map_conservative_rating',
                'map_change',
                'heroes.new_role as role',
                'talents.level_one AS level_one',
                'talents.level_four AS level_four',
                'talents.level_seven AS level_seven',
                'talents.level_ten AS level_ten',
                'talents.level_thirteen AS level_thirteen',
                'talents.level_sixteen AS level_sixteen',
                'talents.level_twenty AS level_twenty',
                ...self::scoreColumns(),
            ])
            ->whereIn('replay.replayID', $replayIds)
            ->where('player.blizz_id', $blizz_id)
            ->orderByDesc('replay.game_date')
            ->get();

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

            // Null until the game is rated; map MMR stays null for brawls
            foreach (['player', 'hero', 'role', 'map'] as $type) {
                $rating = $item->{"{$type}_conservative_rating"};
                $item->{"{$type}_mmr"} = $rating === null ? null : round(1800 + (40 * $rating));
                $item->{"{$type}_change"} = $rating === null ? null : $item->{"{$type}_change"};
            }
            $item->mmr_status = MmrStatus::of($item->mmr_ran);
            unset($item->mmr_ran);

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
            $result->withPath(url('/api/v2/player/match/history'));
        }

        return $result->toArray();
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
        $replays = DB::table('replay')
            ->join('player', 'player.replayID', '=', 'replay.replayID')
            ->whereIn('replay.replayID', $request['replayIDs'])
            ->where('player.blizz_id', $blizz_id)
            ->where('replay.region', $region)
            ->when(! $showCustomGames, fn ($query) => $query->where('replay.game_type', '<>', 0))
            ->get(['replay.replayID', 'replay.game_type', 'replay.game_length', 'replay.date_added', 'player.team'])
            ->keyBy('replayID');

        $players = $replays->isEmpty() ? collect() : DB::table('player')
            ->join('battletags', 'battletags.player_id', '=', 'player.battletag')
            ->whereIn('player.replayID', $replays->keys())
            ->get([
                'player.replayID',
                'player.blizz_id',
                'player.hero',
                'player.team',
                'player.party',
                'player.hero_level',
                'player.mastery_taunt',
                'player.player_conservative_rating',
                'battletags.battletag',
                'battletags.account_level',
            ])
            ->groupBy('replayID');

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

    // The async job's key, one page
    private function paramsHash(Request $request): string
    {
        return hash('sha256', json_encode(GlobalCacheKey::normalize([
            'page' => 'match_history',
            'version' => self::CACHE_VERSION,
            ...$this->filterParams($request),
            'season_dates' => $this->seasonFilterKey($request['season']),
            'pagination_page' => $request['pagination_page'],
            'links' => $request['links'],
        ])));
    }

    // The stored list of games, shared by every page
    private function listHash(Request $request): string
    {
        return hash('sha256', json_encode(GlobalCacheKey::normalize([
            'page' => 'match_history_list',
            'version' => self::CACHE_VERSION,
            ...$this->filterParams($request),
            'season_dates' => $this->seasonFilterKey($request['season']),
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
            'result' => $request['result'],
            'ff_blizzid' => $request['ff_blizzid'],
            'ff_region' => $request['ff_region'],
        ];
    }
}
