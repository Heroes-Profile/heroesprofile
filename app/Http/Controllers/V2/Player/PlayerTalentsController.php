<?php

namespace App\Http\Controllers\V2\Player;

use App\Http\Controllers\Controller;
use App\Models\GameType;
use App\Models\Map;
use App\Rules\DateInputValidation;
use App\Rules\GameMapInputValidation;
use App\Rules\GameTypeInputValidation;
use App\Rules\HeroInputValidation;
use App\Rules\SeasonInputValidation;
use App\Support\AnalyticalDb;
use App\Support\AnalyticalDbPlayerFilters;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class PlayerTalentsController extends Controller
{
    private const LEVELS = ['level_one' => 1, 'level_four' => 4, 'level_seven' => 7, 'level_ten' => 10, 'level_thirteen' => 13, 'level_sixteen' => 16, 'level_twenty' => 20];

    // The game types the hero picker's build list has a column for, as on /Global/Talents
    private const BUILDS_ALL_GAME_TYPES = ['qm', 'sl', 'ar'];

    public function show(Request $request, $battletag, $blizz_id, $region)
    {
        $validationRules = [
            'battletag' => 'required|string',
            'blizz_id' => 'required|integer',
            'region' => 'required|integer',
        ];

        if (request()->has('hero')) {
            $validationRules['hero'] = ['sometimes', 'nullable', new HeroInputValidation];
        }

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

        $userinput = $this->globalDataService->getHeroModel($request['hero']);

        return view('Player.talentData')->with([
            'bladeGlobals' => $this->globalDataService->getBladeGlobals(),
            'playerloadsetting' => $this->globalDataService->getPlayerLoadSettings(),

            'userinput' => $userinput,
            'battletag' => $battletag,
            'blizz_id' => $blizz_id,
            'region' => $region,
            'filters' => $this->globalDataService->getFilterData(),
            'talentimages' => $this->globalDataService->getPreloadTalentImageUrls(),
            'patreon' => $this->globalDataService->checkIfSiteFlair($blizz_id, $region),
            'heroes' => $this->globalDataService->getHeroes(),
            'gametypedefault' => $this->globalDataService->getPlayerGameTypeDefault(),
        ]);
    }

    public function getPlayerTalentData(Request $request)
    {
        // return response()->json($request->all());

        $validationRules = [
            'battletag' => 'required|string',
            'blizz_id' => 'required|integer',
            'region' => 'required|integer',
            'game_type' => ['required', new GameTypeInputValidation],
            'hero' => ['required', new HeroInputValidation],
            'season' => ['sometimes', 'nullable', new SeasonInputValidation],
            'game_map' => ['sometimes', 'nullable', new GameMapInputValidation],
            'start_date' => ['sometimes', 'nullable', new DateInputValidation],
            'end_date' => ['sometimes', 'nullable', new DateInputValidation],
        ];

        $validator = Validator::make($request->all(), $validationRules);

        if ($validator->fails()) {
            return [
                'data' => $request->all(),
                'errors' => $validator->errors()->all(),
                'status' => 'failure to validate inputs',
            ];
        }

        $blizz_id = (int) $request['blizz_id'];
        $region = (int) $request['region'];
        $gameType = GameType::whereIn('short_name', (array) $request['game_type'])->pluck('type_id')->toArray();
        $hero = $this->globalDataService->getHeroes()->keyBy('name')[$request['hero']]->id;
        $season = $request['season'];
        $game_map = $request['game_map'] ? Map::whereIn('name', $request['game_map'])->pluck('map_id')->toArray() : null;
        $startDate = $request['start_date'];
        $endDate = $request['end_date'];

        $state = $this->addTalentCounts(null, $this->analyticalDbTalentRows(
            AnalyticalDbPlayerFilters::where($blizz_id, $region, $gameType, $season, $startDate, $endDate)
            .' AND hero = '.(int) $hero
            .(is_null($game_map) ? '' : ' AND game_map IN ('.AnalyticalDb::ints($game_map).')')
        ));

        $talentData = $this->globalDataService->getAllTalentsKeyed();

        $heroData = $this->globalDataService->getHeroes();
        $heroData = $heroData->keyBy('id');

        return [
            'talentData' => $this->getHeroTalentData($state['talents'], $talentData),
            'buildData' => $this->playerTalentBuilds($state['builds'], $heroData[$hero], $talentData),
        ];
    }

    /**
     * talentRows from analyticaldb's hp.games, as one row per game type and set of talents with its games and wins.
     * Oldest replay first, so the counts fill in the order the per-game rows did.
     */
    private function analyticalDbTalentRows(string $where)
    {
        return AnalyticalDb::rows('SELECT game_type, '.implode(', ', array_keys(self::LEVELS)).', count() AS games, countIf(winner = 1) AS wins
            FROM hp.games WHERE '.$where.' AND has_talents = 1
            GROUP BY game_type, '.implode(', ', array_keys(self::LEVELS)).'
            ORDER BY min(replay_id)');
    }

    /**
     * Adds games to the Talents tables state: talents ['level|talent'] => [games, wins], builds ['t1|...|t20'] => [games, wins].
     * Talents are checked against the game data on read, so a talent added to it later shows up.
     */
    private function addTalentCounts(?array $state, $rows): array
    {
        $state ??= ['talents' => [], 'builds' => []];

        foreach ($rows as $row) {
            // A grouped row (analyticalDbTalentRows) counts its games; a per-game row counts one
            $games = (int) ($row->games ?? 1);
            $won = isset($row->wins) ? (int) $row->wins : ($row->winner == 1 ? 1 : 0);
            $talents = [];

            foreach (self::LEVELS as $levelKey => $level) {
                $talentId = (int) $row->$levelKey;

                if ($talentId === 0) {
                    continue;
                }

                $talents[] = $talentId;
                $count = &$state['talents'][$level.'|'.$talentId];
                $count ??= [0, 0];
                $count[0] += $games;
                $count[1] += $won;
                unset($count);
            }

            if (count($talents) === count(self::LEVELS)) {
                $count = &$state['builds'][implode('|', $talents)];
                $count ??= [0, 0];
                $count[0] += $games;
                $count[1] += $won;
                unset($count);
            }
        }

        return $state;
    }

    /** A talent no longer in the game, picked at a tier it's no longer on, or with no game data (no title or description). */
    private function isOldTalent($talent, int $level): bool
    {
        return ($talent['status'] ?? null) === 'removed'
            || empty($talent['title']) || empty($talent['description'])
            || ($talent['level'] != 0 && $talent['level'] != $level);
    }

    /**
     * The player's most played builds, as talentBuilds() gives them: up to 7 with only current talents, then up to 7
     * with an old one, flagged outdated, their old talents marked removed. The page hides the outdated ones unless asked,
     * and lists them after the current ones, so an old build is never the top one.
     */
    private function playerTalentBuilds(array $buildCounts, $hero, $talentData): array
    {
        $levels = self::LEVELS;
        $builds = [];

        foreach ($buildCounts as $key => [$games, $wins]) {
            $talents = array_combine(array_keys($levels), explode('|', $key));

            if (collect($talents)->contains(fn ($talentId) => ! $talentData->has($talentId))) {
                continue;
            }

            $builds[] = ['wins' => $wins, 'losses' => $games - $wins, 'games_played' => $games, 'talents' => $talents];
        }

        usort($builds, fn ($a, $b) => $b['games_played'] - $a['games_played']);

        $current = [];
        $outdated = [];

        foreach ($builds as $build) {
            $data = ['wins' => $build['wins'], 'losses' => $build['losses'], 'games_played' => $build['games_played'], 'outdated' => false];

            foreach ($build['talents'] as $levelKey => $talentId) {
                $talent = $talentData[$talentId];
                if ($this->isOldTalent($talent, $levels[$levelKey])) {
                    $talent = array_merge($talent->toArray(), ['status' => 'removed']);
                    $data['outdated'] = true;
                }
                $data[$levelKey] = $talent;
            }

            $data['win_rate'] = round(($build['wins'] / $build['games_played']) * 100, 2);
            $data['hero'] = $hero;

            if ($data['outdated']) {
                if (count($outdated) < 7) {
                    $outdated[] = $data;
                }
            } elseif (count($current) < 7) {
                $current[] = $data;
            }

            if (count($current) >= 7 && count($outdated) >= 7) {
                break;
            }
        }

        return array_merge($current, $outdated);
    }

    private function getHeroTalentData(array $talentCounts, $talentData)
    {
        $returnData = [];

        // Tier from the replay slot, so a talent that moved tiers counts under each
        foreach ($talentCounts as $key => [$games, $wins]) {
            [$level, $talentId] = array_map('intval', explode('|', $key));

            if (! $talentData->has($talentId)) {
                continue;
            }

            $returnData[] = ['wins' => $wins, 'losses' => $games - $wins, 'level' => $level, 'talent' => $talentData[$talentId]];
        }

        $formattedData = [];
        $levelTotals = [];

        foreach ($returnData as $data) {
            $levelTotals[$data['level']] = ($levelTotals[$data['level']] ?? 0) + $data['wins'] + $data['losses'];
        }

        foreach ($returnData as $data) {
            $level = $data['level'];
            $talent = $data['talent'];

            if ($this->isOldTalent($talent, $level)) {
                $talent = array_merge($talent->toArray(), ['status' => 'removed']);
            }

            $formattedData[$level][] = [
                'win_rate' => ($data['wins'] + $data['losses']) > 0 ? round(($data['wins'] / ($data['wins'] + $data['losses'])) * 100, 2) : 0,
                'wins' => $data['wins'],
                'losses' => $data['losses'],
                'sort' => $data['talent']['sort'],
                'level' => $level,
                'popularity' => round((($data['losses'] + $data['wins']) / $levelTotals[$level]) * 100, 2),
                'games_played' => $data['wins'] + $data['losses'],
                'talentInfo' => $talent,
            ];
        }

        return $formattedData;
    }

    /**
     * Ids of the heroes the player has QM, SL or ARAM games on, all time or in the given season, with every one's
     * builds from one query. The page only asks per hero for heroes missing from builds, so it asks for none.
     */
    public function getPlayerTalentBuildHeroes(Request $request)
    {
        $validator = Validator::make($request->all(), $this->buildsValidationRules());

        if ($validator->fails()) {
            return [
                'data' => $request->all(),
                'errors' => $validator->errors()->all(),
                'status' => 'failure to validate inputs',
            ];
        }

        $season = $request['season'];

        $where = AnalyticalDbPlayerFilters::where((int) $request['blizz_id'], (int) $request['region'], $this->buildsGameTypes()->keys()->all(), $season);
        $heroIds = AnalyticalDb::rows("SELECT DISTINCT hero FROM hp.games WHERE $where ORDER BY hero")
            ->pluck('hero')
            ->values();

        $levels = implode(', ', array_keys(self::LEVELS));
        $rows = AnalyticalDb::rows("SELECT hero, game_type, $levels, count() AS games, countIf(winner = 1) AS wins
            FROM hp.games WHERE $where AND has_talents = 1 GROUP BY hero, game_type, $levels")->groupBy('hero');

        // A hero with no complete build is an empty entry, so the page doesn't ask for it again
        $heroes = $this->globalDataService->getHeroes()->keyBy('id');
        $builds = [];
        foreach ($heroIds as $heroId) {
            if ($heroes->has($heroId)) {
                $builds[$heroes[$heroId]->name] = $this->topBuilds($this->addBuildCounts([], $rows->get($heroId, collect())), $heroes[$heroId]) ?: new \stdClass;
            }
        }

        return [
            'heroes' => $heroIds,
            'builds' => $builds ?: new \stdClass,
        ];
    }

    /**
     * One hero's most played build per game type, for the Talents hero picker.
     *
     * The cache keeps every build's [games, wins] rather than the answer, so a new game
     * only adds its replays to the counts instead of rescanning the hero. Uploaded
     * replays never change, so counted games never need recounting.
     */
    public function getPlayerTalentBuildHero(Request $request)
    {
        $validator = Validator::make($request->all(), $this->buildsValidationRules() + [
            'hero' => ['required', new HeroInputValidation],
        ]);

        if ($validator->fails()) {
            return [
                'data' => $request->all(),
                'errors' => $validator->errors()->all(),
                'status' => 'failure to validate inputs',
            ];
        }

        $hero = $this->globalDataService->getHeroes()->keyBy('name')[$request['hero']];

        return response()->json($this->topBuilds($this->addBuildCounts([], $this->analyticalDbTalentRows(
            AnalyticalDbPlayerFilters::where((int) $request['blizz_id'], (int) $request['region'], $this->buildsGameTypes()->keys()->all(), $request['season'])
            .' AND hero = '.(int) $hero->id
        )), $hero));
    }

    private function buildsValidationRules(): array
    {
        return [
            'battletag' => 'required|string',
            'blizz_id' => 'required|integer',
            'region' => 'required|integer',
            'season' => ['sometimes', 'nullable', new SeasonInputValidation],
        ];
    }

    /** type_id => short name, for the game types the build list has a column for */
    private function buildsGameTypes()
    {
        return GameType::whereIn('short_name', self::BUILDS_ALL_GAME_TYPES)->pluck('short_name', 'type_id');
    }

    /**
     * Adds games to the counts: [game type]['t1|t4|t7|t10|t13|t16|t20'] => [games, wins].
     * Builds missing a talent are left out, as talentBuilds() does.
     */
    private function addBuildCounts(array $counts, $rows): array
    {
        $gameTypes = $this->buildsGameTypes();
        $levels = ['level_one', 'level_four', 'level_seven', 'level_ten', 'level_thirteen', 'level_sixteen', 'level_twenty'];

        foreach ($rows as $row) {
            $talents = array_map(fn ($level) => (int) $row->$level, $levels);

            if (in_array(0, $talents, true) || ! isset($gameTypes[$row->game_type])) {
                continue;
            }

            $build = &$counts[$gameTypes[$row->game_type]][implode('|', $talents)];
            $build ??= [0, 0];
            $build[0] += (int) ($row->games ?? 1);
            $build[1] += isset($row->wins) ? (int) $row->wins : ($row->winner == 1 ? 1 : 0);
            unset($build);
        }

        return $counts;
    }

    /** The hero's most played build per game type, shaped like talentBuilds() output for the page. */
    private function topBuilds(array $counts, $hero): array
    {
        $talentData = $this->globalDataService->getAllTalentsKeyed();
        $levels = ['level_one', 'level_four', 'level_seven', 'level_ten', 'level_thirteen', 'level_sixteen', 'level_twenty'];

        $returnData = [];

        foreach ($counts as $gameType => $builds) {
            $top = null;

            foreach ($builds as $key => [$games, $wins]) {
                $talents = explode('|', $key);

                if (collect($talents)->contains(fn ($talent) => ! $talentData->has($talent))) {
                    continue;
                }
                // Never an old build as the hero's top one
                if (collect($talents)->contains(fn ($talent, $index) => $this->isOldTalent($talentData[$talent], [1, 4, 7, 10, 13, 16, 20][$index]))) {
                    continue;
                }
                // Most games, then most wins, then the key, so ties always pick the same build
                if ($top === null || $games > $top[1] || ($games === $top[1] && ($wins > $top[2] || ($wins === $top[2] && strcmp($key, $top[0]) < 0)))) {
                    $top = [$key, $games, $wins, $talents];
                }
            }

            if ($top === null) {
                continue;
            }

            [, $games, $wins, $talents] = $top;
            $build = [
                'wins' => $wins,
                'losses' => $games - $wins,
                'games_played' => $games,
            ];
            foreach ($levels as $index => $level) {
                $build[$level] = $talentData[$talents[$index]];
            }
            $build['win_rate'] = round(($wins / $games) * 100, 2);
            $build['hero'] = $hero;

            $returnData[$gameType] = [$build];
        }

        return $returnData;
    }
}
