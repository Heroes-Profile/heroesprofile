<?php

namespace App\Http\Controllers\Global;

use App\Http\Controllers\Global\Concerns\HandlesAsyncGlobalQueries;
use App\Models\Hero;
use App\Models\HeroesDataTalent;
use App\Models\SeasonGameVersion;
use App\Rules\HeroInputValidation;
use App\Support\AnalyticalDb;
use App\Support\AnalyticalDbGlobalFilters;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class GlobalHeroMatchupsTalentsController extends GlobalsInputValidationController
{
    use HandlesAsyncGlobalQueries;

    // reads analyticaldb, uncached (HandlesAsyncGlobalQueries)
    public const ANALYTICALDB_PAGE = true;

    // Talent tiers as the calculator stored them in global_hero_talents_with/versus_heroes.level
    private const TALENT_LEVELS = [
        1 => 'level_one',
        4 => 'level_four',
        7 => 'level_seven',
        10 => 'level_ten',
        13 => 'level_thirteen',
        16 => 'level_sixteen',
        20 => 'level_twenty',
    ];

    // Bump when the cached data changes shape or maths, so old entries are skipped.
    private const MATCHUP_TALENTS_CACHE_VERSION = 2;

    public function show(Request $request, $hero = null, $allyenemy = null)
    {
        $validationRules = $this->globalValidationRulesURLParam($request['timeframe_type'], $request['timeframe']);

        // The URL carries group sizes comma-joined.
        $input = $request->all();
        if (isset($input['group_size']) && is_string($input['group_size'])) {
            $input['group_size'] = explode(',', $input['group_size']);
        }

        $validator = Validator::make($input, $validationRules);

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

        if (! is_null($hero) && $hero !== 'Auto Select') {
            $validationRules = [
                'hero' => ['required', new HeroInputValidation],
            ];

            $validator = Validator::make(['hero' => $hero], $validationRules);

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
        }

        if (! is_null($allyenemy) && $allyenemy !== 'Auto Select') {
            $validationRules = [
                'allyenemy' => ['required', new HeroInputValidation],
            ];

            $validator = Validator::make(['allyenemy' => $allyenemy], $validationRules);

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
        }

        $inputhero = Hero::where('name', $request['hero'])->first();
        $inputenemyally = Hero::where('name', $request['allyenemy'])->first();

        if (! $inputhero) {
            $inputhero = new Hero;
            $inputhero->name = 'Auto Select';
            $inputhero->short_name = 'autoselect3';
            $inputhero->icon = 'autoselect3.jpg';
        }

        if (! $inputenemyally) {
            $inputenemyally = new Hero;
            $inputenemyally->name = 'Auto Select';
            $inputenemyally->short_name = 'autoselect3';
            $inputenemyally->icon = 'autoselect3.jpg';
        }

        return view('Global.Matchups.Talents.globalMatchupsTalentsStats')->with([
            'bladeGlobals' => $this->globalDataService->getBladeGlobals(),
            'heroes' => $this->globalDataService->getHeroes(),
            'filters' => $this->globalDataService->getFilterData(true, self::MINIMUM_PATCH),
            'gametypedefault' => $this->globalDataService->getGameTypeDefault('multi'),
            'defaulttimeframetype' => $this->globalDataService->getDefaultTimeframeType(),
            'advancedfiltering' => $this->globalDataService->getAdvancedFilterShowDefault(),
            'defaulttimeframe' => [$this->globalDataService->getDefaultTimeframe()],
            'inputhero' => $inputhero,
            'inputenemyally' => $inputenemyally,
            'urlparameters' => $request->all(),
        ]);
    }

    public function getHeroMatchupsTalentsData(Request $request)
    {

        // return response()->json($request->all());

        $validationRules = array_merge($this->globalsValidationRules($request['timeframe_type'], $request['timeframe']), [
            'hero' => ['required', new HeroInputValidation],
            'ally_enemy' => ['required', new HeroInputValidation],
            'type' => 'required|in:Enemy,Ally',
            'talent_view' => 'required|in:hero,ally_enemy',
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

        $cacheKey = $this->globalCacheKey('GlobalHeroMatchupsTalents', $gameVersionIDs, $request->all(), self::MATCHUP_TALENTS_CACHE_VERSION);

        return $this->asyncGlobalResponse($request, $cacheKey, $gameVersion, 'executeHeroMatchupsTalentsData');
    }

    public function executeHeroMatchupsTalentsData(Request $request)
    {
        $hero = $this->globalDataService->getHeroFilterValue($request['hero']);
        $allyEnemy = $this->globalDataService->getHeroes()->keyBy('name')[$request['ally_enemy']]->id;
        $type = $request['type'];
        $talentView = $request['talent_view'];
        $gameVersion = $this->globalDataService->getTimeframeFilterValues($request['timeframe_type'], $request['timeframe']);
        $gameVersionIDs = SeasonGameVersion::whereIn('game_version', $gameVersion)->pluck('id')->toArray();

        if ($talentView == 'ally_enemy') {
            $temp = $hero;
            $hero = $allyEnemy;
            $allyEnemy = $temp;
        }

        // No mirror picked means non-mirror only, as the calculator kept
        $filters = $this->analyticalDbFilters($request, $gameVersionIDs);
        // The listed hero's player rows
        $groupSize = $this->groupSizeWhere($request['groupsize']);
        $column = $type === 'Ally' ? 'allies' : 'enemies';

        [$firstHeroWinRateData, $matchupGames] = $this->calculateWinRateData($filters, $groupSize, $hero, $allyEnemy, $column);
        $secondHeroWinRate = $type == 'Ally' ? round($firstHeroWinRateData, 2) : round(100 - $firstHeroWinRateData, 2);
        $firstHeroWinRateData = round($firstHeroWinRateData, 2);

        $allData = $this->analyticalDbTalents($filters, $groupSize, $hero, $allyEnemy, $column);

        $data = $allData->filter(function ($item) {
            return is_array($item) && isset($item['win_loss']) && isset($item['level']) && isset($item['talent']);
        });

        $data = collect($data)->groupBy('level')->map(function ($levelGroup) {

            $totalGamesPlayed = collect($levelGroup)->sum('games_played');

            return $levelGroup->groupBy('talent')->map(function ($talentGroup) use ($totalGamesPlayed) {
                $firstItem = $talentGroup->first();

                $wins = $talentGroup->where('win_loss', 1)->sum('games_played');
                $losses = $talentGroup->where('win_loss', 0)->sum('games_played');
                $gamesPlayed = $wins + $losses;
                // Handle both camelCase and snake_case for talentInfo
                $talentInfo = $firstItem['talentInfo'] ?? $firstItem['talent_info'] ?? null;

                $winRate = $gamesPlayed > 0 ? round(($wins / $gamesPlayed) * 100, 2) : 0;
                $popularity = $totalGamesPlayed > 0 ? round(($gamesPlayed / $totalGamesPlayed) * 100, 2) : 0;

                return [
                    'wins' => $wins,
                    'losses' => $losses,
                    'games_played' => $gamesPlayed,
                    'popularity' => $popularity,
                    'win_rate' => $winRate,
                    'level' => $firstItem['level'],
                    'talent' => $firstItem['talent'],
                    'sort' => isset($talentInfo['sort']) ? $talentInfo['sort'] : null,
                    'talentInfo' => $talentInfo,
                ];
            })->sortBy('sort')->values()->toArray();
        });

        return ['first_win_rate' => $firstHeroWinRateData, 'second_win_rate' => $secondHeroWinRate, 'games_played' => $matchupGames, 'data' => $data];
    }

    /**
     * The hero's picks per talent tier with the other hero on its team (allies) or the other team (enemies),
     * counted once per pair like the calculator's rows; tiers with no talent were skipped.
     */
    private function analyticalDbTalents(AnalyticalDbGlobalFilters $filters, string $groupSize, $hero, $allyEnemy, string $column)
    {
        $tiers = implode(', ', array_map(fn ($level, $col) => "($level, ifNull($col, 0))", array_keys(self::TALENT_LEVELS), self::TALENT_LEVELS));
        $other = AnalyticalDb::ints($allyEnemy);

        // talent_level, not level: level is a scores column
        $rows = AnalyticalDb::rows(
            "SELECT winner AS win_loss, t.1 AS talent_level, t.2 AS talent, sum(countEqual($column, $other)) AS games_played
             FROM hp.games ARRAY JOIN [$tiers] AS t
             WHERE ".$filters->where().' AND hero = '.AnalyticalDb::ints($hero).$groupSize." AND has($column, $other) AND t.2 != 0
             GROUP BY win_loss, talent_level, talent ORDER BY talent_level, talent, win_loss"
        );

        $talents = HeroesDataTalent::withAllStatuses()->whereIn('talent_id', $rows->pluck('talent')->unique()->values())->get()->keyBy('talent_id');

        return $rows->map(fn ($row) => [
            'win_loss' => $row->win_loss,
            'level' => $row->talent_level,
            'talent' => $row->talent,
            'games_played' => $row->games_played,
            'talentInfo' => $talents->get($row->talent)?->toArray(),
        ]);
    }

    // [win rate, games] for the hero in this matchup
    private function calculateWinRateData(AnalyticalDbGlobalFilters $filters, string $groupSize, $hero, $allyEnemy, string $column)
    {
        $other = AnalyticalDb::ints($allyEnemy);

        $data = AnalyticalDb::rows(
            "SELECT winner AS win_loss, sum(countEqual($column, $other)) AS games_played FROM hp.games
             WHERE ".$filters->where().' AND hero = '.AnalyticalDb::ints($hero).$groupSize." AND has($column, $other) GROUP BY win_loss"
        );

        $wins = 0;
        $losses = 0;

        foreach ($data as $record) {
            if ($record->win_loss == 1) {
                $wins = $record->games_played;
            } elseif ($record->win_loss == 0) {
                $losses = $record->games_played;
            }
        }

        if ($wins + $losses > 0) {
            $winRate = ($wins / ($wins + $losses)) * 100;
        } else {
            $winRate = 0;
        }

        return [$winRate, (int) ($wins + $losses)];
    }
}
