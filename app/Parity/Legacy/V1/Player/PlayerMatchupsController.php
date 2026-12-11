<?php

/*
 * Frozen copy of app/Http/Controllers/V1/Player/PlayerMatchupsController.php before the analyticaldb port (MySQL), for php artisan
 * analyticaldb:parity. Caching off: the player_stats_cache read and async dispatch are skipped and the player_stats_cache
 * write is removed. Delete with the parity command.
 */

namespace App\Parity\Legacy\V1\Player;

use App\Http\Controllers\Controller;
use App\Models\GameType;
use App\Models\Map;
use App\Models\PlayerStatsCache;
use App\Parity\Legacy\GlobalData;
use App\Rules\DateInputValidation;
use App\Rules\GameMapInputValidation;
use App\Rules\GameTypeInputValidation;
use App\Rules\HeroInputByIDValidation;
use App\Rules\SeasonInputValidation;
use App\Services\GlobalQueryService;
use App\Support\GlobalCacheKey;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class PlayerMatchupsController extends Controller
{
    public function __construct()
    {
        parent::__construct(app(GlobalData::class));
    }

    private const CACHE_TTL_SECONDS = 1200;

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

        return view('Player.matchupData')->with([
            'bladeGlobals' => $this->globalDataService->getBladeGlobals(),
            'playerloadsetting' => $this->globalDataService->getPlayerLoadSettings(),

            'battletag' => $battletag,
            'blizz_id' => $blizz_id,
            'region' => $region,
            'filters' => $this->globalDataService->getFilterData(),
            'patreon' => $this->globalDataService->checkIfSiteFlair($blizz_id, $region),
            'gametypedefault' => $this->globalDataService->getPlayerGameTypeDefault(),

        ]);
    }

    public function getMatchupData(Request $request)
    {
        $validationRules = [
            'battletag' => 'required|string',
            'blizz_id' => 'required|integer',
            'region' => 'required|integer',
            'game_type' => ['sometimes', 'nullable', new GameTypeInputValidation],
            'season' => ['sometimes', 'nullable', new SeasonInputValidation],
            'start_date' => ['sometimes', 'nullable', new DateInputValidation],
            'end_date' => ['sometimes', 'nullable', new DateInputValidation],
            'game_map' => ['sometimes', 'nullable', new GameMapInputValidation],
            'hero' => ['sometimes', 'nullable', new HeroInputByIDValidation],
        ];

        $validator = Validator::make($request->all(), $validationRules);

        if ($validator->fails()) {
            return [
                'data' => $request->all(),
                'errors' => $validator->errors()->all(),
                'status' => 'failure to validate inputs',
            ];
        }

        if (! $this->globalDataService->usesProductionCaching()) {
            return response()->json($this->executeMatchupData($request));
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
            return response()->json($this->executeMatchupData($request));
        }

        return app(GlobalQueryService::class)->dispatchAsync(
            'PlayerMatchupData|'.$paramsHash,
            static::class,
            'executeMatchupData',
            $request->all(),
            self::CACHE_TTL_SECONDS
        );
    }

    public function executeMatchupData(Request $request)
    {
        $blizz_id = $request['blizz_id'];
        $region = $request['region'];
        $battletag = $request['battletag'];
        $game_type = $request['game_type'] ? GameType::whereIn('short_name', (array) $request['game_type'])->pluck('type_id')->toArray() : null;
        $season = $request['season'];
        $startDate = $request['start_date'];
        $endDate = $request['end_date'];
        $gameMap = $request['game_map'] ? Map::whereIn('name', $request['game_map'])->pluck('map_id')->toArray() : null;
        $inputhero = $request['hero'];

        $returnData = [];

        $heroData = $this->globalDataService->getHeroes();

        foreach ($heroData as $hero) {
            $returnData[$hero->id]['name'] = $hero->name;
            $returnData[$hero->id]['hero'] = $hero;
            $returnData[$hero->id]['ally_wins'] = 0;
            $returnData[$hero->id]['ally_losses'] = 0;
            $returnData[$hero->id]['ally_games_played'] = 0;
            $returnData[$hero->id]['enemy_wins'] = 0;
            $returnData[$hero->id]['enemy_losses'] = 0;
            $returnData[$hero->id]['enemy_games_played'] = 0;
        }
        $heroData = $heroData->keyBy('id');

        for ($i = 0; $i <= 1; $i++) {
            $subquery = DB::table('player')
                ->join('replay', 'replay.replayID', '=', 'player.replayID')
                ->where('blizz_id', $blizz_id)
                ->where('region', $region)
                ->where('team', $i)
                ->where(function ($query) use ($game_type) {
                    if (is_null($game_type)) {
                        $query->whereNot('game_type', 0);
                    } else {
                        $query->whereIn('game_type', $game_type);
                    }
                })
                ->when(! is_null($inputhero), function ($query) use ($inputhero) {
                    return $query->where('hero', $inputhero);
                })
                ->when(! is_null($gameMap), function ($query) use ($gameMap) {
                    return $query->whereIn('game_map', $gameMap);
                })
                ->tap(function ($query) use ($season, $startDate, $endDate) {
                    $this->globalDataService->applySeasonsOrDateRange($query, $season, $startDate, $endDate);
                })
                ->select('player.replayID');

            // Duplicate check on the outer query; inside the IN subquery it ran for hours
            $result = DB::table('player')
                ->whereIn('replayID', $subquery)
                ->whereNotIn('replayID', DB::table('replay_duplicates')->select('replayID'))
                ->where('blizz_id', '<>', $blizz_id)
                ->groupBy('hero', 'team', 'winner')
                ->select('hero', 'team', 'winner', DB::raw('COUNT(*) AS total'))
                ->get();

            foreach ($result as $hero => $value) {
                $returnData[$value->hero]['hero'] = $heroData[$value->hero];
                $returnData[$value->hero]['name'] = $heroData[$value->hero]['name'];
                $returnData[$value->hero]['battletag'] = $battletag;
                $returnData[$value->hero]['blizz_id'] = $blizz_id;
                $returnData[$value->hero]['region'] = $region;

                if ($value->team == $i) {
                    if ($value->winner == 0) {
                        $returnData[$value->hero]['ally_losses'] += $value->total;
                    } else {
                        $returnData[$value->hero]['ally_wins'] += $value->total;
                    }
                    $returnData[$value->hero]['ally_games_played'] = $returnData[$value->hero]['ally_wins'] + $returnData[$value->hero]['ally_losses'];
                    $returnData[$value->hero]['ally_win_rate'] = $returnData[$value->hero]['ally_games_played'] ? round(($returnData[$value->hero]['ally_wins'] / $returnData[$value->hero]['ally_games_played']) * 100, 2) : 0;
                } else {
                    if ($value->winner == 0) {
                        $returnData[$value->hero]['enemy_losses'] += $value->total;
                    } else {
                        $returnData[$value->hero]['enemy_wins'] += $value->total;
                    }
                    $returnData[$value->hero]['enemy_games_played'] = $returnData[$value->hero]['enemy_wins'] + $returnData[$value->hero]['enemy_losses'];
                    $returnData[$value->hero]['enemy_win_rate'] = $returnData[$value->hero]['enemy_games_played'] ? round(100 - ($returnData[$value->hero]['enemy_wins'] / $returnData[$value->hero]['enemy_games_played']) * 100, 2) : 0;
                }
            }
        }
        // Ally then enemy win rate, whichever rows the query returned first
        foreach ($returnData as $id => $row) {
            foreach (['ally_win_rate', 'enemy_win_rate'] as $key) {
                if (array_key_exists($key, $row)) {
                    unset($row[$key]);
                    $row[$key] = $returnData[$id][$key];
                }
            }
            $returnData[$id] = $row;
        }
        $topFiveAllyHeroes = collect($returnData)
            ->filter(function ($value, $key) {
                return $value['ally_games_played'] >= 5;
            })
            ->sortByDesc('ally_win_rate')
            ->take(5)
            ->map(function ($item) {
                $item['win_rate'] = $item['ally_win_rate'];
                $item['games_played'] = $item['ally_games_played'];

                return $item;
            })
            ->values();

        $topFiveEnemyHeroes = collect($returnData)
            ->filter(function ($value, $key) {
                return $value['enemy_games_played'] >= 5;
            })
            ->sortBy('enemy_win_rate')
            ->take(5)
            ->map(function ($item) {
                $item['win_rate'] = round(100 - $item['enemy_win_rate'], 2);
                $item['games_played'] = $item['enemy_games_played'];

                return $item;
            })
            ->values();

        $returnData = array_values($returnData);

        usort($returnData, function ($a, $b) {
            return strcmp($a['name'], $b['name']);
        });

        $returnData = ['tabledata' => $returnData, 'top_five_heroes' => $topFiveAllyHeroes, 'top_five_enemies' => $topFiveEnemyHeroes];

        return $returnData;
    }

    private function paramsHash(Request $request): string
    {
        return hash('sha256', json_encode(GlobalCacheKey::normalize([
            'page' => 'matchups',
            'blizz_id' => $request['blizz_id'],
            'region' => $request['region'],
            'battletag' => $request['battletag'],
            'game_type' => $request['game_type'],
            'season' => $request['season'],
            'start_date' => $request['start_date'],
            'end_date' => $request['end_date'],
            'hero' => $request['hero'],
            'game_map' => $request['game_map'],
        ])));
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
