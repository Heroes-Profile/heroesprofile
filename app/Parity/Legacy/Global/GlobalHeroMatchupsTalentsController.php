<?php

/*
 * Frozen copy of app/Http/Controllers/Global/GlobalHeroMatchupsTalentsController.php before the analyticaldb port (MySQL global_* tables), for
 * php artisan analyticaldb:parity. Delete with the parity command.
 */

namespace App\Parity\Legacy\Global;

use App\Http\Controllers\Global\Concerns\HandlesAsyncGlobalQueries;
use App\Http\Controllers\Global\GlobalsInputValidationController;
use App\Models\GlobalHeromatchupsAlly;
use App\Models\GlobalHeromatchupsEnemy;
use App\Models\GlobalHeroTalentsVersusHeroes;
use App\Models\GlobalHeroTalentsWithHeroes;
use App\Models\Hero;
use App\Models\SeasonGameVersion;
use App\Rules\HeroInputValidation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class GlobalHeroMatchupsTalentsController extends GlobalsInputValidationController
{
    use HandlesAsyncGlobalQueries;

    public const MINIMUM_PATCH = '2.55.12.94786';

    // Bump when the cached data changes shape or maths, so old entries are skipped.
    private const MATCHUP_TALENTS_CACHE_VERSION = 2;

    public function show(Request $request, $hero = null, $allyenemy = null)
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
        $gameType = $this->globalDataService->getGameTypeFilterValues($request['game_type']);
        $leagueTier = $request['league_tier'];
        $gameMap = $this->globalDataService->getGameMapFilterValues($request['game_map']);
        $type = $request['type'];
        $talentView = $request['talent_view'];
        $gameVersion = $this->globalDataService->getTimeframeFilterValues($request['timeframe_type'], $request['timeframe']);
        $gameVersionIDs = SeasonGameVersion::whereIn('game_version', $gameVersion)->pluck('id')->toArray();

        if ($talentView == 'ally_enemy') {
            $temp = $hero;
            $hero = $allyEnemy;
            $allyEnemy = $temp;
        }

        [$firstHeroWinRateData, $matchupGames] = $this->calculateWinRateData($hero, $allyEnemy, $type, $gameVersionIDs, $gameType, $leagueTier, $gameMap);
        $secondHeroWinRate = $type == 'Ally' ? round($firstHeroWinRateData, 2) : round(100 - $firstHeroWinRateData, 2);
        $firstHeroWinRateData = round($firstHeroWinRateData, 2);

        $model = $type === 'Ally' ? GlobalHeroTalentsWithHeroes::class : GlobalHeroTalentsVersusHeroes::class;

        $allData = $model::query()
            ->select('win_loss', 'level', 'talent')
            ->selectRaw('SUM(games_played) as games_played')
            ->filterByGameVersion($gameVersionIDs)
            ->filterByGameType($gameType)
            ->filterByHero($hero)
            ->filterByAllyEnemy($allyEnemy)
            ->filterByLeagueTier($leagueTier)
            ->filterByGameMap($gameMap)
            ->groupBy('win_loss', 'level', 'talent')
            ->with(['talentInfo' => function ($query) {
                $query->withAllStatuses();
            }])
            ->get()
            ->map(function ($item) {
                $array = $item->toArray();
                // Normalize talentInfo to camelCase (toArray() converts relations to snake_case)
                if (isset($array['talent_info']) && ! isset($array['talentInfo'])) {
                    $array['talentInfo'] = $array['talent_info'];
                    unset($array['talent_info']);
                }

                return $array;
            });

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

    // [win rate, games] for the hero in this matchup
    private function calculateWinRateData($hero, $allyEnemy, $type, $gameVersionIDs, $gameType, $leagueTier, $gameMap)
    {
        $model = $type === 'Ally' ? GlobalHeromatchupsAlly::class : GlobalHeromatchupsEnemy::class;

        $data = $model::query()
            ->select('win_loss')
            ->selectRaw('SUM(games_played) as games_played')
            ->filterByGameVersion($gameVersionIDs)
            ->filterByGameType($gameType)
            ->filterByHero($hero)
            ->filterByAllyEnemy($allyEnemy)
            ->filterByLeagueTier($leagueTier)
            // The talent rows below are map-filtered; the headline has to match them.
            ->filterByGameMap($gameMap)
            ->excludeMirror(0)
            ->groupBy('win_loss')
            ->get();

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
