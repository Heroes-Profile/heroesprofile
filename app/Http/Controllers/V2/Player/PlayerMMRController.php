<?php

namespace App\Http\Controllers\V2\Player;

use App\Http\Controllers\Controller;
use App\Http\Controllers\V2\Player\Concerns\IncrementalPlayerCache;
use App\Models\GameType;
use App\Models\Hero;
use App\Models\LeagueBreakdown;
use App\Models\Map;
use App\Models\MMRTypeID;
use App\Models\PlayerStatsCache;
use App\Rules\DateInputValidation;
use App\Rules\GameMapInputValidation;
use App\Rules\GameTypeInputValidation;
use App\Rules\HeroInputByIDValidation;
use App\Rules\RoleInputValidation;
use App\Rules\SeasonInputValidation;
use App\Support\AnalyticalDb;
use App\Support\AnalyticalDbPlayerFilters;
use App\Support\GlobalCacheKey;
use Carbon\Carbon;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class PlayerMMRController extends Controller
{
    use IncrementalPlayerCache;

    // Bump when the stored rows change shape: a new version is a new cache row
    private const CACHE_VERSION = 3;

    // A game still unrated after this long is dropped from the re-check list; one rated later is left off the graph
    private const PENDING_DAYS = 30;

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

        return view('Player.mmrData')->with([
            'bladeGlobals' => $this->globalDataService->getBladeGlobals(),
            'playerloadsetting' => $this->globalDataService->getPlayerLoadSettings(),
            'gametypedefault' => $this->globalDataService->getMMRGameTypeDefault(),
            'urlparameters' => $request->query(),
            'battletag' => $battletag,
            'blizz_id' => $blizz_id,
            'region' => $region,
            'filters' => $this->globalDataService->getFilterData(),
            'patreon' => $this->globalDataService->checkIfSiteFlair($blizz_id, $region),
        ]);
    }

    public function getData(Request $request)
    {

        // return response()->json($request->all());

        $validationRules = [
            'battletag' => 'required|string',
            'blizz_id' => 'required|integer',
            'region' => 'required|integer',
            'game_type' => ['sometimes', 'nullable', new GameTypeInputValidation],
            'type' => 'required|in:Player,Hero,Role,Map',
            'hero' => ['required_if:type,Hero', 'nullable', new HeroInputByIDValidation],
            'role' => ['required_if:type,Role', 'nullable', new RoleInputValidation],
            'map' => ['required_if:type,Map', 'nullable', 'string', new GameMapInputValidation],
            'season' => ['sometimes', 'nullable', new SeasonInputValidation],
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

        $game_type = GameType::where('short_name', $request['game_type'])->pluck('type_id')->first();
        $hero = $request['hero'] ? $this->globalDataService->getHeroesByID()[$request['hero']] : null;
        $type = $request['type'];
        $role = $request['role'];
        $map = $type == 'Map' ? Map::where('name', $request['map'])->first() : null;

        if ($type == 'Hero' && $hero == null) {
            return [
                'data' => $request->all(),
                'errors' => ['Hero is required when type is Hero.'],
                'status' => 'failure to validate inputs',
            ];
        }

        if ($type == 'Role' && is_null($role)) {
            return [
                'data' => $request->all(),
                'errors' => ['Role is required when type is Role.'],
                'status' => 'failure to validate inputs',
            ];
        }

        if ($type == 'Map' && is_null($map)) {
            return [
                'data' => $request->all(),
                'errors' => ['Map is required when type is Map.'],
                'status' => 'failure to validate inputs',
            ];
        }

        // Brawl maps have no map rating, so no MMR type
        $mapTypeRecord = $map ? MMRTypeID::where('name', $map->name)->first() : null;
        if ($map && is_null($mapTypeRecord)) {
            return [
                'data' => $request->all(),
                'errors' => ['Unable to find MMR type for the selected map.'],
                'status' => 'failure to validate inputs',
            ];
        }

        $rows = $this->analyticalDbRatedRows($request, $game_type, $hero, $role, $map, $type);

        // No games, or every match still waiting on its rating: nothing to place.
        if ($rows->isEmpty()) {
            return;
        }
        $heroData = $this->globalDataService->getHeroes();
        $heroData = $heroData->keyBy('id');

        $modifiedResult = $rows->map(function ($item) use ($heroData) {
            $item->hero_id = $item->hero;
            $item->hero = $heroData[$item->hero];
            $item->mmr = round(1800 + 40 * $item->rating);
            $item->mmr_change = round($item->change, 2);
            $item->winner = $item->winner == 1 ? 'True' : 'False';
            $item->x_label = $item->game_date;
            unset($item->rating, $item->change);

            return $item;
        })->values();

        $mmrType = 0;
        if ($type == 'Player') {
            $mmrType = 10000;
        } elseif ($type == 'Hero') {
            $mmrTypeRecord = MMRTypeID::where('name', $hero->name)->first();
            if (is_null($mmrTypeRecord)) {
                return [
                    'data' => $request->all(),
                    'errors' => ['Unable to find MMR type for the selected hero.'],
                    'status' => 'failure to validate inputs',
                ];
            }
            $mmrType = $mmrTypeRecord->mmr_type_id;
        } elseif ($type == 'Role') {
            $mmrTypeRecord = MMRTypeID::where('name', $role)->first();
            if (is_null($mmrTypeRecord)) {
                return [
                    'data' => $request->all(),
                    'errors' => ['Unable to find MMR type for the selected role.'],
                    'status' => 'failure to validate inputs',
                ];
            }
            $mmrType = $mmrTypeRecord->mmr_type_id;
        } elseif ($type == 'Map') {
            $mmrType = $mapTypeRecord->mmr_type_id;
        }

        $leagueBreakdown = LeagueBreakdown::where('type_role_hero', $mmrType)->where('game_type', $game_type)->get();

        foreach ($leagueBreakdown as $data) {
            $data->min_mmr = round($data->min_mmr);

            foreach ($leagueBreakdown as $dataSecond) {
                if (($dataSecond->league_tier - 1) == $data->league_tier) {
                    $data->max_mmr = round($dataSecond->min_mmr);
                    break;
                }
            }
        }
        $rankTiers = $this->globalDataService->getRankTiers($game_type, $mmrType);
        $rankTier = $this->globalDataService->calculateSubTier($rankTiers, $modifiedResult[0]->mmr);

        $rankTierName = str_replace(' ', '', strtolower(preg_replace('/\d/', '', $rankTier)));

        $leagueBreakdownArray = $leagueBreakdown->toArray();

        if (isset($rankTierName) && isset($rankTiers[$rankTierName])) {
            $fullBreakdownForTierArray = $this->globalDataService->getSubTiers($rankTiers[$rankTierName], $rankTierName);
        } else {
            $fullBreakdownForTierArray = [];
        }

        $smallestMmr = 0;

        foreach ($rankTiers as $key => $data) {
            if ($rankTierName == $key) {
                $smallestMmr = $data['min_mmr'];
            }
        }

        if ($rankTier != 'Master') {
            foreach ($leagueBreakdownArray as $key => $data) {
                if ($data['min_mmr'] === $smallestMmr) {
                    unset($leagueBreakdownArray[$key]);
                    foreach ($fullBreakdownForTierArray as $tier => $mmr) {
                        $newData = [
                            'league_breakdowns_id' => $data['league_breakdowns_id'],
                            'type_role_hero' => $data['type_role_hero'],
                            'game_type' => $data['game_type'],
                            'league_tier' => $data['league_tier'],
                            'min_mmr' => $data['min_mmr'],
                            'max_mmr' => $mmr,
                            'tier' => $tier,
                            'tierFound' => $rankTier == $tier ? true : false,
                        ];
                        array_splice($leagueBreakdownArray, $key, 0, [$newData]);
                        $key++;
                        $data['min_mmr'] = $mmr;
                    }
                }
            }
        }

        $leagueBreakdownArray = array_values($leagueBreakdownArray);
        $extendedLeagueBreakdown = collect($leagueBreakdownArray);

        return ['tableData' => $modifiedResult, 'leagueData' => $extendedLeagueBreakdown];
    }

    /** ratedRows from analyticaldb's hp.games: games waiting on a rating (mmr_status -1) left out, newest rating first */
    private function analyticalDbRatedRows(Request $request, $game_type, $hero, $role, ?Map $map, string $type): Collection
    {
        if (is_null($game_type)) {
            return collect();
        }

        $column = ['Player' => 'player', 'Hero' => 'hero', 'Role' => 'role', 'Map' => 'map'][$type];

        $where = AnalyticalDbPlayerFilters::where((int) $request['blizz_id'], (int) $request['region'], $game_type,
            $request['season'], $request['start_date'], $request['end_date']);
        if (! is_null($hero)) {
            $where .= ' AND hero = '.(int) $hero->id;
        }
        if (! is_null($role)) {
            $where .= " AND role = '".addslashes($role)."'";
        }
        if (! is_null($map)) {
            $where .= ' AND game_map = '.(int) $map->map_id;
        }

        return AnalyticalDb::rows("SELECT replay_id AS replayID, toString(game_date) AS game_date, game_map, winner, hero,
                toString(mmr_date_parsed) AS mmr_date_parsed, {$column}_conservative_rating AS rating, {$column}_change AS change
            FROM hp.games WHERE {$where} AND (mmr_status IS NULL OR mmr_status != -1)
            ORDER BY mmr_date_parsed DESC, game_date DESC, replay_id DESC")
            ->map(fn ($row) => (object) $row->toArray());
    }

    // Rated games, newest first. A game's rating never changes once set, so the cache only adds games added since its cutoff.
    private function ratedRows(Request $request, $game_type, $hero, $role, ?Map $map, string $type): Collection
    {
        $filters = function ($query) use ($request, $game_type, $hero, $role, $map) {
            $query->where('game_type', $game_type)
                ->when(! is_null($hero), fn ($query) => $query->where('hero', $hero->id))
                ->when(! is_null($role), fn ($query) => $query->whereIn('hero', Hero::select('id')->where('new_role', $role)->get()->toArray()))
                ->when(! is_null($map), fn ($query) => $query->where('replay.game_map', $map->map_id))
                ->tap(function ($query) use ($request) {
                    $this->globalDataService->applySeasonsOrDateRange($query, $request['season'], $request['start_date'], $request['end_date']);
                });
        };

        $fetch = fn (?string $since, string $until) => $this->playerRows($request, $filters)
            ->when($since, fn ($query) => $query->where('replay.date_added', '>', $since))
            ->where('replay.date_added', '<=', $until)
            ->get();

        $merge = fn (?array $state, Collection $fetched) => $this->mergeRows($state, $fetched, $type);

        if (! $this->globalDataService->usesProductionCaching()) {
            return collect($this->buildState('', $request['blizz_id'], $request['region'], $fetch, $merge, false)['rows']);
        }

        $paramsHash = $this->paramsHash($request);

        $state = $this->currentState($paramsHash, $request['blizz_id'], $request['region'], $filters, $fetch, $merge)
            ?? $this->buildState($paramsHash, $request['blizz_id'], $request['region'], $fetch, $merge);

        $state = $this->ratePending($paramsHash, $state, $request, $filters, $type);

        return collect($state['rows'])->map(fn ($row) => (object) $row);
    }

    /**
     * State: rows, the rated games keyed by replayID, newest first; pending, replayID => date_added of games still
     * waiting on a rating, which ratePending() looks up by ID until they're rated or too old.
     */
    private function mergeRows(?array $state, Collection $fetched, string $type): array
    {
        $rows = $this->compactRows($fetched->where('mmr_ran', '!=', -1), $type)->keyBy('replayID')
            ->union(collect($state['rows'] ?? [])->map(fn ($row) => (object) $row)->keyBy('replayID'));

        $pending = collect($state['pending'] ?? [])
            ->union($fetched->where('mmr_ran', -1)->pluck('date_added', 'replayID'))
            ->diffKeys($rows);

        return [
            'rows' => $rows->sortByDesc('mmr_date_parsed')->values()->all(),
            'pending' => $pending->all(),
        ];
    }

    /** Adds the pending games rated since, and drops ones too old or no longer found, onto the stored row. */
    private function ratePending(string $paramsHash, array $state, Request $request, callable $filters, string $type): array
    {
        if (empty($state['pending'])) {
            return $state;
        }

        $oldest = Carbon::now()->subDays(self::PENDING_DAYS)->toDateTimeString();
        $checked = collect($state['pending'])->filter(fn ($dateAdded) => $dateAdded >= $oldest)->keys();

        $found = $checked->isEmpty() ? collect() : $this->playerRows($request, $filters)
            ->whereIn('replay.replayID', $checked->all())
            ->get();
        $rated = $found->where('mmr_ran', '!=', -1);
        // Too old, or gone (e.g. marked a duplicate): stop checking
        $dropped = collect($state['pending'])->keys()->diff($found->pluck('replayID'));

        if ($rated->isEmpty() && $dropped->isEmpty()) {
            return $state;
        }

        $apply = function (array $state) use ($rated, $dropped, $type) {
            $state = $this->mergeRows($state, $rated, $type);
            $state['pending'] = collect($state['pending'])->except($dropped->all())->all();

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

    private function playerRows(Request $request, callable $filters): Builder
    {
        return DB::table('replay')
            ->join('player', 'player.replayID', '=', 'replay.replayID')
            ->select([
                'replay.replayID AS replayID',
                'replay.game_date as game_date',
                'replay.game_map AS game_map',
                'replay.mmr_ran AS mmr_ran',
                'replay.date_added AS date_added',
                'player.winner AS winner',
                'player.hero AS hero',
                'player.player_conservative_rating AS player_conservative_rating',
                'player.player_change AS player_change',
                'player.hero_conservative_rating AS hero_conservative_rating',
                'player.hero_change AS hero_change',
                'player.role_conservative_rating AS role_conservative_rating',
                'player.role_change AS role_change',
                'player.map_conservative_rating AS map_conservative_rating',
                'player.map_change AS map_change',
                'player.mmr_date_parsed as mmr_date_parsed',
            ])
            ->where('blizz_id', $request['blizz_id'])
            ->where('region', $request['region'])
            ->tap(fn ($query) => $this->globalDataService->excludeDuplicateReplays($query))
            ->tap($filters)
            ->orderByDesc('mmr_date_parsed');
    }

    // Only the rating for this page's type is kept
    private function compactRows(Collection $rows, string $type): Collection
    {
        $column = ['Player' => 'player', 'Hero' => 'hero', 'Role' => 'role', 'Map' => 'map'][$type];

        return $rows->map(fn ($row) => (object) [
            'replayID' => $row->replayID,
            'game_date' => $row->game_date,
            'game_map' => $row->game_map,
            'winner' => $row->winner,
            'hero' => $row->hero,
            'mmr_date_parsed' => $row->mmr_date_parsed,
            'rating' => $row->{$column.'_conservative_rating'},
            'change' => $row->{$column.'_change'},
        ])->values();
    }

    private function paramsHash(Request $request): string
    {
        return hash('sha256', json_encode(GlobalCacheKey::normalize([
            'page' => 'mmr',
            'version' => self::CACHE_VERSION,
            'season_dates' => $this->seasonFilterKey($request['season']),
            'blizz_id' => $request['blizz_id'],
            'region' => $request['region'],
            'game_type' => $request['game_type'],
            'type' => $request['type'],
            'hero' => $request['hero'],
            'role' => $request['role'],
            'map' => $request['map'],
            'season' => $request['season'],
            'start_date' => $request['start_date'],
            'end_date' => $request['end_date'],
        ])));
    }
}
