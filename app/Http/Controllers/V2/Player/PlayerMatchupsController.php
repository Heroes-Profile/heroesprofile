<?php

namespace App\Http\Controllers\V2\Player;

use App\Http\Controllers\Controller;
use App\Models\GameType;
use App\Models\Map;
use App\Rules\DateInputValidation;
use App\Rules\GameMapInputValidation;
use App\Rules\GameTypeInputValidation;
use App\Rules\HeroInputByIDValidation;
use App\Rules\SeasonInputValidation;
use App\Support\AnalyticalDb;
use App\Support\AnalyticalDbPlayerFilters;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class PlayerMatchupsController extends Controller
{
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
}
