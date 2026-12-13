<?php

namespace App\Http\Controllers\Global;

use App\Http\Controllers\Global\Concerns\HandlesAsyncGlobalQueries;
use App\Http\Controllers\Global\Concerns\ResolvesStatChange;
use App\Models\SeasonGameVersion;
use App\Rules\HeroInputValidation;
use App\Rules\PartyCombinationRule;
use App\Support\AnalyticalDb;
use App\Support\AnalyticalDbGlobalFilters;
use App\Support\PartyCombinations;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class GlobalPartyStatsController extends GlobalsInputValidationController
{
    use HandlesAsyncGlobalQueries;
    use ResolvesStatChange;

    // reads analyticaldb, uncached (HandlesAsyncGlobalQueries)
    public const ANALYTICALDB_PAGE = true;

    // Bump when the cached data changes shape or maths, so old entries are skipped.
    private const PARTY_STATS_CACHE_VERSION = 2;

    public function show(Request $request)
    {
        $validationRules = $this->globalValidationRulesURLParam($request['timeframe_type'], $request['timeframe']);

        $validator = Validator::make($request->all(), $validationRules);

        if ($validator->fails()) {
            if (config('app.env') === 'production') {
                return \Redirect::to('/');
            } else {
                return [
                    'data' => $request->all(),
                    'errors' => $validator->errors()->all(),
                    'status' => 'failure to validate inputs',
                ];
            }
        }

        return view('Global.Party.globalPartyStats')
            ->with([
                'bladeGlobals' => $this->globalDataService->getBladeGlobals(),
                'filters' => $this->globalDataService->getFilterData(),
                'gametypedefault' => $this->globalDataService->getGameTypeDefault('multi'),
                'defaulttimeframetype' => $this->globalDataService->getDefaultTimeframeType(),
                'advancedfiltering' => $this->globalDataService->getAdvancedFilterShowDefault(),
                'defaulttimeframe' => [$this->globalDataService->getDefaultTimeframe()],
                'defaultbuildtype' => $this->globalDataService->getDefaultBuildType(),
                'heroes' => $this->globalDataService->getHeroes(),
                'urlparameters' => $request->all(),
            ]);
    }

    public function getPartyStats(Request $request)
    {
        ini_set('max_execution_time', 300); // 300 seconds = 5 minutes

        // return response()->json($request->all());

        $validationRules = array_merge($this->globalsValidationRules($request['timeframe_type'], $request['timeframe']), [
            'hero' => ['sometimes', 'nullable', new HeroInputValidation],
            'teamoneparty' => ['sometimes', 'nullable', new PartyCombinationRule],
            'teamtwoparty' => ['sometimes', 'nullable', new PartyCombinationRule],
        ]);

        $validator = Validator::make($request->all(), $validationRules);

        if ($validator->fails()) {
            return [
                'data' => $request->all(),
                'errors' => $validator->errors()->all(),
                'status' => 'failure to validate inputs',
            ];
        }

        $gameVersion = $this->globalDataService->getTimeframeFilterValues($request['timeframe_type'], $request['timeframe']);
        $gameVersionIDs = SeasonGameVersion::whereIn('game_version', $gameVersion)->pluck('id')->toArray();

        $cacheKey = $this->globalCacheKey('GlobalPartyStats', $gameVersionIDs, $request->all(), self::PARTY_STATS_CACHE_VERSION);

        return $this->asyncGlobalResponse($request, $cacheKey, $gameVersion, 'executePartyStats');
    }

    public function executePartyStats(Request $request)
    {
        $hero = $this->globalDataService->getHeroFilterValue($request['hero']);
        $gameVersion = $this->globalDataService->getTimeframeFilterValues($request['timeframe_type'], $request['timeframe']);
        $gameVersionIDs = SeasonGameVersion::whereIn('game_version', $gameVersion)->pluck('id')->toArray();
        $gameType = $this->globalDataService->getGameTypeFilterValues($request['game_type']);
        $leagueTier = $request['league_tier'];
        $heroLeagueTier = $request['hero_league_tier'];
        $roleLeagueTier = $request['role_league_tier'];
        $gameMap = $this->globalDataService->getGameMapFilterValues($request['game_map']);
        $heroLevel = $request['hero_level'];
        $region = $this->globalDataService->getRegionFilterValues($request['region']);
        $mirror = $request['mirror'];
        $teamoneparty = $request['teamoneparty'];
        $teamtwoparty = $request['teamtwoparty'];

        $filters = new AnalyticalDbGlobalFilters($gameVersionIDs, $gameType, $leagueTier, $heroLeagueTier, $roleLeagueTier, $gameMap, $heroLevel, $mirror, $region);
        $whereFor = function (AnalyticalDbGlobalFilters $filters) use ($hero, $teamoneparty, $teamtwoparty) {
            $where = $filters->where();
            if ($hero) {
                $where .= ' AND hero = '.(int) $hero;
            }
            foreach (['team_stack_value' => $teamoneparty, 'enemy_stack_value' => $teamtwoparty] as $column => $value) {
                if ($value) {
                    $where .= " AND $column = '".preg_replace('/\D/', '', $value)."'";
                }
            }

            return $where;
        };
        $where = $whereFor($filters);

        // one row per player, as global_hero_stack_size counted them
        $data = AnalyticalDb::rows(
            "SELECT team_stack_value AS team_ally_stack_value, enemy_stack_value AS team_enemy_stack_value, count() AS games_played,
             countIf(winner = 1) AS wins, countIf(winner = 0) AS losses
             FROM hp.games WHERE $where GROUP BY team_stack_value, enemy_stack_value ORDER BY team_stack_value, enemy_stack_value"
        );

        // Each party setup's win rate over the previous period, with the same filters
        $changeData = null;
        $previousIds = $this->previousGameVersionIds($request['timeframe_type'], $request['timeframe']);
        if ($previousIds !== null) {
            $previous = clone $filters;
            $previous->gameVersionIDs = $previousIds;
            $changeData = AnalyticalDb::rows(
                'SELECT team_stack_value, enemy_stack_value, countIf(winner = 1) / count() * 100 AS win_rate
                 FROM hp.games WHERE '.$whereFor($previous).' GROUP BY team_stack_value, enemy_stack_value'
            )->keyBy(fn ($row) => $row->team_stack_value.'|'.$row->enemy_stack_value);
        }

        $returnData = [];
        $total = 0;

        $divideValue = 1;

        if (! $hero) {
            $divideValue = 10;
        }

        // Defined in App\Support\PartyCombinations, which also documents how the
        // codes are read. Same values as before — the list lived here and the API
        // had no way to tell a caller what `00302` meant.
        $party_combinations = PartyCombinations::NAMES;

        foreach ($data as $row) {
            $total += $row->wins + $row->losses;

            $comboType = PartyCombinations::SECTIONS[$row->team_ally_stack_value] ?? '';

            if ($comboType) {
                $combo = $row->team_ally_stack_value.'|'.$row->team_enemy_stack_value;

                $returnData[$comboType][$combo]['ally_combo'] = $row->team_ally_stack_value;
                $returnData[$comboType][$combo]['enemy_combo'] = $row->team_enemy_stack_value;
                $returnData[$comboType][$combo]['wins'] = round($row->wins / $divideValue);
                $returnData[$comboType][$combo]['losses'] = round($row->losses / $divideValue);

                $gamesPlayed = $returnData[$comboType][$combo]['wins'] + $returnData[$comboType][$combo]['losses'];

                $returnData[$comboType][$combo]['win_rate'] = $gamesPlayed ? round(($returnData[$comboType][$combo]['wins'] / $gamesPlayed) * 100, 2) : 0;

                $change = $changeData ? $changeData->get($combo) : null;
                $returnData[$comboType][$combo]['win_rate_change'] = $change ? round($returnData[$comboType][$combo]['win_rate'] - $change->win_rate, 2) : null;

                $returnData[$comboType][$combo]['stack_size_name'] = $party_combinations[$row->team_enemy_stack_value] ?? '5 Solo';
            }
        }

        return $returnData;
    }
}
