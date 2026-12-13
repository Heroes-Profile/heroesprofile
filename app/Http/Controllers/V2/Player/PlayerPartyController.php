<?php

namespace App\Http\Controllers\V2\Player;

use App\Http\Controllers\Controller;
use App\Models\GameType;
use App\Rules\DateInputValidation;
use App\Rules\GameMapInputValidation;
use App\Rules\GameTypeInputValidation;
use App\Rules\HeroInputByIDValidation;
use App\Rules\SeasonInputValidation;
use App\Support\AnalyticalDb;
use App\Support\AnalyticalDbPlayerFilters;
use App\Support\PartyCombinations;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class PlayerPartyController extends Controller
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

        return view('Player.party')->with([
            'bladeGlobals' => $this->globalDataService->getBladeGlobals(),
            'playerloadsetting' => $this->globalDataService->getPlayerLoadSettings(),
            'battletag' => $battletag,
            'blizz_id' => $blizz_id,
            'region' => $region,
            'gametypedefault' => $this->globalDataService->getPlayerGameTypeDefault(),
            'filters' => $this->globalDataService->getFilterData(),
            'patreon' => $this->globalDataService->checkIfSiteFlair($blizz_id, $region),
            'urlparameters' => $request->query(),
        ]);
    }

    public function getPartyData(Request $request)
    {
        $validationRules = [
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

        return response()->json($this->partyResponse($this->analyticalDbCombos($request)));
    }

    /**
     * mergeCombos' state from analyticaldb's hp.games, whose rows already carry both teams' stack makeup. A game with
     * a player missing party data (old replays) is left out, as mergeCombos leaves it out.
     */
    private function analyticalDbCombos(Request $request): array
    {
        $where = AnalyticalDbPlayerFilters::where((int) $request['blizz_id'], (int) $request['region'],
            GameType::whereIn('short_name', (array) $request['game_type'])->pluck('type_id')->all(),
            $request['season'], $request['start_date'], $request['end_date']);
        if ($request['game_map']) {
            $where .= ' AND game_map IN ('.AnalyticalDb::ints($this->globalDataService->getGameMapFilterValues((array) $request['game_map'])).')';
        }
        if ($request['hero']) {
            $where .= ' AND hero = '.(int) $request['hero'];
        }

        $state = [];
        foreach (AnalyticalDb::rows("SELECT team_stack_value AS ally, enemy_stack_value AS enemy,
                countIf(winner = 1) AS wins, countIf(winner = 0) AS losses
            FROM hp.games WHERE {$where} AND replay_id NOT IN (
                SELECT replay_id FROM hp.games WHERE stack_size IS NULL AND replay_id IN (SELECT replay_id FROM hp.games WHERE {$where}))
            GROUP BY ally, enemy") as $row) {
            $state[$row->ally.'|'.$row->enemy] = array_filter(['wins' => (int) $row->wins, 'losses' => (int) $row->losses]);
        }

        return $state;
    }

    private function partyResponse(array $state): array
    {
        $returnData = [];

        foreach ($state as $combo => $counts) {
            [$allyCombo, $enemyCombo] = explode('|', $combo);

            // Games whose party sizes don't add up to a known setup are left out.
            $comboType = PartyCombinations::SECTIONS[$allyCombo] ?? null;
            if (! $comboType || ! isset(PartyCombinations::NAMES[$enemyCombo])) {
                continue;
            }

            $returnData[$comboType][$combo] = [
                'ally_combo' => $allyCombo,
                'enemy_combo' => $enemyCombo,
                'wins' => $counts['wins'] ?? 0,
                'losses' => $counts['losses'] ?? 0,
                'win_rate' => 0,
                'stack_size_name' => PartyCombinations::name($enemyCombo),
            ];
        }

        // Same section order as the global endpoint, solo first.
        $returnData = array_filter(array_merge(array_fill_keys(PartyCombinations::SECTIONS, null), $returnData));

        foreach ($returnData as &$combos) {
            ksort($combos);
            foreach ($combos as &$combo) {
                $gamesPlayed = $combo['wins'] + $combo['losses'];
                $combo['win_rate'] = $gamesPlayed ? round(($combo['wins'] / $gamesPlayed) * 100, 2) : 0;
            }
            unset($combo);
        }
        unset($combos);

        return $returnData;
    }
}
