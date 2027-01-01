<?php

namespace App\Http\Controllers\Esports\Other;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Esports\EsportsController;
use App\Models\Esports\Other\Battletag;
use App\Models\Esports\Other\Replay;
use App\Models\Esports\Other\Series;
use App\Models\HeroesDataTalent;
use App\Models\Map;
use App\Rules\BattletagInputProhibitCharacters;
use App\Rules\GameMapInputValidation;
use App\Rules\HeroInputValidation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class EsportOtherController extends Controller
{
    private $esport;

    private $schema;

    private $battletag;

    private $blizz_id;

    private $season;

    private $team;

    private $team_name;

    private $hero;

    private $game_map;

    public function show(Request $request)
    {
        return view('Esports.Other.OtherMain')
            ->with([
                'bladeGlobals' => $this->globalDataService->getBladeGlobals(),
                'heroes' => $this->globalDataService->getHeroes(),
                'filters' => $this->globalDataService->getFilterData(),
                'talentimages' => $this->globalDataService->getPreloadTalentImageUrls(),
                'tournament' => null,
            ] + $this->pageLists());
    }

    /** What the page picks from: every series with its games and dates, and their seasons, regions, tournaments and teams. */
    public function pageLists(): array
    {
        // Each row carries its series, so the page can narrow the lists to the chosen one
        $seasons = Replay::select('season', 'series')
            ->distinct()
            ->orderBy('season', 'desc')
            ->whereNot('series', 'Nut Cup')
            ->whereNot('series', 'Heroes Lounge')
            ->get()
            ->map(function ($season) {
                return [
                    'code' => $season->season,
                    'name' => $season->season,
                    'series' => $season->series,
                ];
            });

        $regions = Replay::select('heroesprofile_ml.regions.name as name', 'heroesprofile_ml.regions.region_id as code', 'heroesprofile_ml.replay.series as series')
            ->distinct()
            ->join('heroesprofile_ml.regions', 'heroesprofile_ml.regions.region_id', '=', 'heroesprofile_ml.replay.region')
            ->whereNot('series', 'Nut Cup')
            ->whereNot('series', 'Heroes Lounge')
            ->orderBy('code', 'asc')
            ->get();

        $tournaments = Replay::select('tournament as name', 'tournament as code', 'series')
            ->distinct()
            ->whereNot('series', 'Nut Cup')
            ->whereNot('series', 'Heroes Lounge')
            ->orderBy('name', 'asc')
            ->get();

        $teams = Replay::select('team_0_name as team_name', 'series')
            ->whereNotIn('series', ['Nut Cup', 'Heroes Lounge'])
            ->union(
                Replay::select('team_1_name as team_name', 'series')
                    ->whereNotIn('series', ['Nut Cup', 'Heroes Lounge'])
            )
            ->distinct()
            ->orderBy('team_name')
            ->get()
            ->map(function ($team) {
                return [
                    'code' => $team->team_name,
                    'name' => $team->team_name,
                    'series' => $team->series,
                ];
            });

        // Games played per series and the dates of the first and last, for the series cards
        $gamesBySeries = Replay::selectRaw('series, COUNT(*) as games, MIN(game_date) as first_game, MAX(game_date) as last_game')
            ->groupBy('series')
            ->get()
            ->keyBy('series');

        $series = Series::whereNot('name', 'Nut Cup')->whereNot('name', 'Heroes Lounge')->get()
            ->each(function ($item) use ($gamesBySeries) {
                $stats = $gamesBySeries[$item->name] ?? null;
                $item->games = (int) ($stats->games ?? 0);
                $item->first_game = $stats->first_game ?? null;
                $item->last_game = $stats->last_game ?? null;
            });

        return compact('series', 'seasons', 'regions', 'tournaments', 'teams');
    }

    public function showSeries(Request $request, $series)
    {
        $validationRules = [
            'series' => [
                'required',
                'string',
                function ($attribute, $value, $fail) {
                    if (! Series::where('name', $value)->exists()) {
                        $fail("The selected $attribute is invalid.");
                    }
                },
            ],
        ];

        $validator = Validator::make(compact('series'), $validationRules);

        if ($validator->fails()) {
            if (config('app.env') === 'production') {
                return \Redirect::to('/');
            } else {
                return [
                    'data' => $request->all(),
                    'status' => 'failure to validate inputs',
                    'errors' => $validator->errors(),
                ];
            }
        }

        return view('Esports.Other.OtherSeries')
            ->with([
                'bladeGlobals' => $this->globalDataService->getBladeGlobals(),
                'heroes' => $this->globalDataService->getHeroes(),
                'filters' => $this->globalDataService->getFilterData(),
                'talentimages' => $this->globalDataService->getPreloadTalentImageUrls(),
                'seriesimage' => $this->seriesImage($series),
                'tournament' => null,
                'urlparameters' => $request->query(),
            ] + $this->seriesLists($series));
    }

    /** One series, with its seasons, regions and tournaments. */
    public function seriesLists(string $name): array
    {
        $seasons = Replay::select('season')
            ->where('series', $name)
            ->distinct()
            ->orderBy('season', 'desc')
            ->get()
            ->map(function ($season) {
                return [
                    'code' => $season->season,
                    'name' => $season->season,
                ];
            });

        $regions = Replay::select('heroesprofile_ml.regions.name as name', 'heroesprofile_ml.regions.region_id as code')
            ->distinct()
            ->join('heroesprofile_ml.regions', 'heroesprofile_ml.regions.region_id', '=', 'heroesprofile_ml.replay.region')
            ->orderBy('code', 'asc')
            ->where('series', $name)
            ->get();

        $tournaments = Replay::select('tournament as name', 'tournament as code')
            ->distinct()
            ->orderBy('name', 'asc')
            ->where('series', $name)
            ->get();

        return ['series' => Series::where('name', $name)->first()] + compact('seasons', 'regions', 'tournaments');
    }

    public function seriesImage(string $name): string
    {
        return Series::select('icon')->where('name', $name)->first()->icon ?? 'heroesprofilelogo.png';
    }

    public function showSingleTeam(Request $request, $series, $team)
    {
        $validationRules = [
            'series' => 'required',
            'team' => 'required|string',
        ];

        $otherValidationRules = [
            'season' => 'nullable|numeric',
            'region' => 'nullable|numeric',
            'tournament' => 'nullable|string',
        ];

        $validator = Validator::make(compact('series', 'team'), $validationRules);

        $otherValidator = Validator::make($request->all(), $otherValidationRules);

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

        return view('Esports.team')
            ->with([
                'bladeGlobals' => $this->globalDataService->getBladeGlobals(),
                'filters' => $this->globalDataService->getFilterData(),
                'esport' => 'Other',
                'series' => $series,
                'seriesimage' => Series::select('icon')->where('name', $series)->first()->icon ?? 'heroesprofilelogo.png',
                'team' => $team,
                'season' => $request['season'],
                'region' => $request['region'],
                'tournament' => null,
                'image' => 'logo.png',
                'division' => null,
            ]);
    }

    public function showWithEsport(Request $request, $series, $replayID)
    {
        $validationRules = [
            'series' => 'required|string',
            'replayID' => 'required|integer',
        ];

        $validator = Validator::make(compact('series', 'replayID'), $validationRules);

        if ($validator->fails()) {
            return [
                'data' => compact('series', 'replayID'),
                'status' => 'failure to validate inputs',
            ];
        }

        return view('singleMatch')->with([
            'bladeGlobals' => $this->globalDataService->getBladeGlobals(),
            'esport' => 'Other',
            'series' => $series,
            'seriesimage' => Series::select('icon')->where('name', $series)->first()->icon ?? 'heroesprofilelogo.png',
            'replayID' => $replayID,
            'tournament' => null,
        ]);
    }

    public function showPlayer(Request $request, $series, $battletag, $blizz_id)
    {
        $validationRules = [
            'series' => 'required|string',
            'battletag' => 'required|string',
            'blizz_id' => 'required|numeric',
        ];

        $otherValidationRules = [
            'season' => 'nullable|numeric',
        ];

        $validator = Validator::make(compact('series', 'battletag', 'blizz_id'), $validationRules);

        $otherValidator = Validator::make($request->all(), $otherValidationRules);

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

        return view('Esports.singlePlayer')
            ->with([
                'bladeGlobals' => $this->globalDataService->getBladeGlobals(),
                'filters' => $this->globalDataService->getFilterData(),
                'esport' => 'Other',
                'series' => $series,
                'seriesimage' => Series::select('icon')->where('name', $series)->first()->icon ?? 'heroesprofilelogo.png',
                'battletag' => $battletag,
                'blizz_id' => $blizz_id,
                'season' => $request['season'],
                'division' => $request['division'],
                'team' => $request['team'],
                'tournament' => null,
            ]);
    }

    public function showPlayerHero(Request $request, $series, $battletag, $blizz_id, $hero)
    {
        $validationRules = [
            'series' => 'required|string',
            'battletag' => 'required|string',
            'blizz_id' => 'required|numeric',
            'hero' => ['required', new HeroInputValidation],
        ];

        $otherValidationRules = [
            'season' => 'nullable|numeric',
        ];

        $validator = Validator::make(compact('series', 'battletag', 'blizz_id', 'hero'), $validationRules);

        $otherValidator = Validator::make($request->all(), $otherValidationRules);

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

        $hero = $this->globalDataService->getHeroModel($request['hero']);

        return view('Esports.singlePlayerHero')
            ->with([
                'bladeGlobals' => $this->globalDataService->getBladeGlobals(),
                'filters' => $this->globalDataService->getFilterData(),
                'esport' => 'Other',
                'series' => $series,
                'seriesimage' => Series::select('icon')->where('name', $series)->first()->icon ?? 'heroesprofilelogo.png',
                'battletag' => $battletag,
                'blizz_id' => $blizz_id,
                'season' => $request['season'],
                'division' => null,
                'hero' => $hero,
                'tournament' => null,
            ]);
    }

    public function showPlayerMap(Request $request, $series, $battletag, $blizz_id, $game_map)
    {
        $validationRules = [
            'series' => 'required|string',
            'battletag' => 'required|string',
            'blizz_id' => 'required|numeric',
            'game_map' => ['required', new GameMapInputValidation],
        ];

        $otherValidationRules = [
            'season' => 'nullable|numeric',
        ];

        $validator = Validator::make(compact('series', 'battletag', 'blizz_id', 'game_map'), $validationRules);

        $otherValidator = Validator::make($request->all(), $otherValidationRules);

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
        $mapobject = Map::where('name', $request['game_map'])->first();

        return view('Esports.singlePlayerMap')
            ->with([
                'bladeGlobals' => $this->globalDataService->getBladeGlobals(),
                'filters' => $this->globalDataService->getFilterData(),
                'esport' => 'Other',
                'series' => $series,
                'seriesimage' => Series::select('icon')->where('name', $series)->first()->icon ?? 'heroesprofilelogo.png',
                'battletag' => $battletag,
                'blizz_id' => $blizz_id,
                'season' => $request['season'],
                'division' => null,
                'game_map' => $mapobject,
                'tournament' => null,
            ]);
    }

    public function showTeamMatchHistory(Request $request, $series, $team)
    {
        $validationRules = [
            'team' => 'required|string',
            'series' => 'required|string',
        ];

        $otherValidationRules = [
            'season' => 'nullable|numeric',
        ];

        $validator = Validator::make(compact('series', 'team'), $validationRules);
        $otherValidator = Validator::make($request->all(), $otherValidationRules);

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

        return view('Esports.teamMatchHistory')
            ->with([
                'bladeGlobals' => $this->globalDataService->getBladeGlobals(),
                'esport' => 'Other',
                'series' => $series,
                'seriesimage' => Series::select('icon')->where('name', $series)->first()->icon ?? 'heroesprofilelogo.png',
                'team' => $team,
                'season' => $request['season'],
                'type' => 'team',
                'division' => null,
                'tournament' => null,
            ]);
    }

    /** The league player pages' match history, under Other's series. */
    public function showPlayerMatchHistory(Request $request)
    {
        return app(EsportsController::class)->showPlayerMatchHistory($request);
    }

    public function getAllMatches(Request $request)
    {
        // return response()->json($request->all());

        $validationRules = [
            'series' => 'nullable|numeric',
            'region' => 'nullable|numeric',
            'tournament' => 'nullable|string',
            'season' => 'nullable|numeric',
            'team' => 'nullable|string',
            'map' => 'nullable|string',
            'userinput' => ['nullable', 'string', new BattletagInputProhibitCharacters],
            'hero' => ['sometimes', 'nullable', new HeroInputValidation],
            'pagination_page' => 'required|integer|min:1',
        ];

        $validator = Validator::make($request->all(), $validationRules);

        if ($validator->fails()) {
            return [
                'data' => [$request->all()],
                'status' => 'failure to validate inputs',
            ];
        }
        $this->series = $request['series'] ? Series::where('series_id', $request['series'])->value('name') : null;
        $mapId = $request['map'] ? Map::where('name', $request['map'])->value('map_id') : null;

        if (($request['series'] && $this->series === null) || ($request['map'] && $mapId === null)) {
            return [
                'data' => [$request->all()],
                'status' => 'failure to validate inputs',
            ];
        }

        $this->region = $request['region'];
        $tournament = $request['tournament'];
        $this->season = $request['season'];
        $this->team_name = $request['team'];
        $userinput = $request['userinput'];
        $this->schema = 'heroesprofile_ml';

        $team = $request['team'];
        $team_id = null;

        $pagination_page = $request['pagination_page'];
        $perPage = 100;

        $maps = Map::all();
        $maps = $maps->keyBy('map_id');

        $this->hero = $request['hero'] ? $this->globalDataService->getHeroes()->keyBy('name')[$request['hero']]->id : null;

        $result = DB::table($this->schema.'.replay')
            ->when($userinput || $this->hero, function ($query) {
                $query->join($this->schema.'.player', $this->schema.'.player.replayID', '=', $this->schema.'.replay.replayID')
                    ->join($this->schema.'.battletags', $this->schema.'.battletags.player_id', '=', $this->schema.'.player.battletag');
            })
            ->when($this->series, function ($query) {
                return $query->where(function ($query) {
                    $query->where($this->schema.'.replay.series', $this->series);
                });
            })
            ->whereNot($this->schema.'.replay.series', 'Heroes Lounge')
            ->whereNot($this->schema.'.replay.series', 'Nut Cup')
            ->when($this->region, function ($query) {
                return $query->where($this->schema.'.replay.region', $this->region);
            })
            ->when($tournament, function ($query) use ($tournament) {
                return $query->where($this->schema.'.replay.tournament', $tournament);
            })
            ->when($this->season, function ($query) {
                return $query->where($this->schema.'.replay.season', $this->season);
            })
            ->when($this->team_name, function ($query) {
                return $query->where(function ($query) {
                    $query->where('team_0_name', $this->team_name)
                        ->orWhere('team_1_name', $this->team_name);
                });
            })
            ->when($mapId, function ($query) use ($mapId) {
                return $query->where('game_map', $mapId);
            })
            ->when($userinput, function ($query) use ($userinput) {
                $playerIds = [];

                if (strpos($userinput, '#') !== false) {
                    $playerIds = Battletag::where('battletag', $userinput)->pluck('player_id')->toArray();
                } else {
                    $playerIds = Battletag::where('battletag', 'like', '%'.$userinput.'%')->pluck('player_id')->toArray();
                }

                return $query->whereIn($this->schema.'.player.battletag', $playerIds);
            })
            ->when($this->hero, function ($query) {
                return $query->where($this->schema.'.player.hero', $this->hero);
            })
            ->select($this->schema.'.replay.replayID', $this->schema.'.replay.game_date')
            ->groupBy($this->schema.'.replay.replayID', $this->schema.'.replay.game_date')
            ->orderByDesc($this->schema.'.replay.game_date')
            ->paginate($perPage, ['*'], 'page', $pagination_page);

        return [
            'data' => $this->allMatchRows($result->pluck('replayID')->all(), $maps),
            'current_page' => $result->currentPage(),
            'last_page' => $result->lastPage(),
            'per_page' => $result->perPage(),
            'total' => $result->total(),
        ];
    }

    /** The recent-match rows' shape for these games, newest first, each with its series, tournament and region. */
    private function allMatchRows(array $replayIDs, $maps): array
    {
        if (! $replayIDs) {
            return [];
        }

        $rows = DB::table($this->schema.'.replay')
            ->join($this->schema.'.player', $this->schema.'.player.replayID', '=', $this->schema.'.replay.replayID')
            ->leftJoin($this->schema.'.battletags', $this->schema.'.battletags.player_id', '=', $this->schema.'.player.battletag')
            ->leftJoin($this->schema.'.teams', $this->schema.'.teams.team_id', '=', $this->schema.'.player.team_id')
            ->select([
                $this->schema.'.replay.replayID',
                $this->schema.'.replay.series',
                $this->schema.'.replay.tournament',
                $this->schema.'.replay.season',
                $this->schema.'.replay.region',
                $this->schema.'.replay.game_date',
                $this->schema.'.replay.game_map',
                $this->schema.'.replay.game',
                $this->schema.'.replay.round',
                $this->schema.'.replay.team_0_name',
                $this->schema.'.replay.team_1_name',
                $this->schema.'.player.hero',
                $this->schema.'.player.team',
                $this->schema.'.player.winner',
                $this->schema.'.player.blizz_id',
                $this->schema.'.battletags.battletag AS battletag_name',
                $this->schema.'.teams.team_name AS side_team_name',
            ])
            ->whereIn($this->schema.'.replay.replayID', $replayIDs)
            ->get()
            ->groupBy('replayID');

        $heroData = $this->globalDataService->getHeroes()->keyBy('id');
        $icons = Series::pluck('icon', 'name');
        $regions = DB::table($this->schema.'.regions')->pluck('name', 'region_id');

        $matches = [];
        foreach ($replayIDs as $replayID) {
            $group = $rows->get($replayID);
            if (! $group) {
                continue;
            }
            $first = $group->first();

            $heroes = [];
            for ($i = 0; $i < 10; $i++) {
                $heroes[$i] = isset($group[$i], $group[$i]->hero, $heroData[$group[$i]->hero]) ? $heroData[$group[$i]->hero] : null;
            }

            // Keyed by the players' own side, as replay.team_0_name doesn't always sit on side 0
            $teams = [[], []];
            $sideNames = [null, null];
            $winner = null;
            foreach ($group as $row) {
                if (array_key_exists($row->team, $sideNames) && $sideNames[$row->team] === null && $row->side_team_name) {
                    $sideNames[$row->team] = $row->side_team_name;
                }
                if (isset($row->hero, $heroData[$row->hero]) && isset($teams[$row->team])) {
                    $teams[$row->team][] = [
                        'hero' => $heroData[$row->hero],
                        'battletag' => $row->battletag_name ? explode('#', $row->battletag_name)[0] : null,
                        'blizz_id' => $row->blizz_id,
                    ];
                }
                if ($row->winner == 1) {
                    $winner = (int) $row->team;
                }
            }

            // Other's pages show the series icon for every team
            $image = '/images/EsportOther/'.($icons[$first->series] ?? 'heroesprofilelogo.png');

            $matches[] = [
                'replayID' => $first->replayID,
                'series' => $first->series,
                'tournament' => $first->tournament,
                'season' => $first->season,
                'region_name' => $regions[$first->region] ?? null,
                'game_date' => $first->game_date,
                'game_map' => $maps[$first->game_map] ?? null,
                'game' => $first->game,
                'round' => $first->round,
                'team_0_name' => $first->team_0_name,
                'team_1_name' => $first->team_1_name,
                'heroes' => $heroes,
                'teams' => $teams,
                'team_images' => [$image, $image],
                'side_names' => $sideNames,
                'winner' => $winner,
            ];
        }

        return $matches;
    }

    public function getTeamData(Request $request)
    {

        $validationRules = [
            'series' => [
                'required',
                'string',
                function ($attribute, $value, $fail) {
                    if (! Series::where('name', $value)->exists()) {
                        $fail("The selected $attribute is invalid.");
                    }
                },
            ],
            'season' => 'nullable|integer',
            'region' => 'nullable|integer',
            'tournament' => 'nullable|string',
        ];

        $validator = Validator::make($request->all(), $validationRules);

        // JSON in every environment, not a redirect home that hands the page the home page's HTML. Still a 200, as /api/v1
        // has always answered it (the old design reads it)
        if ($validator->fails()) {
            return response()->json([
                'data' => $request->all(),
                'status' => 'failure to validate inputs',
                'errors' => $validator->errors(),
            ]);
        }

        $series = $request['series'];
        $region = $request['region'];
        $season = $request['season'];
        $tournament = $request['tournament'];

        $teams = Replay::selectRaw('team_0_name as team_name')
            ->where('series', $series)
            ->when($region, function ($query) use ($region) {
                return $query->where('replay.region', $region);
            })
            ->when($tournament, function ($query) use ($tournament) {
                return $query->where('tournament', $tournament);
            })
            ->when($season, function ($query) use ($season) {
                return $query->where('season', $season);
            })
            ->union(
                Replay::selectRaw('team_1_name as team_name')
                    ->where('series', $series)
                    ->when($region, function ($query) use ($region) {
                        return $query->where('region', $region);
                    })
                    ->when($tournament, function ($query) use ($tournament) {
                        return $query->where('tournament', $tournament);
                    })
                    ->when($season, function ($query) use ($season) {
                        return $query->where('season', $season);
                    })
            )
            ->distinct()
            ->orderBy('team_name', 'asc')
            ->pluck('team_name');

        return $teams;
    }

    public function playerSearch(Request $request)
    {
        $validationRules = [
            'userinput' => ['required', 'string', new BattletagInputProhibitCharacters],
            'series' => 'required|string',
        ];

        $validator = Validator::make($request->all(), $validationRules);

        if ($validator->fails()) {
            return [
                'data' => $request->all(),
                'errors' => $validator->errors()->all(),
                'status' => 'failure to validate inputs',
            ];
        }

        $input = $request['userinput'];
        $input = str_replace(' ', '', $input);

        $data = Battletag::select('heroesprofile_ml.battletags.blizz_id', 'heroesprofile_ml.battletags.battletag', 'heroesprofile_ml.battletags.region')
            ->join('heroesprofile_ml.player', 'heroesprofile_ml.player.battletag', '=', 'heroesprofile_ml.battletags.player_id')
            ->join('heroesprofile_ml.replay', 'heroesprofile_ml.replay.replayID', '=', 'heroesprofile_ml.player.replayID')
            ->where('heroesprofile_ml.replay.series', $request['series']);

        if (strpos($input, '#') !== false) {
            $data->where('heroesprofile_ml.battletags.battletag', $input);
        } else {
            $data->where('heroesprofile_ml.battletags.battletag', 'LIKE', '%'.$input.'#%');
        }

        $data = $data->get();

        $firstBlizzId = collect($data)
            ->groupBy(fn ($item) => strtolower(explode('#', $item->battletag)[0]))
            ->map(fn ($group) => [
                'blizz_id' => $group->first()->blizz_id,
                'battletag' => explode('#', $group->first()->battletag)[0],
                'region' => $group->first()->region,
            ])
            ->values();

        return $firstBlizzId;
    }

    public function getData(Request $request)
    {
        $validationRules = [
            'esport' => 'required|in:NGS,CCL,MastersClash,HeroesInternational,Other',
            'team' => 'nullable|string',
            'series' => 'nullable|string',
            'battletag' => 'nullable|string',
            'blizz_id' => 'nullable|string',
            'season' => 'nullable|numeric',
            'hero' => ['sometimes', 'nullable', new HeroInputValidation],
            'game_map' => ['sometimes', 'nullable',  new GameMapInputValidation],
        ];

        $validator = Validator::make($request->all(), $validationRules);

        if ($validator->fails()) {
            return [
                'data' => [$request->all()],
                'status' => 'failure to validate inputs',
            ];
        }
        $this->esport = $request['esport'];

        $this->schema = 'heroesprofile';

        $this->blizz_id = $request['blizz_id'];
        $this->battletag = $request['battletag'];
        $this->team = $request['team'];

        $this->season = $request['season'];

        $this->hero = $request['hero'] ? $this->globalDataService->getHeroes()->keyBy('name')[$request['hero']]->id : null;
        $this->game_map = $request['game_map'] ? Map::where('name', $request['game_map'])->pluck('map_id')->toArray() : null;

        $this->series = $request['series'];

        // By name: one team has a row per tournament and season, so any single team_id misses the rest
        $this->team_name = $request['team'];

        $this->schema .= '_ml';

        $results = DB::table($this->schema.'.replay')
            ->join($this->schema.'.player', $this->schema.'.player.replayID', '=', $this->schema.'.replay.replayID')
            ->join($this->schema.'.battletags', $this->schema.'.battletags.player_id', '=', $this->schema.'.player.battletag')
            ->join($this->schema.'.scores', function ($join) {
                $join->on($this->schema.'.scores.replayID', '=', $this->schema.'.replay.replayID')
                    ->on($this->schema.'.scores.battletag', '=', $this->schema.'.player.battletag');
            })
            ->join($this->schema.'.talents', function ($join) {
                $join->on($this->schema.'.talents.replayID', '=', $this->schema.'.replay.replayID')
                    ->on($this->schema.'.talents.battletag', '=', $this->schema.'.player.battletag');
            })
            ->join($this->schema.'.teams', function ($join) {
                $join->on($this->schema.'.teams.team_id', '=', $this->schema.'.player.team_id');
            })
            ->join('heroesprofile.heroes', 'heroesprofile.heroes.id', '=', $this->schema.'.player.hero')
            ->select([
                $this->schema.'.teams.team_name',
                $this->schema.'.teams.image',
                DB::raw('SUBSTRING_INDEX('.$this->schema.'.battletags.battletag, "#", 1) as battletag'),
                $this->schema.'.battletags.blizz_id',
                $this->schema.'.replay.replayID',
                $this->schema.'.replay.game_date',
                $this->schema.'.replay.game_map',
                $this->schema.'.replay.game',
                $this->schema.'.replay.round',
                'heroes.new_role',
                $this->schema.'.player.winner',
                $this->schema.'.player.blizz_id',
                $this->schema.'.player.hero',
                $this->schema.'.player.team',
                $this->schema.'.player.hero_level',
                $this->schema.'.player.mastery_tier as mastery_taunt',
                $this->schema.'.scores.kills',
                $this->schema.'.scores.assists',
                $this->schema.'.scores.takedowns',
                $this->schema.'.scores.time_spent_dead',
                $this->schema.'.scores.deaths',
                $this->schema.'.talents.level_one AS level_one',
                $this->schema.'.talents.level_four AS level_four',
                $this->schema.'.talents.level_seven AS level_seven',
                $this->schema.'.talents.level_ten AS level_ten',
                $this->schema.'.talents.level_thirteen AS level_thirteen',
                $this->schema.'.talents.level_sixteen AS level_sixteen',
                $this->schema.'.talents.level_twenty AS level_twenty',
                $this->schema.'.replay.team_0_name',
                $this->schema.'.replay.team_1_name',
                $this->schema.'.player.team_id',
                $this->schema.'.replay.season',
            ])
            ->where($this->schema.'.replay.series', $this->series)

            ->when($this->team, function ($query) {
                return $query->where(function ($query) {
                    $query->where('teams.team_name', $this->team_name);
                });
            })
            ->when(! is_null($this->blizz_id), function ($query) {
                return $query->where($this->schema.'.player.blizz_id', $this->blizz_id);
            })

            ->when(! is_null($this->hero), function ($query) {
                return $query->where($this->schema.'.player.hero', $this->hero);
            })
            ->when(! is_null($this->season), function ($query) {
                return $query->where($this->schema.'.replay.season', $this->season);
            })
            ->when(! is_null($this->game_map), function ($query) {
                return $query->where($this->schema.'.replay.game_map', $this->game_map);
            })

        // ->toSql();
            ->get();
        // return $results;

        $heroData = $this->globalDataService->getHeroes();
        $heroData = $heroData->keyBy('id');

        $maps = Map::all();
        $maps = $maps->keyBy('map_id');

        $replaysLost = $results->filter(function ($result) {
            return $result->winner === 0;
        });

        $replaysWon = $results->filter(function ($result) {
            return $result->winner === 1;
        });

        $topEnemyHeroes = $this->getTopEnemyAlly($replaysLost->pluck('replayID')->toArray(), $this->team, $heroData, 0);
        $topAllyHeroes = $this->getTopEnemyAlly($replaysWon->pluck('replayID')->toArray(), $this->team, $heroData, 1);

        $teamData = DB::table($this->schema.'.replay')
            ->join($this->schema.'.player', $this->schema.'.player.replayID', '=', $this->schema.'.replay.replayID')
            ->join($this->schema.'.teams', function ($join) {
                $join->on($this->schema.'.teams.team_id', '=', $this->schema.'.player.team_id');
            })
            ->select([
                $this->schema.'.teams.team_name',
                $this->schema.'.teams.image',
            ])
            ->whereIn($this->schema.'.replay.replayID', $results->pluck('replayID')->toArray())
            ->get();

        $teamImageMap = [];

        foreach ($teamData as $result) {
            $teamImageMap[$result->team_name] = $result->image;
        }

        $topEnemyTeams = $this->getTopEnemyTeams($replaysLost->pluck('replayID')->toArray(), $this->team, $teamImageMap, $this->series);

        // By blizz_id: battletag here is the name without its #tag, which two players can share
        $players = $results->groupBy('blizz_id')->map(function ($playerResults) use ($heroData) {
            $totalGames = $playerResults->count();
            $mostPlayedHero = $playerResults->groupBy('hero')->sortDesc()->keys()->first();

            $totalGamesOnHero = $playerResults->where('hero', $mostPlayedHero)->count();
            $winsOnMostPlayedHero = $playerResults->where('hero', $mostPlayedHero)->where('winner', 1)->count();

            $winRateOnMostPlayedHero = ($totalGamesOnHero > 0) ? round(($winsOnMostPlayedHero / $totalGamesOnHero) * 100, 2) : 0;

            $mostPlayedRole = $playerResults->groupBy('new_role')->sortDesc()->keys()->first();
            $totalGames = $playerResults->count();
            $blizzId = $playerResults->first()->blizz_id;

            $battletag = explode('#', $playerResults->first()->battletag)[0];

            $playerlink = "/Esports/{$this->esport}/{$this->series}/Player/{$battletag}/{$blizzId}";

            if ($this->season) {
                $playerlink .= "?season={$this->season}";
            }

            $herolink = "/Esports/{$this->esport}/".$this->series."/Player/{$battletag}/{$blizzId}/Hero/{$heroData[$mostPlayedHero]['name']}";

            if ($this->season) {
                $herolink .= "?season={$this->season}";
            }

            return [
                'battletag' => explode('#', $battletag)[0],
                'blizz_id' => $blizzId,
                'most_played_hero' => $heroData[$mostPlayedHero],
                'win_rate_on_hero' => $winRateOnMostPlayedHero,
                'most_played_role' => $mostPlayedRole,
                'games_played' => $totalGames,
                'playerlink' => $playerlink,
                'herolink' => $herolink,
            ];
        })->sortByDesc('games_played')->values();

        $matches = $results->groupBy('replayID')->map(function ($group) use ($heroData, $maps) {

            if (! is_null($this->blizz_id)) {
                $heroes = [
                    0 => $group[0] && $group[0]->hero ? ['hero' => $heroData[$group[0]->hero]] : null,
                ];
            } else {
                $heroes = [];
                for ($i = 0; $i < 5; $i++) {
                    $heroes[$i] = isset($group[$i]) && $group[$i]->hero ? ['hero' => $heroData[$group[$i]->hero]] : null;
                }
            }

            $team_0_name = $group[0]->team_0_name;
            $team_1_name = $group[0]->team_1_name;

            return [
                'replayID' => $group[0]->replayID,
                'game_date' => $group[0]->game_date,
                'game_map' => isset($maps[$group[0]->game_map]) ? $maps[$group[0]->game_map] : null,
                'game' => $group[0]->game,
                'round' => $group[0]->round,
                'team_0_name' => $team_0_name,
                'team_1_name' => $team_1_name,
                'winner' => 1,
                'heroes' => $heroes,
            ];
        })->sortByDesc('game_date')->take(10)->values()->all();

        $heroes = $results->groupBy('hero')->map(function ($group) use ($heroData) {
            $wins = $group->sum(function ($item) {
                return $item->winner == 1 ? 1 : 0;
            });

            $losses = $group->sum(function ($item) {
                return $item->winner == 0 ? 1 : 0;
            });

            $gamesPlayed = $wins + $losses;

            $link = "/Esports/{$this->esport}/{$this->series}/Player/{$this->battletag}/{$this->blizz_id}/Hero/{$heroData[$group[0]->hero]['name']}";

            if ($this->season) {
                $link .= "?season={$this->season}";
            }

            return [
                'hero_id' => $group[0]->hero,
                'hero' => $heroData[$group[0]->hero],
                'name' => $heroData[$group[0]->hero]['name'],
                'wins' => $wins,
                'losses' => $losses,
                'win_rate' => $gamesPlayed > 0 ? round(($wins / $gamesPlayed) * 100, 2) : 0,
                'games_played' => $gamesPlayed,
                'battletag' => $this->battletag,
                'blizz_id' => $this->blizz_id,
                'season' => $this->season,
                'link' => $link,
            ];
        });

        $filteredHeroes = $heroes->filter(function ($hero) {
            return is_null($this->blizz_id) ? $hero['games_played'] >= 5 : $hero['games_played'];
        });

        $heroTopthreeHighestWinRate = $filteredHeroes->sortByDesc('win_rate')->take(3);
        $heroTopthreeLowestWinRate = $filteredHeroes->sortBy('win_rate')->take(3);
        $heroTopthreeMostPlayed = $filteredHeroes->sortByDesc('games_played')->take(3);

        $mapData = $results->groupBy('game_map')->map(function ($group) use ($maps) {
            $wins = $group->sum(function ($item) {
                return $item->winner == 1 ? 1 : 0;
            }) / 5;

            $losses = $group->sum(function ($item) {
                return $item->winner == 0 ? 1 : 0;
            }) / 5;

            if (! is_null($this->blizz_id)) {
                $wins *= 5;
                $losses *= 5;
            }

            $gamesPlayed = $wins + $losses;

            $link = "/Esports/{$this->esport}/{$this->series}/Player/{$this->battletag}/{$this->blizz_id}/Map/".(isset($maps[$group[0]->game_map]) ? $maps[$group[0]->game_map]['name'] : 'Unknown Map');

            if ($this->season) {
                $link .= "?season={$this->season}";
            }

            return [
                'map_id' => $group[0]->game_map,
                'map' => isset($maps[$group[0]->game_map]) ? $maps[$group[0]->game_map] : null,
                'game_map' => isset($maps[$group[0]->game_map]) ? $maps[$group[0]->game_map] : null,
                'name' => isset($maps[$group[0]->game_map]) ? $maps[$group[0]->game_map]['name'] : 'Unknown Map',
                'wins' => $wins,
                'losses' => $losses,
                'win_rate' => $gamesPlayed > 0 ? round(($wins / $gamesPlayed) * 100, 2) : 0,
                'games_played' => $gamesPlayed,
                'battletag' => $this->battletag,
                'blizz_id' => $this->blizz_id,
                'season' => $this->season,
                'link' => $link,
            ];
        });

        $mapTopthreeHighestWinRate = $mapData->sortByDesc('win_rate')->take(3);
        $mapTopthreeLowestWinRate = $mapData->sortBy('win_rate')->take(3);
        $mapTopthreeMostPlayed = $mapData->sortByDesc('games_played')->take(3);

        $replayIDs = $results->pluck('replayID')->toArray();

        $mapBanData = null;
        $mapBanDataTransformed = [];
        $mapBanReturn = [];
        $counter = 0;

        // The team's or the player's seasons, from this league's own replay and player tables
        $seasons = DB::table($this->schema.'.replay')
            ->select($this->schema.'.replay.season')
            ->join($this->schema.'.player', $this->schema.'.player.replayID', '=', $this->schema.'.replay.replayID')
            ->when($this->team, function ($query) {
                return $query->where(function ($query) {
                    $query->where($this->schema.'.replay.team_0_name', $this->team_name)
                        ->orWhere($this->schema.'.replay.team_1_name', $this->team_name);
                });
            })
            ->when(! is_null($this->blizz_id), function ($query) {
                return $query->where($this->schema.'.player.blizz_id', $this->blizz_id);
            })
            ->distinct()
            ->orderBy('season', 'desc')
            ->get()
            ->map(function ($season) {
                return ['code' => $season->season, 'name' => $season->season];
            })
            ->toArray();

        array_unshift($seasons, ['code' => null, 'name' => 'All']);

        $divisions = null;
        $wins = 0;
        $losses = 0;

        if (! is_null($this->battletag)) {
            $wins = $results->where('winner', 1)->count();
            $losses = $results->where('winner', 0)->count();
        } else {
            $wins = $results->where('winner', 1)->count() / 5;
            $losses = $results->where('winner', 0)->count() / 5;
        }

        $gamesPlayed = $wins + $losses;

        $win_rate = $gamesPlayed > 0 ? round(($wins / $gamesPlayed) * 100, 2) : 0;

        $totalDeaths = $results->sum('deaths');

        $kdr = $totalDeaths > 0 ? round($results->sum('kills') / $totalDeaths, 2) : $results->sum('kills');
        $kda = $totalDeaths > 0 ? round($results->sum('takedowns') / $totalDeaths, 2) : $results->sum('takedowns');

        $totalSeconds = $results->sum('time_spent_dead');
        $days = floor($totalSeconds / (3600 * 24));
        $hours = floor(($totalSeconds % (3600 * 24)) / 3600);
        $minutes = floor(($totalSeconds % 3600) / 60);
        $seconds = $totalSeconds % 60;
        $time_spent_dead = $days > 0 ? "{$days} days, {$hours} hours, {$minutes} minutes, {$seconds} seconds" : "{$hours} hours, {$minutes} minutes, {$seconds} seconds";

        $banned_data = $this->getBanData($results, 0, 1, $heroData);
        $enemy_banned_data = $this->getBanData($results, 1, 0, $heroData);

        $image = '/images/EsportOther/'.(Series::select('icon')->where('name', $this->series)->first()->icon ?? 'heroesprofilelogo.png');

        return [
            'wins' => $wins,
            'losses' => $losses,
            'win_rate' => $win_rate,
            'kdr' => $kdr,
            'kda' => $kda,
            'takedowns' => $results->sum('takedowns'),
            'kills' => $results->sum('kills'),
            'assists' => $results->sum('assists'),
            'icon_url' => $image,
            'time_spent_dead' => $time_spent_dead,
            'deaths' => $totalDeaths,
            'total_games' => $gamesPlayed,
            'matches' => $matches,
            'heroes' => $heroes->sortBy('name')->values(),
            'hero_top_three_most_played' => $heroTopthreeMostPlayed->values(),
            'hero_top_three_highest_win_rate' => $heroTopthreeHighestWinRate->values(),
            'hero_top_three_lowest_win_rate' => $heroTopthreeLowestWinRate->values(),
            'maps' => $mapData->sortBy('name')->values(),
            'map_top_three_most_played' => $mapTopthreeMostPlayed->values(),
            'map_top_three_highest_win_rate' => $mapTopthreeHighestWinRate->values(),
            'map_top_three_lowest_win_rate' => $mapTopthreeLowestWinRate->values(),
            'seasons' => $seasons,
            'divisions' => $divisions,
            'players' => $players,
            'heroes_lost_against' => $topEnemyHeroes,
            'heroes_won_against' => $topAllyHeroes,
            'enemy_teams' => $topEnemyTeams,
            'team_ban_date' => $banned_data,
            'enemy_ban_date' => $enemy_banned_data,
            'maps_banned' => $mapBanReturn,
        ];
    }

    private function getTopEnemyAlly($replayIDs, $team, $heroData, $type)
    {
        $results = DB::table($this->schema.'.replay')
            ->join($this->schema.'.player', $this->schema.'.player.replayID', '=', $this->schema.'.replay.replayID')
            ->join($this->schema.'.teams', function ($join) {
                $join->on($this->schema.'.teams.team_id', '=', $this->schema.'.player.team_id');
            })
            ->select([
                $this->schema.'.replay.replayID',
                $this->schema.'.player.hero',
            ])
            ->whereIn($this->schema.'.replay.replayID', $replayIDs)
            ->whereNot($this->schema.'.teams.team_name', $team)
            ->get();
        $groupedResults = $results->groupBy('hero')->map(function ($group) {
            return $group->count();
        })->sortByDesc(function ($count) {
            return $count;
        });
        $returnData = [];
        $counter = 0;
        foreach ($groupedResults as $hero => $count) {
            $returnData[$counter]['hero'] = $heroData[$hero];
            $returnData[$counter]['total'] = $count;

            if ($type == 1) {
                $returnData[$counter]['inputhover'] = 'Won while on a team with '.$heroData[$hero]['name'].' '.$count.' times ('.round(($count / (count($replayIDs)) * 5) * 100, 2).'% of all games won as '.$team.')';
            } else {
                $returnData[$counter]['inputhover'] = 'Lost against a team with '.$heroData[$hero]['name'].' '.$count.' times ('.round(($count / (count($replayIDs)) * 5) * 100, 2).'% of all games lost as '.$team.')';
            }
            $counter++;
        }

        return $returnData;
    }

    private function getTopEnemyTeams($replayIDs, $team, $teamImageMap, $series)
    {
        $results = DB::table($this->schema.'.replay')
            ->join($this->schema.'.player', $this->schema.'.player.replayID', '=', $this->schema.'.replay.replayID')
            ->join($this->schema.'.teams', function ($join) {
                $join->on($this->schema.'.teams.team_id', '=', $this->schema.'.player.team_id');
            })
            ->select([
                $this->schema.'.replay.replayID',
                $this->schema.'.teams.team_name',
                $this->schema.'.teams.image',
            ])
            ->whereIn($this->schema.'.replay.replayID', $replayIDs)
            ->whereNot($this->schema.'.teams.team_name', $team)
            ->get();

        $groupedResults = $results->groupBy('team_name')->map(function ($group) {
            return $group->count() / 5;
        })->sortByDesc(function ($count) {
            return $count;
        });

        $returnData = [];
        $counter = 0;

        foreach ($groupedResults as $enemyteam => $count) {
            $returnData[$counter]['team'] = $enemyteam;
            $returnData[$counter]['total'] = $count;

            $image = $teamImageMap[$enemyteam];

            $image = '/images/EsportOther/'.(Series::select('icon')->where('name', $series)->first()->icon ?? 'heroesprofilelogo.png');

            $returnData[$counter]['icon_url'] = $image;

            $returnData[$counter]['inputhover'] = 'Lost against team '.$enemyteam.' '.$count.' times ('.round((($count / (count($replayIDs))) * 100) * 5, 2).'% of all games lost as '.$team.')';

            $enemy_link = "/Esports/{$this->esport}/{$this->series}/Team/{$enemyteam}";

            if ($this->season) {
                $enemy_link .= "?season={$this->season}";
            }

            $returnData[$counter]['enemy_link'] = $enemy_link;

            $counter++;
            if ($counter == 5) {
                break;
            }
        }

        return $returnData;
    }

    private function getBanData($results, $team1, $team2, $heroData)
    {
        $replaysTeam0 = $results->filter(function ($result) {
            return $result->team === 0;
        });

        $replaysTeam1 = $results->filter(function ($result) {
            return $result->team === 1;
        });

        $banData0 = DB::table($this->schema.'.replay_bans')
            ->whereIn($this->schema.'.replay_bans.replayID', $replaysTeam0->pluck('replayID')->toArray())
            ->where($this->schema.'.replay_bans.team', $team1)
            ->get();

        $banData1 = DB::table($this->schema.'.replay_bans')
            ->whereIn($this->schema.'.replay_bans.replayID', $replaysTeam1->pluck('replayID')->toArray())
            ->where($this->schema.'.replay_bans.team', $team2)
            ->get();

        $banned_heroes = [];
        foreach ($banData0 as $banData) {

            if (! array_key_exists($banData->hero, $banned_heroes)) {
                $banned_heroes[$banData->hero] = 0;
            }
            $banned_heroes[$banData->hero]++;
        }
        foreach ($banData1 as $banData) {

            if (! array_key_exists($banData->hero, $banned_heroes)) {
                $banned_heroes[$banData->hero] = 0;
            }
            $banned_heroes[$banData->hero]++;
        }

        $return_banned_data = [];
        $counter = 0;
        foreach ($banned_heroes as $heroBanData => $value) {
            $return_banned_data[$counter]['hero'] = $heroData[$heroBanData];
            $return_banned_data[$counter]['bans'] = $value;
            $return_banned_data[$counter]['inputhover'] = 'Times Banned: '.$value;
            $counter++;
        }

        usort($return_banned_data, function ($a, $b) {
            return $b['bans'] - $a['bans'];
        });

        return $return_banned_data;
    }

    public function getOverallHeroStats(Request $request)
    {
        // return response()->json($request->all());

        $validationRules = [
            'esport' => 'required|in:Other',
            'series' => 'required|string',
            'season' => 'nullable|numeric',
            'tournament' => 'nullable|string',
            'region' => 'nullable|numeric',
        ];

        $validator = Validator::make($request->all(), $validationRules);

        if ($validator->fails()) {
            return [
                'data' => $request->all(),
                'errors' => $validator->errors()->all(),
                'status' => 'failure to validate inputs',
            ];
        }

        $this->season = $request['season'];
        $this->esport = $request['esport'];
        $this->series = $request['series'];
        $this->schema = 'heroesprofile_ml';
        $this->tournament = $request['tournament'];
        $this->region = $request['region'];

        $heroResults = DB::table($this->schema.'.replay')->select('replay.replayID', 'hero', 'winner')
            ->join($this->schema.'.player', $this->schema.'.player.replayID', '=', $this->schema.'.replay.replayID')
            ->where($this->schema.'.replay.series', $this->series)
            ->when($this->region, function ($query) {
                return $query->where($this->schema.'.replay.region', $this->region);
            })
            ->when($this->tournament, function ($query) {
                return $query->where($this->schema.'.replay.tournament', $this->tournament);
            })
            ->when($this->season, function ($query) {
                return $query->where($this->schema.'.replay.season', $this->season);
            })
            ->get();

        $banResults = DB::table($this->schema.'.replay_bans')->whereIn('replayID', $heroResults->pluck('replayID')->toArray())
            ->groupBy('hero')
            ->select('hero')
            ->selectRaw('COUNT(*) as ban_count')
            ->get();

        $totalBanCount = $banResults->sum('ban_count') / 6;

        $banResults = $banResults->pluck('ban_count', 'hero')->toArray();

        $heroData = $this->globalDataService->getHeroes();
        $heroData = $heroData->keyBy('id');

        $totalGames = $heroResults->count() / 10;

        $groupedResults = $heroResults->groupBy('hero')->map(function ($group) use ($banResults, $totalBanCount, $heroData, $totalGames) {
            $wins = $group->sum('winner');
            $losses = $group->count() - $wins;
            $gamesPlayed = $wins + $losses;

            $bans = array_key_exists($group->first()->hero, $banResults) && $banResults[$group->first()->hero] > 0 ? $banResults[$group->first()->hero] : 0;

            return [
                'hero' => $heroData[$group->first()->hero],
                'hero_id' => $group->first()->hero,
                'wins' => $wins,
                'losses' => $losses,
                'games_played' => $gamesPlayed,
                'win_rate' => $gamesPlayed > 0 ? round(($wins / $gamesPlayed) * 100, 2) : 0,
                'ban_rate' => $bans > 0 ? round(($bans / $totalBanCount) * 100, 2) : 0,
                'bans' => $bans,
                'popularity' => round((($gamesPlayed + $bans) / $totalGames) * 100, 2),
            ];
        })
            // Name breaks ties: the query has no order of its own
            ->sortBy([['win_rate', 'desc'], ['hero.name', 'asc']])
            ->values()
            ->all();

        return $groupedResults;
    }

    public function getOverallTalentStats(Request $request)
    {
        // return response()->json($request->all());

        $validationRules = [
            'esport' => 'required|in:Other',
            'series' => 'required|string',
            'season' => 'nullable|numeric',
            'hero' => ['required', new HeroInputValidation],
            'tournament' => 'nullable|string',
            'region' => 'nullable|numeric',
        ];

        $validator = Validator::make($request->all(), $validationRules);

        if ($validator->fails()) {
            return [
                'data' => $request->all(),
                'errors' => $validator->errors()->all(),
                'status' => 'failure to validate inputs',
            ];
        }

        $this->season = $request['season'];
        $hero = $this->globalDataService->getHeroes()->keyBy('name')[$request['hero']]->id;

        $this->series = $request['series'];
        $this->esport = $request['esport'];
        $this->schema = 'heroesprofile_ml';
        $this->tournament = $request['tournament'];
        $this->region = $request['region'];

        $result = DB::table($this->schema.'.replay')
            ->join($this->schema.'.player', $this->schema.'.player.replayID', '=', $this->schema.'.replay.replayID')
            ->join($this->schema.'.talents', function ($join) {
                $join->on($this->schema.'.talents.replayID', '=', $this->schema.'.replay.replayID')
                    ->on($this->schema.'.talents.battletag', '=', $this->schema.'.player.battletag');
            })
            ->select([
                $this->schema.'.player.winner AS winner',
                $this->schema.'.player.hero AS hero',
                $this->schema.'.talents.level_one AS level_one',
                $this->schema.'.talents.level_four AS level_four',
                $this->schema.'.talents.level_seven AS level_seven',
                $this->schema.'.talents.level_ten AS level_ten',
                $this->schema.'.talents.level_thirteen AS level_thirteen',
                $this->schema.'.talents.level_sixteen AS level_sixteen',
                $this->schema.'.talents.level_twenty AS level_twenty',
            ])
            ->where($this->schema.'.replay.series', $this->series)
            ->when($this->region, function ($query) {
                return $query->where($this->schema.'.replay.region', $this->region);
            })
            ->when($this->tournament, function ($query) {
                return $query->where($this->schema.'.replay.tournament', $this->tournament);
            })
            ->when($this->season, function ($query) {
                return $query->where($this->schema.'.replay.season', $this->season);
            })
            ->where('hero', $hero)
            // ->toSql();
            ->get();
        $talentData = HeroesDataTalent::all();
        $talentData = $talentData->keyBy('talent_id');

        $heroData = $this->globalDataService->getHeroes();
        $heroData = $heroData->keyBy('id');

        return [
            'talentData' => $this->getHeroTalentData($result, $talentData),
            'buildData' => $this->getHeroTalentBuildData($result, $heroData[$hero], $talentData),
        ];

    }

    private function getHeroTalentData($result, $talentData)
    {
        $returnData = [];
        $levelKeys = ['level_one', 'level_four', 'level_seven', 'level_ten', 'level_thirteen', 'level_sixteen', 'level_twenty'];

        $resultCollection = collect($result);

        $resultCollection->each(function ($data) use (&$returnData, $levelKeys, $talentData) {
            foreach ($levelKeys as $levelKey) {
                if ($data->$levelKey == 0 || ! $talentData->has($data->$levelKey)) {
                    continue;
                }

                $key = $data->$levelKey;

                if (! isset($returnData[$key])) {
                    $returnData[$key] = ['wins' => 0, 'losses' => 0];
                }

                $returnData[$key][$data->winner == 1 ? 'wins' : 'losses']++;
                $returnData[$key]['talent'] = $talentData[$data->$levelKey];
            }
        });

        $formattedData = [];

        $levelTotals = [];

        foreach ($returnData as $data) {
            if (! array_key_exists($data['talent']['level'], $levelTotals)) {
                $levelTotals[$data['talent']['level']] = 0;
            }
            $levelTotals[$data['talent']['level']] += $data['wins'] + $data['losses'];
        }

        foreach ($returnData as $data) {
            $level = $data['talent']['level'];
            $sort = ($data['talent']['sort'] - 1);

            if (! array_key_exists($level, $formattedData)) {
                $formattedData[$level] = [];
            }

            if (! array_key_exists($sort, $formattedData[$level])) {
                $formattedData[$level][$sort] = [];
            }

            $formattedData[$level][$sort] = [
                'win_rate' => ($data['wins'] + $data['losses']) > 0 ? round(($data['wins'] / ($data['wins'] + $data['losses'])) * 100, 2) : 0,
                'wins' => $data['wins'],
                'losses' => $data['losses'],
                'sort' => $data['talent']['sort'],
                'popularity' => round((($data['losses'] + $data['wins']) / $levelTotals[$data['talent']['level']]) * 100, 2),
                'games_played' => $data['wins'] + $data['losses'],
                'talentInfo' => $data['talent'],
            ];

        }

        return $formattedData;
    }

    private function getHeroTalentBuildData($result, $hero, $talentData)
    {
        $returnData = [];

        foreach ($result as $replay) {
            $level_one = $replay->level_one;
            $level_four = $replay->level_four;
            $level_seven = $replay->level_seven;
            $level_ten = $replay->level_ten;
            $level_thirteen = $replay->level_thirteen;
            $level_sixteen = $replay->level_sixteen;
            $level_twenty = $replay->level_twenty;

            if ($level_one == 0 || $level_four == 0 || $level_seven == 0 || $level_ten == 0 || $level_thirteen == 0 || $level_sixteen == 0 || $level_twenty == 0) {
                continue;
            } elseif (! $talentData->has($level_one) || ! $talentData->has($level_four) || ! $talentData->has($level_seven) || ! $talentData->has($level_ten) || ! $talentData->has($level_thirteen) || ! $talentData->has($level_sixteen) || ! $talentData->has($level_twenty)) {
                continue;
            }
            $key = $level_one.'|'.$level_four.'|'.$level_seven.'|'.$level_ten.'|'.$level_thirteen.'|'.$level_sixteen.'|'.$level_twenty;
            if (! array_key_exists($key, $returnData)) {
                $returnData[$key] = [];
                $returnData[$key]['wins'] = 0;
                $returnData[$key]['losses'] = 0;
                $returnData[$key]['games_played'] = 0;

                $returnData[$key]['level_one'] = $replay->level_one;
                $returnData[$key]['level_four'] = $replay->level_four;
                $returnData[$key]['level_seven'] = $replay->level_seven;
                $returnData[$key]['level_ten'] = $replay->level_ten;
                $returnData[$key]['level_thirteen'] = $replay->level_thirteen;
                $returnData[$key]['level_sixteen'] = $replay->level_sixteen;
                $returnData[$key]['level_twenty'] = $replay->level_twenty;
            }

            if ($replay->winner == 1) {
                $returnData[$key]['wins']++;
            } else {
                $returnData[$key]['losses']++;
            }
            $returnData[$key]['games_played']++;

        }

        usort($returnData, function ($a, $b) {
            return $b['games_played'] - $a['games_played'];
        });

        $returnData = array_slice($returnData, 0, 7);

        foreach ($returnData as &$data) {
            foreach ($result as $replay) {
                $level_one = $replay->level_one;
                $level_four = $replay->level_four;
                $level_seven = $replay->level_seven;
                $level_ten = $replay->level_ten;
                $level_thirteen = $replay->level_thirteen;
                $level_sixteen = $replay->level_sixteen;
                $level_twenty = $replay->level_twenty;

                if ($data['level_one'] != $level_one || $data['level_four'] != $level_four || $data['level_seven'] != $level_seven || $data['level_ten'] != $level_ten || $level_twenty != 0) {
                    continue;
                }

                if ($replay->winner == 1) {
                    $data['wins']++;

                } else {
                    $data['losses']++;
                }
                $data['games_played']++;
            }
        }
        foreach ($returnData as &$data) {
            $data['level_one'] = $talentData[$data['level_one']];
            $data['level_four'] = $talentData[$data['level_four']];
            $data['level_seven'] = $talentData[$data['level_seven']];
            $data['level_ten'] = $talentData[$data['level_ten']];
            $data['level_thirteen'] = $talentData[$data['level_thirteen']];
            $data['level_sixteen'] = $talentData[$data['level_sixteen']];
            $data['level_twenty'] = $talentData[$data['level_twenty']];
            $data['win_rate'] = round(($data['wins'] / $data['games_played']) * 100, 2);
            $data['hero'] = $hero;
        }

        return $returnData;
    }

    /** A series' games, a page at a time, as the league pages' recent match rows; optionally one team's. */
    public function getTeamMatchHistoryData(Request $request)
    {
        $validationRules = [
            'esport' => 'required|in:Other',
            'series' => 'required|string',
            'team' => 'nullable|string',
            'season' => 'nullable|numeric',
            'pagination_page' => 'required|integer|min:1',
        ];

        $validator = Validator::make($request->all(), $validationRules);

        if ($validator->fails()) {
            return [
                'data' => [$request->all()],
                'status' => 'failure to validate inputs',
            ];
        }

        $this->esport = $request['esport'];
        $this->schema = 'heroesprofile_ml';
        $this->season = $request['season'];
        $this->series = $request['series'];
        $this->team_name = $request['team'];

        $results = DB::table($this->schema.'.replay')
            ->join($this->schema.'.player', $this->schema.'.player.replayID', '=', $this->schema.'.replay.replayID')
            ->leftJoin($this->schema.'.battletags', $this->schema.'.battletags.player_id', '=', $this->schema.'.player.battletag')
            ->leftJoin($this->schema.'.teams', $this->schema.'.teams.team_id', '=', $this->schema.'.player.team_id')
            ->select([
                $this->schema.'.replay.replayID',
                $this->schema.'.replay.game_date',
                $this->schema.'.replay.game_map',
                $this->schema.'.replay.game',
                $this->schema.'.replay.round',
                $this->schema.'.replay.team_0_name',
                $this->schema.'.replay.team_1_name',
                $this->schema.'.player.hero',
                $this->schema.'.player.team',
                $this->schema.'.player.winner',
                $this->schema.'.player.blizz_id',
                $this->schema.'.battletags.battletag AS battletag_name',
                $this->schema.'.teams.team_name AS side_team_name',
            ])
            ->where($this->schema.'.replay.series', $this->series)
            ->when($this->season, function ($query) {
                return $query->where($this->schema.'.replay.season', $this->season);
            })
            ->when($this->team_name, function ($query) {
                return $query->where(function ($query) {
                    $query->where($this->schema.'.replay.team_0_name', $this->team_name)
                        ->orWhere($this->schema.'.replay.team_1_name', $this->team_name);
                });
            })
            ->orderByDesc($this->schema.'.replay.game_date')
            ->orderBy($this->schema.'.replay.replayID')
            ->paginate(1000, ['*'], 'page', $request['pagination_page']);

        $heroData = $this->globalDataService->getHeroes()->keyBy('id');
        $maps = Map::all()->keyBy('map_id');

        // Other's pages show the series icon for every team
        $image = '/images/EsportOther/'.(Series::where('name', $this->series)->value('icon') ?? 'heroesprofilelogo.png');

        $matches = $results->groupBy('replayID')->map(function ($group) use ($heroData, $maps, $image) {
            $heroes = [];
            for ($i = 0; $i < 10; $i++) {
                $heroes[$i] = isset($group[$i], $group[$i]->hero, $heroData[$group[$i]->hero]) ? $heroData[$group[$i]->hero] : null;
            }

            // Keyed by the players' own side, as replay.team_0_name doesn't always sit on side 0
            $teams = [[], []];
            $sideNames = [null, null];
            $winner = null;
            foreach ($group as $row) {
                if (array_key_exists($row->team, $sideNames) && $sideNames[$row->team] === null && $row->side_team_name) {
                    $sideNames[$row->team] = $row->side_team_name;
                }
                if (isset($row->hero, $heroData[$row->hero]) && isset($teams[$row->team])) {
                    $teams[$row->team][] = [
                        'hero' => $heroData[$row->hero],
                        'battletag' => $row->battletag_name ? explode('#', $row->battletag_name)[0] : null,
                        'blizz_id' => $row->blizz_id,
                    ];
                }
                if ($row->winner == 1) {
                    $winner = (int) $row->team;
                }
            }

            return [
                'replayID' => $group[0]->replayID,
                'game_date' => $group[0]->game_date,
                'game_map' => $maps[$group[0]->game_map] ?? null,
                'game' => $group[0]->game,
                'round' => $group[0]->round,
                'team_0_name' => $group[0]->team_0_name,
                'team_1_name' => $group[0]->team_1_name,
                'heroes' => $heroes,
                'teams' => $teams,
                'team_images' => [$image, $image],
                'side_names' => $sideNames,
                'winner' => $winner,
            ];
        })->values()->all();

        return [
            'data' => $matches,
            'pagination' => [
                'current_page' => $results->currentPage(),
                'per_page' => $results->perPage(),
                'total' => $results->total(),
                'last_page' => $results->lastPage(),
            ],
        ];
    }

    public function getDataSinglePlayerMatchHistory(Request $request)
    {
        // return response()->json($request->all());

        $validationRules = [
            'esport' => 'required|in:Other',
            'series' => 'required|string',
            'team' => 'nullable|string',
            'battletag' => 'nullable|string',
            'blizz_id' => 'nullable|string',
            'season' => 'nullable|numeric',
        ];

        $validator = Validator::make($request->all(), $validationRules);

        if ($validator->fails()) {
            return [
                'data' => [$request->all()],
                'status' => 'failure to validate inputs',
            ];
        }

        $this->esport = $request['esport'];
        $this->series = $request['series'];
        $this->schema = 'heroesprofile_ml';

        $this->blizz_id = $request['blizz_id'];
        $this->battletag = $request['battletag'];

        $this->season = $request['season'];

        $pagination_page = $request['pagination_page'];
        $perPage = 10000;

        $result = DB::table($this->schema.'.replay')
            ->join($this->schema.'.player', $this->schema.'.player.replayID', '=', $this->schema.'.replay.replayID')
            ->join($this->schema.'.talents', function ($join) {
                $join->on($this->schema.'.talents.replayID', '=', $this->schema.'.replay.replayID')
                    ->on($this->schema.'.talents.battletag', '=', $this->schema.'.player.battletag');
            })
            ->join('heroes', 'heroes.id', '=', 'player.hero')
            ->select([
                'replay.replayID AS replayID',
                'replay.game_date as game_date',
                'replay.game_map AS game_map',
                'player.winner AS winner',
                'player.hero AS hero',
                'heroes.new_role as role',
                'talents.level_one AS level_one',
                'talents.level_four AS level_four',
                'talents.level_seven AS level_seven',
                'talents.level_ten AS level_ten',
                'talents.level_thirteen AS level_thirteen',
                'talents.level_sixteen AS level_sixteen',
                'talents.level_twenty AS level_twenty',
            ])
            ->where('blizz_id', $this->blizz_id)
            ->when(! is_null($this->season), function ($query) {
                $seasonDate = SeasonDate::find($this->season);
                if ($seasonDate) {
                    return $query->where($this->schema.'.replay.game_date', '>=', $seasonDate->start_date)
                        ->where($this->schema.'.replay.game_date', '<', $seasonDate->end_date);
                }

                return $query;
            })
            ->orderByDesc($this->schema.'.replay.game_date')
            ->paginate($perPage, ['*'], 'page', $pagination_page);

        $heroData = $this->globalDataService->getHeroes();
        $heroData = $heroData->keyBy('id');

        $talentData = HeroesDataTalent::all();
        $talentData = $talentData->keyBy('talent_id');

        $maps = Map::all();
        $maps = $maps->keyBy('map_id');

        $modifiedResult = $result->map(function ($item) use ($heroData, $talentData, $maps) {
            $item->hero_id = $item->hero;
            $item->hero = $heroData[$item->hero];

            $item->game_map = isset($maps[$item->game_map]) ? $maps[$item->game_map]['name'] : 'Unknown Map';

            if ($item->level_one) {
                if ($item->level_one != 0) {
                    $item->level_one = $talentData->has($item->level_one) ? $talentData[$item->level_one] : null;
                }
            }

            if ($item->level_four) {
                if ($item->level_four != 0) {
                    $item->level_four = $talentData->has($item->level_four) ? $talentData[$item->level_four] : null;
                }
            }

            if ($item->level_seven) {
                if ($item->level_seven != 0) {
                    $item->level_seven = $talentData->has($item->level_seven) ? $talentData[$item->level_seven] : null;
                }
            }

            if ($item->level_ten) {
                if ($item->level_ten != 0) {
                    $item->level_ten = $talentData->has($item->level_ten) ? $talentData[$item->level_ten] : null;
                }
            }

            if ($item->level_thirteen) {
                if ($item->level_thirteen != 0) {
                    $item->level_thirteen = $talentData->has($item->level_thirteen) ? $talentData[$item->level_thirteen] : null;
                }
            }

            if ($item->level_sixteen) {
                if ($item->level_sixteen != 0) {
                    $item->level_sixteen = $talentData->has($item->level_sixteen) ? $talentData[$item->level_sixteen] : null;
                }
            }

            if ($item->level_twenty) {
                if ($item->level_twenty != 0) {
                    $item->level_twenty = $talentData->has($item->level_twenty) ? $talentData[$item->level_twenty] : null;
                }
            }

            $item->winner = $item->winner == 1 ? 'True' : 'False';

            return $item;
        });

        return $result;
    }
}
