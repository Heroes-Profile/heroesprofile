<?php

namespace App\Http\Controllers\V2\Player;

use App\Http\Controllers\Controller;
use App\Http\Controllers\V2\Player\Concerns\IncrementalPlayerCache;
use App\Models\GameType;
use App\Models\Map;
use App\Rules\DateInputValidation;
use App\Rules\GameMapInputValidation;
use App\Rules\GameTypeInputValidation;
use App\Rules\HeroInputByIDValidation;
use App\Rules\SeasonInputValidation;
use App\Support\AnalyticalDb;
use App\Support\AnalyticalDbPlayerFilters;
use App\Support\GlobalCacheKey;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class PlayerMatchupsController extends Controller
{
    use IncrementalPlayerCache;

    private const CACHE_TTL_SECONDS = 1200;

    private const CACHE_VERSION = 2;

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

        return response()->json($this->matchupResponse($request, $this->analyticalDbCounts($request)));
    }

    /** mergeCounts' state from hp.games, using the allies and enemies on the player's own rows */
    private function analyticalDbCounts(Request $request): array
    {
        $where = AnalyticalDbPlayerFilters::where((int) $request['blizz_id'], (int) $request['region'],
            $request['game_type'] ? GameType::whereIn('short_name', (array) $request['game_type'])->pluck('type_id')->all() : null,
            $request['season'], $request['start_date'], $request['end_date']);
        if ($request['game_map']) {
            $where .= ' AND game_map IN ('.AnalyticalDb::ints(Map::whereIn('name', (array) $request['game_map'])->pluck('map_id')->all()).')';
        }
        if ($request['hero']) {
            $where .= ' AND hero = '.(int) $request['hero'];
        }

        // An enemy's result is the opposite of the player's. Aliases replace columns in WHERE, so not `hero`
        $state = [];
        foreach (AnalyticalDb::rows("SELECT other.1 AS other_hero, other.2 AS side,
                countIf(winner = if(side = 'ally', 1, 0)) AS wins, countIf(winner = if(side = 'ally', 0, 1)) AS losses
            FROM hp.games ARRAY JOIN arrayConcat(arrayMap(h -> (h, 'ally'), allies), arrayMap(h -> (h, 'enemy'), enemies)) AS other
            WHERE {$where} GROUP BY other_hero, side") as $row) {
            $state[$row->other_hero][$row->side] = array_filter(['wins' => (int) $row->wins, 'losses' => (int) $row->losses]);
        }

        return $state;
    }

    public function executeMatchupData(Request $request)
    {
        $state = $this->buildState(
            $this->paramsHash($request),
            (int) $request['blizz_id'],
            (int) $request['region'],
            $this->fetchCounts($request),
            $this->mergeCounts(...)
        );

        return $this->matchupResponse($request, $state);
    }

    // Other players' results by hero and side, in the player's games added after $since up to $until
    private function fetchCounts(Request $request): callable
    {
        return function (?string $since, string $until) use ($request) {
            $rows = [];

            for ($i = 0; $i <= 1; $i++) {
                $subquery = DB::table('player')
                    ->join('replay', 'replay.replayID', '=', 'player.replayID')
                    ->where('blizz_id', $request['blizz_id'])
                    ->where('region', $request['region'])
                    ->where('team', $i)
                    ->tap(fn ($query) => $this->applyFilters($query, $request))
                    ->when($since, fn ($query) => $query->where('replay.date_added', '>', $since))
                    ->where('replay.date_added', '<=', $until)
                    ->select('player.replayID');

                // Duplicate check on the outer query; inside the IN subquery it ran for hours
                $result = DB::table('player')
                    ->whereIn('replayID', $subquery)
                    ->whereNotIn('replayID', DB::table('replay_duplicates')->select('replayID'))
                    ->where('blizz_id', '<>', $request['blizz_id'])
                    ->groupBy('hero', 'team', 'winner')
                    ->select('hero', 'team', 'winner', DB::raw('COUNT(*) AS total'))
                    ->get();

                foreach ($result as $value) {
                    $rows[] = [
                        'hero' => $value->hero,
                        'side' => $value->team == $i ? 'ally' : 'enemy',
                        'result' => $value->winner == 0 ? 'losses' : 'wins',
                        'total' => (int) $value->total,
                    ];
                }
            }

            return $rows;
        };
    }

    // [hero id => [ally|enemy => [wins|losses => games]]]
    private function mergeCounts(?array $state, array $rows): array
    {
        $state ??= [];

        foreach ($rows as $row) {
            $state[$row['hero']][$row['side']][$row['result']] = ($state[$row['hero']][$row['side']][$row['result']] ?? 0) + $row['total'];
        }

        return $state;
    }

    private function applyFilters($query, Request $request)
    {
        $gameType = $request['game_type'] ? GameType::whereIn('short_name', (array) $request['game_type'])->pluck('type_id')->toArray() : null;
        $gameMap = $request['game_map'] ? Map::whereIn('name', $request['game_map'])->pluck('map_id')->toArray() : null;
        $hero = $request['hero'];

        return $query
            ->where(function ($query) use ($gameType) {
                if (is_null($gameType)) {
                    $query->whereNot('replay.game_type', 0);
                } else {
                    $query->whereIn('replay.game_type', $gameType);
                }
            })
            ->when(! is_null($hero), fn ($query) => $query->where('player.hero', $hero))
            ->when(! is_null($gameMap), fn ($query) => $query->whereIn('replay.game_map', $gameMap))
            ->tap(function ($query) use ($request) {
                $this->globalDataService->applySeasonsOrDateRange($query, $request['season'], $request['start_date'], $request['end_date']);
            });
    }

    private function matchupResponse(Request $request, array $state): array
    {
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

        foreach ($state as $heroId => $sides) {
            if (! isset($heroData[$heroId])) {
                continue;
            }

            $returnData[$heroId]['battletag'] = $request['battletag'];
            $returnData[$heroId]['blizz_id'] = $request['blizz_id'];
            $returnData[$heroId]['region'] = $request['region'];

            // Ally then enemy win rate, only on a side with games
            foreach (['ally', 'enemy'] as $side) {
                if (! isset($sides[$side])) {
                    continue;
                }

                $wins = $sides[$side]['wins'] ?? 0;
                $losses = $sides[$side]['losses'] ?? 0;
                $gamesPlayed = $wins + $losses;

                $returnData[$heroId][$side.'_wins'] = $wins;
                $returnData[$heroId][$side.'_losses'] = $losses;
                $returnData[$heroId][$side.'_games_played'] = $gamesPlayed;

                // Against an enemy hero it's the player's win rate
                $returnData[$heroId][$side.'_win_rate'] = $gamesPlayed
                    ? round($side === 'ally' ? ($wins / $gamesPlayed) * 100 : 100 - ($wins / $gamesPlayed) * 100, 2)
                    : 0;
            }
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

        return ['tabledata' => $returnData, 'top_five_heroes' => $topFiveAllyHeroes, 'top_five_enemies' => $topFiveEnemyHeroes];
    }

    private function paramsHash(Request $request): string
    {
        return hash('sha256', json_encode(GlobalCacheKey::normalize([
            'page' => 'matchups',
            'version' => self::CACHE_VERSION,
            'season_dates' => $this->seasonFilterKey($request['season']),
            'blizz_id' => $request['blizz_id'],
            'region' => $request['region'],
            'game_type' => $request['game_type'],
            'season' => $request['season'],
            'start_date' => $request['start_date'],
            'end_date' => $request['end_date'],
            'hero' => $request['hero'],
            'game_map' => $request['game_map'],
        ])));
    }
}
