<?php

/*
 * Frozen copy of app/Http/Controllers/Global/GlobalTalentBuilderController.php before the analyticaldb port (MySQL global_* tables), for
 * php artisan analyticaldb:parity. Delete with the parity command.
 */

namespace App\Parity\Legacy\Global;

use App\Http\Controllers\Global\Concerns\HandlesAsyncGlobalQueries;
use App\Http\Controllers\Global\GlobalsInputValidationController;
use App\Models\GlobalHeroTalents;
use App\Models\HeroesDataTalent;
use App\Models\Replay;
use App\Models\SeasonGameVersion;
use App\Models\Talent;
use App\Rules\HeroInputValidation;
use App\Rules\SelectedTalentInputValidation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class GlobalTalentBuilderController extends GlobalsInputValidationController
{
    use HandlesAsyncGlobalQueries;

    public const MINIMUM_PATCH = '2.47.0.75589';

    // Bump when the cached data changes shape or maths, so old entries are skipped.
    private const BUILDER_CACHE_VERSION = 2;

    private const BUILDER_REPLAYS_CACHE_VERSION = 2;

    private const PATH_COLUMNS = ['level_one', 'level_four', 'level_seven', 'level_ten', 'level_thirteen', 'level_sixteen', 'level_twenty'];

    public function show(Request $request, $hero = null)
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

        $validationRules = [
            'hero' => ['sometimes', 'nullable', new HeroInputValidation],
        ];

        $validator = Validator::make(['hero' => $hero], $validationRules);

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

        $userinput = $this->globalDataService->getHeroModel($request['hero']);

        return view('Global.Talents.globalTalentBuilder')
            ->with([
                'heroes' => $this->globalDataService->getHeroes(),
                'bladeGlobals' => $this->globalDataService->getBladeGlobals(),
                'userinput' => $userinput,
                'filters' => $this->globalDataService->getFilterData(true, self::MINIMUM_PATCH),
                'gametypedefault' => $this->globalDataService->getGameTypeDefault('multi'),
                'defaulttimeframetype' => $this->globalDataService->getDefaultTimeframeType(),
                'advancedfiltering' => $this->globalDataService->getAdvancedFilterShowDefault(),
                'defaulttimeframe' => [$this->globalDataService->getDefaultTimeframe()],
                'defaultbuildtype' => $this->globalDataService->getDefaultBuildType(),
                'talentimages' => $this->globalDataService->getPreloadTalentImageUrls(),
                'urlparameters' => $request->all(),
                'talentbuilderstyle' => $this->globalDataService->getTalentBuilderStyle(),
                'talentbuilderload' => $this->globalDataService->getTalentBuilderLoad(),
                'talentbuilderwinrates' => $this->globalDataService->getTalentBuilderWinRates(),
            ]);
    }

    public function getData(Request $request)
    {
        // return response()->json($request->all());

        $validationRules = [
            'hero' => ['required', new HeroInputValidation],
        ];

        $validationRules = array_merge($this->globalsValidationRules($request['timeframe_type'], $request['timeframe']), [
            'hero' => ['required', new HeroInputValidation],
            'selectedtalents' => ['sometimes', 'nullable', new SelectedTalentInputValidation],
            'win_rates' => 'sometimes|boolean',
        ]);

        $validator = Validator::make($request->all(), $validationRules);

        if ($validator->fails()) {
            return [
                'data' => $request->all(),
                'errors' => $validator->errors()->all(),
                'status' => 'failure to validate inputs',
            ];
        }

        $hero_name = $request['hero'];
        $selectedtalents = $request->input('selectedtalents');
        if (! is_array($selectedtalents)) {
            $selectedtalents = [];
        }

        // The site's build paths chart wants every build, so it runs with nothing picked too
        if (! array_filter($selectedtalents) && ! $request->boolean('build_paths')) {
            $talents = HeroesDataTalent::where('hero_name', $hero_name)->orderBy('level', 'ASC')->orderBy('sort', 'ASC')->get();

            return ['talentData' => $this->formatTalentData($talents, [])];
        }

        $gameVersion = $this->globalDataService->getTimeframeFilterValues($request['timeframe_type'], $request['timeframe']);
        $cacheKey = $this->globalCacheKey('GlobalTalentsBuilder', SeasonGameVersion::select('id')->whereIn('game_version', $gameVersion)->pluck('id')->toArray(), $request->all(), self::BUILDER_CACHE_VERSION);

        return $this->asyncGlobalResponse($request, $cacheKey, $gameVersion, 'executeTalentBuilderData');
    }

    public function executeTalentBuilderData(Request $request)
    {
        $hero_name = $request['hero'];
        $selectedtalents = $request->input('selectedtalents');
        if (! is_array($selectedtalents)) {
            $selectedtalents = [];
        }

        $level_one = $selectedtalents[1] ?? null;
        $level_four = $selectedtalents[4] ?? null;
        $level_seven = $selectedtalents[7] ?? null;
        $level_ten = $selectedtalents[10] ?? null;
        $level_thirteen = $selectedtalents[13] ?? null;
        $level_sixteen = $selectedtalents[16] ?? null;
        $level_twenty = $selectedtalents[20] ?? null;

        $hero = $this->globalDataService->getHeroFilterValue($request['hero']);
        $gameVersion = $this->globalDataService->getTimeframeFilterValues($request['timeframe_type'], $request['timeframe']);
        $gameType = $this->globalDataService->getGameTypeFilterValues($request['game_type']);
        $leagueTier = $request['league_tier'];
        $heroLeagueTier = $request['hero_league_tier'];
        $roleLeagueTier = $request['role_league_tier'];
        $gameMap = $this->globalDataService->getGameMapFilterValues($request['game_map']);
        $heroLevel = $request['hero_level'];
        $mirror = $request['mirror'];
        $region = $this->globalDataService->getRegionFilterValues($request['region']);
        // Every status: older patches' builds still use talents that were since reworked or removed.
        $talentData = HeroesDataTalent::withAllStatuses()
            ->where('hero_name', $hero_name)
            ->get()
            ->keyBy('talent_id');

        $gameVersionIds = SeasonGameVersion::whereIn('game_version', $gameVersion)
            ->pluck('id')
            ->toArray();

        if (empty($gameVersionIds)) {
            return [
                'talentData' => $this->formatTalentData(HeroesDataTalent::where('hero_name', $hero_name)->orderBy('level', 'ASC')->orderBy('sort', 'ASC')->limit(100)->get(), []),
                'buildData' => [
                    'level_one' => $level_one ? ($talentData[$level_one] ?? null) : null,
                    'level_four' => $level_four ? ($talentData[$level_four] ?? null) : null,
                    'level_seven' => $level_seven ? ($talentData[$level_seven] ?? null) : null,
                    'level_ten' => $level_ten ? ($talentData[$level_ten] ?? null) : null,
                    'level_thirteen' => $level_thirteen ? ($talentData[$level_thirteen] ?? null) : null,
                    'level_sixteen' => $level_sixteen ? ($talentData[$level_sixteen] ?? null) : null,
                    'level_twenty' => $level_twenty ? ($talentData[$level_twenty] ?? null) : null,
                    'wins' => 0,
                    'losses' => 0,
                    'games_played' => 0,
                    'win_rate' => 0,
                ],
            ] + ($request->boolean('build_paths') ? ['paths' => []] : []);
        }

        $data = GlobalHeroTalents::query()
            ->join('heroesprofile_globals.talent_combinations as talent_combinations', 'talent_combinations.talent_combination_id', '=', 'global_hero_talents.talent_combination_id')
            ->select('global_hero_talents.win_loss', 'level_one', 'level_four', 'level_seven', 'level_ten', 'level_thirteen', 'level_sixteen', 'level_twenty')
            ->selectRaw('SUM(global_hero_talents.games_played) AS games_played')
            ->filterByGameVersion($gameVersionIds)
            ->filterByGameType($gameType)
            ->filterByHero($hero)
            ->filterByLeagueTier($leagueTier)
            ->filterByHeroLeagueTier($heroLeagueTier)
            ->filterByRoleLeagueTier($roleLeagueTier)
            ->filterByGameMap($gameMap)
            ->filterByHeroLevel($heroLevel)
            ->excludeMirror($mirror)
            ->filterByRegion($region)
            ->when(! is_null($level_one), function ($query) use ($level_one) {
                return $query->where('level_one', $level_one);
            })
            ->when(! is_null($level_four), function ($query) use ($level_four) {
                return $query->where('level_four', $level_four);
            })
            ->when(! is_null($level_seven), function ($query) use ($level_seven) {
                return $query->where('level_seven', $level_seven);
            })
            ->when(! is_null($level_ten), function ($query) use ($level_ten) {
                return $query->where('level_ten', $level_ten);
            })
            ->when(! is_null($level_thirteen), function ($query) use ($level_thirteen) {
                return $query->where('level_thirteen', $level_thirteen);
            })
            ->when(! is_null($level_sixteen), function ($query) use ($level_sixteen) {
                return $query->where('level_sixteen', $level_sixteen);
            })
            ->when(! is_null($level_twenty), function ($query) use ($level_twenty) {
                return $query->where('level_twenty', $level_twenty);
            })
            ->groupBy('global_hero_talents.win_loss', 'level_one', 'level_four', 'level_seven', 'level_ten', 'level_thirteen', 'level_sixteen', 'level_twenty')
            ->get()
            ->map(function ($item) {
                return [
                    'win_loss' => $item->win_loss,
                    'level_one' => $item->level_one,
                    'level_four' => $item->level_four,
                    'level_seven' => $item->level_seven,
                    'level_ten' => $item->level_ten,
                    'level_thirteen' => $item->level_thirteen,
                    'level_sixteen' => $item->level_sixteen,
                    'level_twenty' => $item->level_twenty,
                    'games_played' => $item->games_played,
                ];
            });

        $transformedData = [
            'level_one' => [],
            'level_four' => [],
            'level_seven' => [],
            'level_ten' => [],
            'level_thirteen' => [],
            'level_sixteen' => [],
            'level_twenty' => [],
        ];

        foreach ($data as $key => $value) {
            if (! array_key_exists($value['level_one'], $transformedData['level_one'])) {
                $transformedData['level_one'][$value['level_one']]['wins'] = 0;
                $transformedData['level_one'][$value['level_one']]['losses'] = 0;
            }

            if (! array_key_exists($value['level_four'], $transformedData['level_four'])) {
                $transformedData['level_four'][$value['level_four']]['wins'] = 0;
                $transformedData['level_four'][$value['level_four']]['losses'] = 0;
            }

            if (! array_key_exists($value['level_seven'], $transformedData['level_seven'])) {
                $transformedData['level_seven'][$value['level_seven']]['wins'] = 0;
                $transformedData['level_seven'][$value['level_seven']]['losses'] = 0;
            }

            if (! array_key_exists($value['level_ten'], $transformedData['level_ten'])) {
                $transformedData['level_ten'][$value['level_ten']]['wins'] = 0;
                $transformedData['level_ten'][$value['level_ten']]['losses'] = 0;
            }

            if (! array_key_exists($value['level_thirteen'], $transformedData['level_thirteen'])) {
                $transformedData['level_thirteen'][$value['level_thirteen']]['wins'] = 0;
                $transformedData['level_thirteen'][$value['level_thirteen']]['losses'] = 0;
            }

            if (! array_key_exists($value['level_sixteen'], $transformedData['level_sixteen'])) {
                $transformedData['level_sixteen'][$value['level_sixteen']]['wins'] = 0;
                $transformedData['level_sixteen'][$value['level_sixteen']]['losses'] = 0;
            }

            if (! array_key_exists($value['level_twenty'], $transformedData['level_twenty'])) {
                $transformedData['level_twenty'][$value['level_twenty']]['wins'] = 0;
                $transformedData['level_twenty'][$value['level_twenty']]['losses'] = 0;
            }

            if ($value['win_loss'] == 1) {
                $transformedData['level_one'][$value['level_one']]['wins'] += $value['games_played'];
                $transformedData['level_four'][$value['level_four']]['wins'] += $value['games_played'];
                $transformedData['level_seven'][$value['level_seven']]['wins'] += $value['games_played'];
                $transformedData['level_ten'][$value['level_ten']]['wins'] += $value['games_played'];
                $transformedData['level_thirteen'][$value['level_thirteen']]['wins'] += $value['games_played'];
                $transformedData['level_sixteen'][$value['level_sixteen']]['wins'] += $value['games_played'];
                $transformedData['level_twenty'][$value['level_twenty']]['wins'] += $value['games_played'];
            } elseif ($value['win_loss'] == 0) {
                $transformedData['level_one'][$value['level_one']]['losses'] += $value['games_played'];
                $transformedData['level_four'][$value['level_four']]['losses'] += $value['games_played'];
                $transformedData['level_seven'][$value['level_seven']]['losses'] += $value['games_played'];
                $transformedData['level_ten'][$value['level_ten']]['losses'] += $value['games_played'];
                $transformedData['level_thirteen'][$value['level_thirteen']]['losses'] += $value['games_played'];
                $transformedData['level_sixteen'][$value['level_sixteen']]['losses'] += $value['games_played'];
                $transformedData['level_twenty'][$value['level_twenty']]['losses'] += $value['games_played'];
            }
        }

        // Nothing picked: only the paths are filled, plus each talent's win rate when the page asks for it
        if (! $level_one && ! $level_four && ! $level_seven && ! $level_ten && ! $level_thirteen && ! $level_sixteen && ! $level_twenty) {
            return [
                'talentData' => $this->formatTalentData(HeroesDataTalent::where('hero_name', $hero_name)->orderBy('level', 'ASC')->orderBy('sort', 'ASC')->limit(100)->get(), $request->boolean('win_rates') ? $transformedData : []),
                'paths' => $this->buildPaths($data),
            ];
        }

        $buildsData = GlobalHeroTalents::query()
            ->join('heroesprofile_globals.talent_combinations as talent_combinations', 'talent_combinations.talent_combination_id', '=', 'global_hero_talents.talent_combination_id')
            ->select('global_hero_talents.win_loss')
            ->selectRaw('SUM(global_hero_talents.games_played) AS games_played')
            ->filterByGameVersion($gameVersionIds)
            ->filterByGameType($gameType)
            ->filterByHero($hero)
            ->filterByLeagueTier($leagueTier)
            ->filterByHeroLeagueTier($heroLeagueTier)
            ->filterByRoleLeagueTier($roleLeagueTier)
            ->filterByGameMap($gameMap)
            ->filterByHeroLevel($heroLevel)
            ->excludeMirror($mirror)
            ->filterByRegion($region)
            ->when(! is_null($level_one), function ($query) use ($level_one) {
                return $query->where('level_one', $level_one);
            })
            ->when(! is_null($level_four), function ($query) use ($level_four) {
                return $query->where('level_four', $level_four);
            })
            ->when(! is_null($level_seven), function ($query) use ($level_seven) {
                return $query->where('level_seven', $level_seven);
            })
            ->when(! is_null($level_ten), function ($query) use ($level_ten) {
                return $query->where('level_ten', $level_ten);
            })
            ->when(! is_null($level_thirteen), function ($query) use ($level_thirteen) {
                return $query->where('level_thirteen', $level_thirteen);
            })
            ->when(! is_null($level_sixteen), function ($query) use ($level_sixteen) {
                return $query->where('level_sixteen', $level_sixteen);
            })
            ->when(! is_null($level_twenty), function ($query) use ($level_twenty) {
                return $query->where('level_twenty', $level_twenty);
            })
            ->groupBy('global_hero_talents.win_loss')
            ->get()
            ->map(function ($item) {
                return (object) [
                    'win_loss' => $item->win_loss,
                    'games_played' => $item->games_played,
                ];
            });

        $wins = $buildsData->where('win_loss', 1)->sum('games_played');
        $losses = $buildsData->where('win_loss', 0)->sum('games_played');
        $gamesPlayed = $wins + $losses;
        $winRate = $gamesPlayed > 0 ? round(($wins / $gamesPlayed) * 100, 2) : 0;

        $buildReturnData = [
            'level_one' => $level_one ? ($talentData[$level_one] ?? null) : null,
            'level_four' => $level_four ? ($talentData[$level_four] ?? null) : null,
            'level_seven' => $level_seven ? ($talentData[$level_seven] ?? null) : null,
            'level_ten' => $level_ten ? ($talentData[$level_ten] ?? null) : null,
            'level_thirteen' => $level_thirteen ? ($talentData[$level_thirteen] ?? null) : null,
            'level_sixteen' => $level_sixteen ? ($talentData[$level_sixteen] ?? null) : null,
            'level_twenty' => $level_twenty ? ($talentData[$level_twenty] ?? null) : null,

            'wins' => $wins,
            'losses' => $losses,
            'games_played' => $gamesPlayed,
            'win_rate' => $winRate,
        ];

        $talents = HeroesDataTalent::where('hero_name', $hero_name)->orderBy('level', 'ASC')->orderBy('sort', 'ASC')->limit(100)->get();

        return [
            'talentData' => $this->formatTalentData($talents, $transformedData),
            'buildData' => $buildReturnData,
        ] + ($request->boolean('build_paths') ? ['paths' => $this->buildPaths($data)] : []);
    }

    /**
     * Every distinct talent path in the data, with its games and win rate.
     * A game that ended early stops at its last picked talent.
     */
    private function buildPaths($data): array
    {
        $paths = [];
        foreach ($data as $value) {
            $talents = [];
            foreach (self::PATH_COLUMNS as $column) {
                if (! $value[$column]) {
                    break;
                }
                $talents[] = (int) $value[$column];
            }
            if (! $talents) {
                continue;
            }
            $key = implode('|', $talents);
            $paths[$key]['talents'] = $talents;
            $paths[$key]['games'] = ($paths[$key]['games'] ?? 0) + $value['games_played'];
            $paths[$key]['wins'] = ($paths[$key]['wins'] ?? 0) + ($value['win_loss'] == 1 ? $value['games_played'] : 0);
        }

        return array_values(array_map(fn ($path) => [
            'talents' => $path['talents'],
            'games_played' => (int) $path['games'],
            'win_rate' => $path['games'] > 0 ? round($path['wins'] / $path['games'] * 100, 2) : 0,
        ], $paths));
    }

    public function getReplayData(Request $request)
    {
        $validationRules = [
            'hero' => ['required', new HeroInputValidation],
        ];

        $validationRules = array_merge($this->globalsValidationRules($request['timeframe_type'], $request['timeframe']), [
            'hero' => ['required', new HeroInputValidation],
            'selectedtalents' => ['sometimes', 'nullable', new SelectedTalentInputValidation],
        ]);

        $validator = Validator::make($request->all(), $validationRules);

        if ($validator->fails()) {
            return [
                'data' => $request->all(),
                'errors' => $validator->errors()->all(),
                'status' => 'failure to validate inputs',
            ];
        }

        $hero_name = $request['hero'];
        $selectedtalents = $request->input('selectedtalents');
        if (! is_array($selectedtalents)) {
            $selectedtalents = [];
        }

        $level_one = $selectedtalents[1] ?? null;
        $level_four = $selectedtalents[4] ?? null;
        $level_seven = $selectedtalents[7] ?? null;
        $level_ten = $selectedtalents[10] ?? null;
        $level_thirteen = $selectedtalents[13] ?? null;
        $level_sixteen = $selectedtalents[16] ?? null;
        $level_twenty = $selectedtalents[20] ?? null;

        if (! $level_one && ! $level_four && ! $level_seven && ! $level_ten && ! $level_thirteen && ! $level_sixteen && ! $level_twenty) {
            $talents = HeroesDataTalent::where('hero_name', $hero_name)->orderBy('level', 'ASC')->orderBy('sort', 'ASC')->get();

            return ['talentData' => $this->formatTalentData($talents, [])];
        }

        $gameVersion = $this->globalDataService->getTimeframeFilterValues($request['timeframe_type'], $request['timeframe']);
        // Its own prefix: GlobalTalentsBuilder holds the builder's win rates, a different shape.
        $cacheKey = $this->globalCacheKey('GlobalTalentsBuilderReplays', SeasonGameVersion::select('id')->whereIn('game_version', $gameVersion)->pluck('id')->toArray(), $request->all(), self::BUILDER_REPLAYS_CACHE_VERSION);

        return $this->asyncGlobalResponse($request, $cacheKey, $gameVersion, 'executeReplayData');
    }

    public function executeReplayData(Request $request)
    {
        $hero_name = $request['hero'];
        $selectedtalents = $request->input('selectedtalents');
        if (! is_array($selectedtalents)) {
            $selectedtalents = [];
        }

        $hero = $this->globalDataService->getHeroFilterValue($request['hero']);
        $gameVersion = $this->globalDataService->getTimeframeFilterValues($request['timeframe_type'], $request['timeframe']);
        $gameType = $this->globalDataService->getGameTypeFilterValues($request['game_type']);
        $gameMap = $this->globalDataService->getGameMapFilterValues($request['game_map']);
        $region = $this->globalDataService->getRegionFilterValues($request['region']);

        return $this->replayData(
            $hero,
            $hero_name,
            $gameVersion,
            $gameType,
            $gameMap,
            $region,
            $selectedtalents[1] ?? null,
            $selectedtalents[4] ?? null,
            $selectedtalents[7] ?? null,
            $selectedtalents[10] ?? null,
            $selectedtalents[13] ?? null,
            $selectedtalents[16] ?? null,
            $selectedtalents[20] ?? null,
        );
    }

    /** The replays behind a talent-builder result, newest first. */
    private function replayData($hero, $hero_name, $gameVersion, $gameType, $gameMap, $region, $level_one, $level_four, $level_seven, $level_ten, $level_thirteen, $level_sixteen, $level_twenty)
    {
        // Every status: older patches' builds still use talents that were since reworked or removed.
        $talentData = HeroesDataTalent::withAllStatuses()
            ->where('hero_name', $hero_name)
            ->get()
            ->keyBy('talent_id');

        $replays = Replay::query()
            ->join('player', 'player.replayID', '=', 'replay.replayID')
            ->select('replay.replayID', 'player.winner')
            ->whereIn('game_version', $gameVersion)
            ->whereIn('game_type', $gameType)
            ->where('hero', $hero)
            ->when(! is_null($gameMap), function ($query) use ($gameMap) {
                return $query->whereIn('game_map', $gameMap);
            })
            ->when(! is_null($region), function ($query) use ($region) {
                return $query->whereIn('region', $region);
            })
            ->tap(fn ($query) => $this->globalDataService->excludeDuplicateReplays($query))
            ->orderByDesc('replay.game_date')
        // ->toSql();
            ->limit(10000)
            ->get();

        $replayIDs = $replays->pluck('replayID')->toArray();
        $winners = $replays->pluck('winner', 'replayID');

        $replayTalents = Talent::select('replayID', 'level_one', 'level_four', 'level_seven', 'level_ten', 'level_thirteen', 'level_sixteen', 'level_twenty')
            ->whereIn('talents.replayID', $replayIDs)
            ->when(! is_null($level_one), function ($query) use ($level_one) {
                return $query->where('level_one', $level_one);
            })
            ->when(! is_null($level_four), function ($query) use ($level_four) {
                return $query->where('level_four', $level_four);
            })
            ->when(! is_null($level_seven), function ($query) use ($level_seven) {
                return $query->where('level_seven', $level_seven);
            })
            ->when(! is_null($level_ten), function ($query) use ($level_ten) {
                return $query->where('level_ten', $level_ten);
            })
            ->when(! is_null($level_thirteen), function ($query) use ($level_thirteen) {
                return $query->where('level_thirteen', $level_thirteen);
            })
            ->when(! is_null($level_sixteen), function ($query) use ($level_sixteen) {
                return $query->where('level_sixteen', $level_sixteen);
            })
            ->when(! is_null($level_twenty), function ($query) use ($level_twenty) {
                return $query->where('level_twenty', $level_twenty);
            })
            ->limit(50)
            ->get();

        $replayTalents = $replayTalents->map(function ($replay) use ($talentData, $winners) {
            $replay['winner'] = (int) ($winners[$replay['replayID']] ?? 0);
            $replay['level_one'] = $replay['level_one'] ? ($talentData[$replay['level_one']] ?? null) : null;
            $replay['level_four'] = $replay['level_four'] ? ($talentData[$replay['level_four']] ?? null) : null;
            $replay['level_seven'] = $replay['level_seven'] ? ($talentData[$replay['level_seven']] ?? null) : null;
            $replay['level_ten'] = $replay['level_ten'] ? ($talentData[$replay['level_ten']] ?? null) : null;
            $replay['level_thirteen'] = $replay['level_thirteen'] ? ($talentData[$replay['level_thirteen']] ?? null) : null;
            $replay['level_sixteen'] = $replay['level_sixteen'] ? ($talentData[$replay['level_sixteen']] ?? null) : null;
            $replay['level_twenty'] = $replay['level_twenty'] ? ($talentData[$replay['level_twenty']] ?? null) : null;

            return $replay;
        });

        // Plain arrays, so the cached value is the JSON shape rather than serialized models.
        return $replayTalents->values()->toArray();
    }

    private function formatTalentData($talents, $transformedData)
    {
        $groupedTalents = $talents->groupBy('level');

        $groupedTalents->each(function ($group, $level) use ($transformedData) {
            $group->each(function ($talent) use ($level, $transformedData) {

                $totalGames = null;
                $wins = null;

                if (count($transformedData) > 0) {
                    switch ($level) {
                        case 1:
                            if (array_key_exists($talent->talent_id, $transformedData['level_one'])) {
                                $wins = $transformedData['level_one'][$talent->talent_id]['wins'];
                                $losses = $transformedData['level_one'][$talent->talent_id]['losses'];
                                $totalGames = $wins + $losses;
                            }
                            break;
                        case 4:
                            if (array_key_exists($talent->talent_id, $transformedData['level_four'])) {
                                $wins = $transformedData['level_four'][$talent->talent_id]['wins'];
                                $losses = $transformedData['level_four'][$talent->talent_id]['losses'];
                                $totalGames = $wins + $losses;
                            }
                            break;
                        case 7:
                            if (array_key_exists($talent->talent_id, $transformedData['level_seven'])) {
                                $wins = $transformedData['level_seven'][$talent->talent_id]['wins'];
                                $losses = $transformedData['level_seven'][$talent->talent_id]['losses'];
                                $totalGames = $wins + $losses;
                            }
                            break;
                        case 10:
                            if (array_key_exists($talent->talent_id, $transformedData['level_ten'])) {
                                $wins = $transformedData['level_ten'][$talent->talent_id]['wins'];
                                $losses = $transformedData['level_ten'][$talent->talent_id]['losses'];
                                $totalGames = $wins + $losses;
                            }
                            break;
                        case 13:
                            if (array_key_exists($talent->talent_id, $transformedData['level_thirteen'])) {
                                $wins = $transformedData['level_thirteen'][$talent->talent_id]['wins'];
                                $losses = $transformedData['level_thirteen'][$talent->talent_id]['losses'];
                                $totalGames = $wins + $losses;
                            }
                            break;
                        case 16:
                            if (array_key_exists($talent->talent_id, $transformedData['level_sixteen'])) {
                                $wins = $transformedData['level_sixteen'][$talent->talent_id]['wins'];
                                $losses = $transformedData['level_sixteen'][$talent->talent_id]['losses'];
                                $totalGames = $wins + $losses;
                            }
                            break;
                        case 20:
                            if (array_key_exists($talent->talent_id, $transformedData['level_twenty'])) {
                                $wins = $transformedData['level_twenty'][$talent->talent_id]['wins'];
                                $losses = $transformedData['level_twenty'][$talent->talent_id]['losses'];
                                $totalGames = $wins + $losses;
                            }
                            break;
                    }
                }

                $winRate = $totalGames ? $totalGames > 0 ? ($wins / $totalGames) * 100 : null : null;

                $talent->win_rate = round($winRate, 2);
                $talent->games_played = $totalGames;
            });
        });

        return $groupedTalents;
    }
}
