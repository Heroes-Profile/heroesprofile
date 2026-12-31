<?php

namespace App\Http\Controllers\V2\Player;

use App\Http\Controllers\Controller;
use App\Models\BattletagNotAllowedDownloadReplay;
use App\Models\GameType;
use App\Models\Hero;
use App\Models\Map;
use App\Rules\DateInputValidation;
use App\Rules\GameMapInputValidation;
use App\Rules\GameTypeInputValidation;
use App\Rules\HeroInputByIDValidation;
use App\Rules\RoleInputValidation;
use App\Rules\SeasonInputValidation;
use App\Support\AnalyticalDb;
use App\Support\AnalyticalDbPlayerFilters;
use App\Support\GameLength;
use App\Support\MmrStatus;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class PlayerMatchHistory extends Controller
{
    /**
     * Every stat column on `scores`.
     *
     * The join was commented out here for a long time, so match history carried
     * no stat line at all. The public API's `players/matches` replaces the old
     * `/Player/Replays`, which did return these — without them a caller has to
     * fetch each match separately to get a stat it used to receive in bulk.
     *
     * The site's own match history does not render them yet.
     */
    private const SCORE_COLUMNS = [
        'level', 'kills', 'assists', 'takedowns', 'deaths', 'highest_kill_streak',
        'hero_damage', 'siege_damage', 'structure_damage', 'minion_damage',
        'creep_damage', 'summon_damage', 'time_cc_enemy_heroes', 'healing',
        'self_healing', 'damage_taken', 'experience_contribution', 'town_kills',
        'time_spent_dead', 'merc_camp_captures', 'watch_tower_captures',
        'meta_experience', 'match_award', 'protection_allies', 'silencing_enemies',
        'rooting_enemies', 'stunning_enemies', 'clutch_heals', 'escapes',
        'vengeance', 'outnumbered_deaths', 'teamfight_escapes', 'teamfight_healing',
        'teamfight_damage_taken', 'teamfight_hero_damage', 'multikill',
        'physical_damage', 'spell_damage', 'regen_globes', 'first_to_ten',
        'time_on_fire',
    ];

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

        $showcustomgames = $this->globalDataService->showcustomgames($battletag, $blizz_id, $region);
        $gametypedefault = $this->globalDataService->getPlayerGameTypeDefault();

        return view('Player.matchHistory')->with([
            'bladeGlobals' => $this->globalDataService->getBladeGlobals(),
            'playerloadsetting' => $this->globalDataService->getPlayerLoadSettings(),
            'playermatchtablestyle' => $this->globalDataService->getPlayerMatchStyle(),
            'battletag' => $battletag,
            'blizz_id' => $blizz_id,
            'region' => $region,
            'filters' => $this->globalDataService->getFilterData(),
            'gametypedefault' => $gametypedefault,
            'patreon' => $this->globalDataService->checkIfSiteFlair($blizz_id, $region),
            'showcustomgames' => $showcustomgames,
            'urlparameters' => $request->query(),
            'analyticsCutover' => config('analytics.cutover'),
            'replayDownloadBlocked' => Auth::check() && BattletagNotAllowedDownloadReplay::where('battletag', Auth::user()->battletag)->exists(),
        ]);
    }

    public function showLatest(Request $request, $battletag, $blizz_id, $region)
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

        $replayID = $this->latestReplayID((int) $blizz_id, (int) $region);
        if ($replayID) {
            return \Redirect::to('/Match/Single/'.$replayID);
        } else {
            return;
        }
    }

    /** The same match's ID, for the dashboard's Single Match page */
    public function getLatest(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'battletag' => 'required|string',
            'blizz_id' => 'required|integer',
            'region' => 'required|integer',
        ]);
        if ($validator->fails()) {
            return response()->json(['status' => 'failure to validate inputs'], 422);
        }

        return ['replayID' => $this->latestReplayID((int) $request['blizz_id'], (int) $request['region'])];
    }

    private function latestReplayID(int $blizz_id, int $region): ?int
    {
        // Custom game pages are for opted-in participants only
        $latest = AnalyticalDb::rows('SELECT replay_id AS replayID FROM hp.games WHERE '
            .AnalyticalDbPlayerFilters::where($blizz_id, $region, null).' ORDER BY game_date DESC LIMIT 1')->first();

        return $latest ? (int) $latest->replayID : null;
    }

    public function getData(Request $request)
    {
        // One hero or role, or several
        foreach (['role', 'hero'] as $field) {
            if (! is_null($request[$field]) && ! is_array($request[$field])) {
                $request->merge([$field => [$request[$field]]]);
            }
        }

        $validationRules = [
            'battletag' => 'required|string',
            'blizz_id' => 'required|integer',
            'region' => 'required|integer',
            'game_type' => ['required', new GameTypeInputValidation],
            'role' => 'sometimes|nullable|array',
            'role.*' => [new RoleInputValidation],
            'hero' => 'sometimes|nullable|array',
            'hero.*' => [new HeroInputByIDValidation],
            'game_map' => ['sometimes', 'nullable', new GameMapInputValidation],
            'season' => ['sometimes', 'nullable', new SeasonInputValidation],
            'start_date' => ['sometimes', 'nullable', new DateInputValidation],
            'end_date' => ['sometimes', 'nullable', new DateInputValidation],
            'stack_size' => ['sometimes', 'nullable', 'string', 'in:All,Solo,Duo,3 Players,4 Players,5 Players'],
            'result' => 'sometimes|nullable|in:win,loss',
            'pagination_page' => 'required|integer|min:1',
            'ff_blizzid' => 'sometimes|nullable|integer',
            'ff_region' => 'sometimes|nullable|integer',
            'links' => 'sometimes|array',
            'links.path' => 'required_with:links|string',
            'links.query' => 'sometimes|array',
        ];

        $validator = Validator::make($request->all(), $validationRules);

        if ($validator->fails()) {
            return [
                'data' => $request->all(),
                'errors' => $validator->errors()->all(),
                'status' => 'failure to validate inputs',
            ];
        }

        $ff_blizzid = $request['ff_blizzid'] ?? null;
        $ff_region = $request['ff_region'] ?? null;

        // Filtering by a second account reveals which games they were in, so they are
        // held to the same privacy rule as the player.
        if ($ff_blizzid && $ff_region
            && $this->globalDataService->isHiddenFrom($ff_blizzid, $ff_region, Auth::user())) {
            return response()->json(['status' => 'private'], 403);
        }

        return response()->json($this->analyticalDbPageData($request));
    }

    /** One page of the player's games from analyticaldb's hp.games, newest first */
    private function analyticalDbPageData(Request $request): array
    {
        $perPage = 100;
        $page = (int) $request['pagination_page'];
        $where = $this->analyticalDbWhere($request);

        $total = (int) AnalyticalDb::rows('SELECT count() AS total FROM hp.games WHERE '.$where)->first()->total;

        $rows = $total === 0 ? collect() : AnalyticalDb::rows('SELECT replay_id AS replayID, game_type, toString(game_date) AS game_date,
                game_map, mmr_status AS mmr_ran, winner, hero, player_conservative_rating, player_change, hero_conservative_rating,
                hero_change, role_conservative_rating, role_change, map_conservative_rating, map_change, role,
                level_one, level_four, level_seven, level_ten, level_thirteen, level_sixteen, level_twenty, '
            .implode(', ', self::SCORE_COLUMNS).'
            FROM hp.games WHERE '.$where.' ORDER BY game_date DESC, replay_id DESC LIMIT '.$perPage.' OFFSET '.(($page - 1) * $perPage));

        return $this->formatPage($request, new LengthAwarePaginator($rows, $total, $perPage, $page, ['pageName' => 'page']));
    }

    /** listFilters on hp.games */
    private function analyticalDbWhere(Request $request): string
    {
        $parts = [AnalyticalDbPlayerFilters::where((int) $request['blizz_id'], (int) $request['region'],
            GameType::whereIn('short_name', (array) $request['game_type'])->pluck('type_id')->all(),
            $request['season'], $request['start_date'], $request['end_date'])];

        if ($request['game_map']) {
            $parts[] = 'game_map IN ('.AnalyticalDb::ints(Map::whereIn('name', $request['game_map'])->pluck('map_id')->all()).')';
        }
        if ($request['role']) {
            $roles = Hero::whereIn('new_role', (array) $request['role'])->distinct()->pluck('new_role');
            $parts[] = 'role IN ('.$roles->map(fn ($role) => "'".addslashes($role)."'")->implode(', ').')';
        }
        if ($request['hero']) {
            $parts[] = 'hero IN ('.AnalyticalDb::ints($request['hero']).')';
        }
        $stackSize = match ($request['stack_size'] ?? null) {
            'Solo' => '0, 1',
            'Duo' => '2',
            '3 Players' => '3',
            '4 Players' => '4',
            '5 Players' => '5',
            default => null,
        };
        if ($stackSize !== null) {
            $parts[] = "stack_size IN ({$stackSize})";
        }
        $winner = match ($request['result'] ?? null) {
            'win' => 1,
            'loss' => 0,
            default => null,
        };
        if ($winner !== null) {
            $parts[] = "winner = {$winner}";
        }
        if ($request['ff_blizzid'] && $request['ff_region']) {
            $ffBlizzId = (int) $request['ff_blizzid'];
            $ffRegion = (int) $request['ff_region'];
            $parts[] = "region = {$ffRegion} AND replay_id IN (SELECT replay_id FROM hp.games WHERE blizz_id = {$ffBlizzId} AND region = {$ffRegion})";
        }

        return implode(' AND ', $parts);
    }

    /** A page of rows as the match history table reads it */
    private function formatPage(Request $request, LengthAwarePaginator $result): array
    {
        $heroData = $this->globalDataService->getHeroes();
        $heroData = $heroData->keyBy('id');

        $talentData = $this->globalDataService->getAllTalentsKeyed();

        $maps = $this->globalDataService->getAllMapsKeyed();

        $modifiedResult = $result->map(function ($item) use ($heroData, $talentData, $maps) {
            $item->hero_id = $item->hero;
            $item->hero = $heroData[$item->hero];

            $item->game_type_id = $item->game_type;
            $item->game_type = $this->globalDataService->getGameTypeIDtoString()[$item->game_type];

            $item->game_map = $maps[$item->game_map];

            // Null until the game is rated; map MMR stays null for brawls
            foreach (['player', 'hero', 'role', 'map'] as $type) {
                $rating = $item->{"{$type}_conservative_rating"};
                $item->{"{$type}_mmr"} = $rating === null ? null : round(1800 + (40 * $rating));
                $item->{"{$type}_change"} = $rating === null ? null : $item->{"{$type}_change"};
            }
            $item->mmr_status = MmrStatus::of($item->mmr_ran);
            unset($item->mmr_ran);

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

            $item->winner = $item->winner;

            return $item;
        });

        // Built in the worker, where the current URL is the worker's own. The public
        // API passes its path and the caller's filters so its page links keep them.
        if ($request['links']) {
            $result->setPageName('pagination_page');
            $result->withPath($request['links']['path'])->appends($request['links']['query'] ?? []);
        } else {
            $result->withPath(url('/api/v2/player/match/history'));
        }

        return $result->toArray();
    }

    /**
     * Both teams, game length and whether the replay can still be downloaded, for the
     * matches on one page. Kept out of the shared page cache because hidden players
     * depend on the viewer and replay files expire.
     */
    public function getMatchDetails(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'blizz_id' => 'required|integer',
            'region' => 'required|integer',
            'replayIDs' => 'required|array|max:100',
            'replayIDs.*' => 'integer',
        ]);

        if ($validator->fails()) {
            return [
                'data' => $request->all(),
                'errors' => $validator->errors()->all(),
                'status' => 'failure to validate inputs',
            ];
        }

        $blizz_id = $request['blizz_id'];
        $region = $request['region'];
        $showCustomGames = $this->globalDataService->showcustomgames(null, $blizz_id, $region);

        // Only games this player was in
        $replays = AnalyticalDb::rows('SELECT replay_id AS replayID, game_type, game_length, toString(date_added) AS date_added, team
            FROM hp.games WHERE replay_id IN ('.AnalyticalDb::ints($request['replayIDs']).') AND blizz_id = '.(int) $blizz_id
            .' AND region = '.(int) $region.($showCustomGames ? '' : ' AND game_type != 0'))->keyBy('replayID');

        $playerRows = $replays->isEmpty() ? collect() : AnalyticalDb::rows('SELECT replay_id AS replayID, blizz_id, hero, team, party,
                hero_level, mastery_taunt, player_conservative_rating, battletag AS player_id
            FROM hp.games WHERE replay_id IN ('.AnalyticalDb::ints($replays->keys()->all()).') ORDER BY replay_id, battletag, hero');
        $battletags = DB::table('battletags')->whereIn('player_id', $playerRows->pluck('player_id')->unique()->all())
            ->get(['player_id', 'battletag', 'account_level'])->keyBy('player_id');
        // The MySQL query joined battletags: a player without a battletags row wasn't listed
        $players = $playerRows->filter(fn ($player) => isset($battletags[$player->player_id]))->map(function ($player) use ($battletags) {
            $row = $player->toArray();
            $row['battletag'] = $battletags[$player->player_id]->battletag;
            $row['account_level'] = $battletags[$player->player_id]->account_level;
            unset($row['player_id']);

            return (object) $row;
        })->groupBy('replayID');

        $heroData = $this->globalDataService->getHeroes()->keyBy('id');

        return $replays->map(fn ($replay) => [
            'game_length' => GameLength::played($replay->game_length, $replay->game_type),
            'downloadable' => $this->globalDataService->replayFileIsRetained($replay->date_added),
            'players' => $this->globalDataService->formatMatchPlayers(
                ($players[$replay->replayID] ?? collect())->map(fn ($player) => (array) $player)->all(),
                $blizz_id,
                $region,
                $heroData
            ),
        ]);
    }
}
