<?php

namespace App\Http\Controllers\V2\Global;

use App\Http\Controllers\Global\Concerns\HandlesAsyncGlobalQueries;
use App\Http\Controllers\Global\Concerns\ResolvesStatChange;
use App\Http\Controllers\Global\GlobalsInputValidationController;
use App\Models\SeasonGameVersion;
use App\Rules\HeroInputValidation;
use App\Rules\PartyCombinationRule;
use App\Support\AnalyticalDb;
use App\Support\AnalyticalDbGlobalFilters;
use App\Support\PartyCombinations;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

/**
 * /Global/Party for the redesign: games by each player's own party size, then the rest of their team's parties
 * against the enemy's. V1's controller keeps the team-makeup grouping for old.heroesprofile.com and the API.
 */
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

        $cacheKey = $this->globalCacheKey('GlobalPartyStatsV2', $gameVersionIDs, $request->all(), self::PARTY_STATS_CACHE_VERSION);

        return $this->asyncGlobalResponse($request, $cacheKey, $gameVersion, 'executePartyStats');
    }

    public function executePartyStats(Request $request)
    {
        $hero = $this->globalDataService->getHeroFilterValue($request['hero']);
        $gameVersion = $this->globalDataService->getTimeframeFilterValues($request['timeframe_type'], $request['timeframe']);
        $gameVersionIDs = SeasonGameVersion::whereIn('game_version', $gameVersion)->pluck('id')->toArray();
        $teamoneparty = $request['teamoneparty'];
        $teamtwoparty = $request['teamtwoparty'];

        $filters = $this->analyticalDbFilters($request, $gameVersionIDs);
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

        return $this->ownPartyStats($request, $filters, $whereFor, (bool) $hero);
    }

    /**
     * Each player's own party size (one ... five), then their team's makeup against the enemy's. Without a
     * hero, a team's players in groups of that size all count the same game, so their rows are divided back to games.
     */
    private function ownPartyStats(Request $request, AnalyticalDbGlobalFilters $filters, callable $whereFor, bool $hero): array
    {
        $own = 'if(stack_size = 0, 1, assumeNotNull(stack_size))';
        $query = fn (string $where, string $select) => AnalyticalDb::rows(
            "SELECT $own AS own, team_stack_value AS ally, enemy_stack_value AS enemy, $select
             FROM hp.games WHERE $where AND stack_size IS NOT NULL GROUP BY own, ally, enemy"
        );

        $changeData = null;
        $previousIds = $this->previousGameVersionIds($request['timeframe_type'], $request['timeframe']);
        if ($previousIds !== null) {
            $previous = clone $filters;
            $previous->gameVersionIDs = $previousIds;
            $changeData = $query($whereFor($previous), 'countIf(winner = 1) / count() * 100 AS win_rate')
                ->keyBy(fn ($row) => $row->own.'|'.$row->ally.'|'.$row->enemy);
        }

        $returnData = [];
        foreach ($query($whereFor($filters), 'countIf(winner = 1) AS wins, countIf(winner = 0) AS losses') as $row) {
            $size = PartyCombinations::OWN_SIZES[(int) $row->own] ?? null;
            $players = PartyCombinations::playersInGroupsOf($row->ally, (int) $row->own);
            if (! $size || ! $players || ! isset(PartyCombinations::SECTIONS[$row->ally], PartyCombinations::NAMES[$row->enemy])) {
                continue;
            }

            $divide = $hero ? 1 : $players;
            $wins = (int) round($row->wins / $divide);
            $losses = (int) round($row->losses / $divide);
            $winRate = $wins + $losses ? round(($wins / ($wins + $losses)) * 100, 2) : 0;
            $change = $changeData?->get($row->own.'|'.$row->ally.'|'.$row->enemy);

            $returnData[$size][$row->ally.'|'.$row->enemy] = [
                'ally_combo' => $row->ally,
                'enemy_combo' => $row->enemy,
                'wins' => $wins,
                'losses' => $losses,
                'win_rate' => $winRate,
                'win_rate_change' => $change ? round($winRate - $change->win_rate, 2) : null,
                'stack_size_name' => PartyCombinations::name($row->enemy),
            ];
        }

        foreach ($returnData as &$combos) {
            ksort($combos);
        }
        unset($combos);

        return $returnData;
    }
}
