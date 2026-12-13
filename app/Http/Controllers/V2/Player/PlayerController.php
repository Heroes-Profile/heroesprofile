<?php

namespace App\Http\Controllers\V2\Player;

use App\Http\Controllers\Controller;
use App\Http\Controllers\V2\Player\Concerns\IncrementalPlayerCache;
use App\Models\BattlenetAccount;
use App\Models\Battletag;
use App\Models\BattletagNotAllowedDownloadReplay;
use App\Models\GameType;
use App\Models\MasterMMRDataAR;
use App\Models\MasterMMRDataHL;
use App\Models\MasterMMRDataQM;
use App\Models\MasterMMRDataSL;
use App\Models\MasterMMRDataTL;
use App\Models\MasterMMRDataUD;
use App\Models\Player;
use App\Models\PlayerStatsCache;
use App\Models\ProfilePage;
use App\Models\Replay;
use App\Rules\DateInputValidation;
use App\Rules\GameTypeInputValidation;
use App\Rules\SeasonInputValidation;
use App\Support\AnalyticalDb;
use App\Support\AnalyticalDbPlayerFilters;
use App\Support\GameLength;
use App\Support\GlobalCacheKey;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class PlayerController extends Controller
{
    use IncrementalPlayerCache;

    // Bump when the stored profile changes shape or maths: a new version is a new player_stats_cache row.
    // v1 used 1 to 4 for its player_stats_cache profiles.
    private const PROFILE_CACHE_VERSION = 5;

    private const CACHE_TTL_SECONDS = 1200;

    public function show(Request $request, $battletag, $blizz_id, $region)
    {
        $validationRules = [
            'battletag' => 'required|string',
            'blizz_id' => 'required|integer',
            'region' => 'required|integer',
        ];

        if (request()->has('season')) {
            $validationRules['season'] = ['sometimes', 'nullable', new SeasonInputValidation];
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

        $season = $request['season'];

        return view('Player.player')->with([
            'bladeGlobals' => $this->globalDataService->getBladeGlobals(),
            'playerloadsetting' => $this->globalDataService->getPlayerLoadSettings(),
            'battletag' => $battletag,
            'blizz_id' => $blizz_id,
            'region' => $region,
            'season' => $season,
            'gametypedefault' => $this->globalDataService->getPlayerGameTypeDefault(),

            'filters' => $this->globalDataService->getFilterData(),
            'patreon' => $this->globalDataService->checkIfSiteFlair($blizz_id, $region),
            // Download and Watch Replay on the recent matches, as on the single match page
            'replayViewerAllowed' => Auth::check(),
            'analyticsCutover' => config('analytics.cutover'),
            'replayDownloadBlocked' => Auth::check() && BattletagNotAllowedDownloadReplay::where('battletag', Auth::user()->battletag)->exists(),
        ]);
    }

    public function getPlayerData(Request $request)
    {

        // return response()->json($request->all());

        $validationRules = [
            'battletag' => 'required|string',
            'blizz_id' => 'required|integer',
            'region' => 'required|integer',
            'game_type' => ['sometimes', 'nullable', new GameTypeInputValidation],
            'season' => ['sometimes', 'nullable', new SeasonInputValidation],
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

        // The weekday breakdown is the owner's, unless they show it to everyone (Profile Settings). Set here, so a request
        // can't claim it, and carried to the async job, which has no viewer
        $isOwner = Auth::check()
            && Auth::user()->blizz_id == $request['blizz_id']
            && Auth::user()->region == $request['region'];
        $request->merge(['show_weekday' => $isOwner || $this->weekdayPublic($request['blizz_id'], $request['region'])]);

        return $this->executeAnalyticalDbPlayerData($request);
    }

    // The profile's owner turned on "Show my week day and time of day win rates" in Profile Settings
    private function weekdayPublic($blizzId, $region): bool
    {
        return BattlenetAccount::without(['patreonAccount', 'userSettings'])
            ->where('blizz_id', $blizzId)
            ->where('region', $region)
            ->whereHas('userSettings', fn ($query) => $query->where('setting', 'public_weekday')->where('value', 1))
            ->exists();
    }

    public function executePlayerData(Request $request)
    {
        $params = $this->profileParams($request);
        $store = $this->globalDataService->usesProductionCaching();

        $state = $this->buildState($store ? $params['hash'] : '', $params['blizz_id'], $params['region'],
            $this->profileFetch($params), $this->profileMerge($params), $store);

        // Plain arrays, as the async job stores them
        return json_decode(json_encode($this->profileResponse($request, $params, $state)), true);
    }

    /** The profile from analyticaldb's hp.games: one window over every game, no stored state */
    public function executeAnalyticalDbPlayerData(Request $request)
    {
        $params = $this->profileParams($request);
        $state = ($this->profileMerge($params))(null, $this->analyticalDbProfileWindow($params));

        return json_decode(json_encode($this->profileResponse($request, $params, $state, refreshRatings: false)), true);
    }

    /** profileFetch's window from hp.games, every game at once. Ratings are set at insert, so none are pending. */
    private function analyticalDbProfileWindow(array $params): ?array
    {
        // profileFetch joins scores and counts only games with a talents row
        $where = AnalyticalDbPlayerFilters::where($params['blizz_id'], $params['region'], $params['game_type'],
            $params['season'], $params['start_date'], $params['end_date']).' AND has_scores = 1 AND has_talents = 1';

        $totals = AnalyticalDb::rows('SELECT '.collect($this->analyticalDbProfileCounters())
            ->map(fn ($expression, $column) => "{$expression} AS {$column}")
            ->push('count() AS games', 'max(replay_id) AS latest_replayID')
            ->implode(', ').' FROM hp.games WHERE '.$where)->first();

        if (! $totals || (int) $totals->games === 0) {
            return null;
        }

        $matches = AnalyticalDb::rows('SELECT replay_id AS replayID, game_type, toString(game_date) AS game_date, game_map, winner, hero,
                player_conservative_rating, player_change, hero_conservative_rating, hero_change,
                role_conservative_rating, role_change, map_conservative_rating, map_change, team,
                toString(date_added) AS date_added, '.AnalyticalDbPlayerFilters::playedLength().' AS game_length, kills, deaths, assists,
                level_one, level_four, level_seven, level_ten, level_thirteen, level_sixteen, level_twenty
            FROM hp.games WHERE '.$where.' ORDER BY game_date DESC LIMIT 7');

        $matchRows = $matches->isEmpty() ? collect() : AnalyticalDb::rows('SELECT replay_id, blizz_id, hero, team, party, hero_level, mastery_taunt,
                player_conservative_rating, battletag FROM hp.games WHERE replay_id IN ('.AnalyticalDb::ints($matches->pluck('replayID')->all()).') ORDER BY replay_id, battletag, hero');
        $battletags = DB::table('battletags')->whereIn('player_id', $matchRows->pluck('battletag')->unique()->all())
            ->get(['player_id', 'battletag', 'account_level'])->keyBy('player_id');
        // Players without a battletags row are left out, as MySQL's join did
        $matchPlayers = $matchRows->filter(fn ($player) => $battletags->has($player->battletag))->groupBy('replay_id');

        $matches = $matches->map(function ($match) use ($matchPlayers, $battletags) {
            $match->players = ($matchPlayers[$match->replayID] ?? collect())->map(fn ($player) => [
                'battletag' => $battletags[$player->battletag]->battletag ?? null,
                'blizz_id' => $player->blizz_id,
                'hero' => $player->hero,
                'team' => $player->team,
                'party' => $player->party,
                'hero_level' => $player->hero_level,
                'mastery_taunt' => $player->mastery_taunt,
                'player_conservative_rating' => $player->player_conservative_rating,
                'account_level' => $battletags[$player->battletag]->account_level ?? null,
            ])->values();

            return $match;
        });

        // Bucket by UTC hour-of-week (0–167), Monday first, as WEEKDAY() * 24 + HOUR() in MySQL
        $weekdayData = AnalyticalDb::rows('SELECT (toDayOfWeek(game_date) - 1) * 24 + toHour(game_date) AS bucket,
                countIf(winner = 1) AS wins, countIf(winner = 0) AS losses FROM hp.games WHERE '.$where.' GROUP BY bucket')
            ->mapWithKeys(fn ($row) => [(int) $row->bucket => ['wins' => (int) $row->wins, 'losses' => (int) $row->losses]])
            ->toArray();

        return [
            'totals' => $totals->toArray(),
            'account_level' => Battletag::where('blizz_id', $params['blizz_id'])->where('region', $params['region'])->max('account_level'),
            'matches' => json_decode(json_encode($matches), true),
            'hero_data' => $this->analyticalDbWinLossBy($where, 'hero'),
            'map_data' => $this->analyticalDbWinLossBy($where, 'game_map'),
            'weekday_data' => $weekdayData,
        ];
    }

    /** profileCounters on hp.games; sums of only NULLs are 0, as COALESCE makes them in MySQL */
    private function analyticalDbProfileCounters(): array
    {
        $counters = [
            'wins' => 'countIf(winner = 1)',
            'losses' => 'countIf(winner = 0)',
            'kills' => 'ifNull(sum(kills), 0)',
            'deaths' => 'ifNull(sum(deaths), 0)',
            'takedowns' => 'ifNull(sum(takedowns), 0)',
            'first_to_ten_wins' => 'countIf(winner = 1 AND first_to_ten = 1)',
            'first_to_ten_losses' => 'countIf(winner = 0 AND first_to_ten = 1)',
            'second_to_ten_wins' => 'countIf(winner = 1 AND first_to_ten = 0)',
            'second_to_ten_losses' => 'countIf(winner = 0 AND first_to_ten = 0)',
            // 10355545 is the replayID where we started tracking mvp
            'mvp_games' => 'countIf(replay_id > 10355545)',
            'games_mvp' => "countIf(match_award = '1')",
            'time_on_fire_games' => 'countIf(time_on_fire IS NOT NULL)',
            'time_on_fire_total' => 'ifNull(sum(time_on_fire), 0)',
            'total_time_played' => 'sum('.AnalyticalDbPlayerFilters::playedLength().')',
        ];

        foreach (['bruiser' => 'Bruiser', 'support' => 'Support', 'ranged_assassin' => 'Ranged Assassin',
            'melee_assassin' => 'Melee Assassin', 'healer' => 'Healer', 'tank' => 'Tank'] as $key => $role) {
            $counters["{$key}_wins"] = "countIf(winner = 1 AND role = '{$role}')";
            $counters["{$key}_losses"] = "countIf(winner = 0 AND role = '{$role}')";
        }

        // Solo queue is stored as 0 or 1
        foreach (['one' => 'IN (0, 1)', 'two' => '= 2', 'three' => '= 3', 'four' => '= 4', 'five' => '= 5'] as $key => $condition) {
            $counters["stack_{$key}_wins"] = "countIf(winner = 1 AND stack_size {$condition})";
            $counters["stack_{$key}_losses"] = "countIf(winner = 0 AND stack_size {$condition})";
        }

        return $counters;
    }

    private function analyticalDbWinLossBy(string $where, string $column): array
    {
        return AnalyticalDb::rows("SELECT {$column} AS grouping_key, countIf(winner = 1) AS wins, countIf(winner = 0) AS losses,
                toString(max(game_date)) AS game_date FROM hp.games WHERE {$where} GROUP BY {$column}")
            ->mapWithKeys(fn ($row) => [$row->grouping_key => [
                'wins' => (int) $row->wins,
                'losses' => (int) $row->losses,
                'games_played' => (int) $row->wins + (int) $row->losses,
                'game_date' => $row->game_date,
            ]])->all();
    }

    /** The request's filters as the profile counts them, and the cache key for them */
    private function profileParams(Request $request): array
    {
        $gameTypeIds = $request['game_type'] ? GameType::whereIn('short_name', (array) $request['game_type'])->pluck('type_id')->sort()->values() : collect();
        $allGameTypeIds = GameType::whereIn('short_name', ['qm', 'ud', 'hl', 'tl', 'sl', 'ar'])->pluck('type_id');
        // One game type, null for every type, or a list
        if ($gameTypeIds->isEmpty() || $allGameTypeIds->diff($gameTypeIds)->isEmpty()) {
            $game_type = null;
        } elseif ($gameTypeIds->count() === 1) {
            $game_type = $gameTypeIds->first();
        } else {
            $game_type = $gameTypeIds->all();
        }

        $params = [
            'blizz_id' => (int) $request['blizz_id'],
            'region' => (int) $request['region'],
            'game_type' => $game_type,
            'season' => collect((array) $request['season'])
                ->reject(fn ($season) => is_null($season) || $season === 'All')
                ->sort()
                ->values()
                ->all(),
            'start_date' => $request['start_date'],
            'end_date' => $request['end_date'],
        ];

        $params['hash'] = hash('sha256', json_encode(GlobalCacheKey::normalize([
            'page' => 'profile',
            'version' => self::PROFILE_CACHE_VERSION,
            'season_dates' => $this->seasonFilterKey($params['season']),
            ...$params,
        ])));

        return $params;
    }

    /** The game type, season and date filters, for the check for newer games */
    private function profileFilters(array $params): callable
    {
        return function ($query) use ($params) {
            // Same exclusion the profile query applies when no game type is chosen, or a
            // newest custom game would look like new data on every load.
            $query->when(! is_null($params['game_type']), function ($query) use ($params) {
                return $query->whereIn('replay.game_type', (array) $params['game_type']);
            }, function ($query) {
                return $query->where('replay.game_type', '<>', 0);
            });
            $this->globalDataService->applySeasonsOrDateRange($query, $params['season'], $params['start_date'], $params['end_date']);
        };
    }

    /** The profile for the stored state, with ratings calculated since swapped in, or null when there are no games */
    private function profileResponse(Request $request, array $params, array $state, bool $refreshRatings = true)
    {
        if (! $state) {
            return null;
        }

        $state['matches'] = $this->stateMatches($state);

        if ($refreshRatings && $this->globalDataService->usesProductionCaching()) {
            $state = $this->refreshPendingRatings($params['hash'], $state, $params['blizz_id']);
        }

        // Round trip so matches/hero_data are plain arrays
        $profile = (new ProfilePage)->forceFill(json_decode(json_encode($state), true));

        $profile->weekday_data = $request['show_weekday'] ? $profile->weekday_data : null;

        return $this->formatCache($profile, $params['blizz_id'], $params['region'], $request['battletag']);
    }

    /** The player's games added in the window, summed and grouped in SQL; null when the totals count none */
    private function profileFetch(array $params): callable
    {
        return function (?string $since, string $until) use ($params) {
            $games = fn () => DB::table('replay')
                ->join('player', 'player.replayID', '=', 'replay.replayID')
                ->join('scores', function ($join) {
                    $join->on('scores.replayID', '=', 'replay.replayID')
                        ->on('scores.battletag', '=', 'player.battletag');
                })
                ->join('heroes', 'heroes.id', '=', 'player.hero')
                ->where('blizz_id', $params['blizz_id'])
                ->where('region', $params['region'])
                ->where(function ($query) use ($params) {
                    if (is_null($params['game_type'])) {
                        $query->whereNot('game_type', 0);
                    } else {
                        $query->whereIn('game_type', (array) $params['game_type']);
                    }
                })
                ->tap(function ($query) use ($params) {
                    $this->globalDataService->applySeasonsOrDateRange($query, $params['season'], $params['start_date'], $params['end_date']);
                })
                ->tap(fn ($query) => $this->globalDataService->excludeDuplicateReplays($query))
                ->when($since, fn ($query) => $query->where('replay.date_added', '>', $since))
                ->where('replay.date_added', '<=', $until);

            // Talents are only shown for the latest matches, but a game without a talents
            // row has never been counted, so the totals keep that rule.
            $counted = fn () => $games()->whereExists(function ($query) {
                $query->select(DB::raw(1))
                    ->from('talents')
                    ->whereColumn('talents.replayID', 'replay.replayID')
                    ->whereColumn('talents.battletag', 'player.battletag');
            });

            $totals = $counted()
                ->selectRaw(collect($this->profileCounters())
                    ->map(fn ($expression, $column) => "COALESCE(SUM({$expression}), 0) AS {$column}")
                    ->push('COUNT(*) AS games', 'MAX(replay.replayID) AS latest_replayID')
                    ->implode(', '))
                ->first();

            if ((int) $totals->games === 0) {
                return null;
            }

            $matches = $games()
                ->join('talents', function ($join) {
                    $join->on('talents.replayID', '=', 'replay.replayID')
                        ->on('talents.battletag', '=', 'player.battletag');
                })
                ->select([
                    'replay.replayID AS replayID',
                    'replay.game_type AS game_type',
                    'replay.game_date as game_date',
                    'replay.game_map AS game_map',
                    'player.winner AS winner',
                    'player.hero AS hero',
                    'player.player_conservative_rating AS player_conservative_rating',
                    'player.player_change AS player_change',
                    'player.hero_conservative_rating AS hero_conservative_rating',
                    'player.hero_change AS hero_change',
                    'player.role_conservative_rating AS role_conservative_rating',
                    'player.role_change AS role_change',
                    'player.map_conservative_rating AS map_conservative_rating',
                    'player.map_change AS map_change',
                    'player.team AS team',
                    'replay.date_added AS date_added',
                    DB::raw(GameLength::playedSql('replay.game_length', 'replay.game_type').' AS game_length'),
                    'scores.kills AS kills',
                    'scores.deaths AS deaths',
                    'scores.assists AS assists',
                    'talents.level_one AS level_one',
                    'talents.level_four AS level_four',
                    'talents.level_seven AS level_seven',
                    'talents.level_ten AS level_ten',
                    'talents.level_thirteen AS level_thirteen',
                    'talents.level_sixteen AS level_sixteen',
                    'talents.level_twenty AS level_twenty',
                ])
                ->orderByDesc('replay.game_date')
                ->limit(7)
                ->get();

            $matchPlayers = DB::table('player')
                ->join('battletags', 'battletags.player_id', '=', 'player.battletag')
                ->whereIn('player.replayID', $matches->pluck('replayID'))
                ->get([
                    'player.replayID',
                    'player.blizz_id',
                    'player.hero',
                    'player.team',
                    'player.party',
                    'player.hero_level',
                    'player.mastery_taunt',
                    'player.player_conservative_rating',
                    'battletags.battletag',
                    'battletags.account_level',
                ])
                ->groupBy('replayID');

            $matches = $matches->map(function ($match) use ($matchPlayers) {
                $match->players = ($matchPlayers[$match->replayID] ?? collect())->map(fn ($player) => [
                    'battletag' => $player->battletag,
                    'blizz_id' => $player->blizz_id,
                    'hero' => $player->hero,
                    'team' => $player->team,
                    'party' => $player->party,
                    'hero_level' => $player->hero_level,
                    'mastery_taunt' => $player->mastery_taunt,
                    'player_conservative_rating' => $player->player_conservative_rating,
                    'account_level' => $player->account_level,
                ])->values();

                return $match;
            });

            // Bucket by UTC hour-of-week (0–167): (dayOfWeek-1)*24 + hourOfDay
            // The frontend shifts these buckets by the user's local timezone offset to get local days.
            $weekdayData = $counted()
                ->selectRaw('WEEKDAY(replay.game_date) * 24 + HOUR(replay.game_date) AS bucket')
                ->selectRaw('SUM(player.winner = 1) AS wins, SUM(player.winner = 0) AS losses')
                ->groupBy('bucket')
                ->get()
                ->mapWithKeys(fn ($row) => [(int) $row->bucket => [
                    'wins' => (int) $row->wins,
                    'losses' => (int) $row->losses,
                ]])
                ->toArray();

            return [
                'totals' => (array) $totals,
                'account_level' => Battletag::where('blizz_id', $params['blizz_id'])->where('region', $params['region'])->max('account_level'),
                // Round trip so the merge works on plain arrays, as the stored state is
                'matches' => json_decode(json_encode($matches), true),
                'hero_data' => $this->winLossBy($counted(), 'player.hero')->all(),
                'map_data' => $this->winLossBy($counted(), 'replay.game_map')->all(),
                'weekday_data' => $weekdayData,
            ];
        };
    }

    /** Adds a window's totals to the stored profile: counters summed, the newest 7 matches kept */
    private function profileMerge(array $params): callable
    {
        return function (?array $state, ?array $window) use ($params) {
            $state = $state ?: null;

            if (! $window) {
                return $state ?? [];
            }

            $state ??= [
                'blizz_id' => $params['blizz_id'],
                'region' => $params['region'],
                'game_type' => $params['game_type'],
                'season' => $params['season'],
                'cache_version' => self::PROFILE_CACHE_VERSION,
                'latest_replayID' => 0,
                'matches' => [],
                'hero_data' => [],
                'map_data' => [],
                'weekday_data' => json_encode([]),
            ];

            foreach (array_keys($this->profileCounters()) as $column) {
                $state[$column] = ($state[$column] ?? 0) + (int) $window['totals'][$column];
            }

            $state['account_level'] = $window['account_level'];
            // replayIDs land out of order, so this is kept for reference only; counted_until is what's been counted
            $state['latest_replayID'] = max((int) $window['totals']['latest_replayID'], (int) $state['latest_replayID']);

            $state['matches'] = collect($this->stateMatches($state))->merge($window['matches'])->sortByDesc('game_date')->take(7)->values()->all();
            $state['hero_data'] = $this->addWinLoss($state['hero_data'], $window['hero_data']);
            $state['map_data'] = $this->addWinLoss($state['map_data'], $window['map_data']);

            $weekdayData = json_decode($state['weekday_data'], true) ?: [];
            foreach ($window['weekday_data'] as $bucket => $data) {
                $weekdayData[$bucket]['wins'] = ($weekdayData[$bucket]['wins'] ?? 0) + $data['wins'];
                $weekdayData[$bucket]['losses'] = ($weekdayData[$bucket]['losses'] ?? 0) + $data['losses'];
            }
            $state['weekday_data'] = json_encode($weekdayData);

            return $state;
        };
    }

    /** Win/loss counts per hero or map added together, keeping the later last-played date */
    private function addWinLoss(array $existing, array $added): array
    {
        foreach ($added as $key => $data) {
            if (isset($existing[$key])) {
                $existing[$key]['wins'] += $data['wins'];
                $existing[$key]['losses'] += $data['losses'];
                $existing[$key]['games_played'] += $data['games_played'];
                $existing[$key]['game_date'] = max($existing[$key]['game_date'], $data['game_date']);
            } else {
                $existing[$key] = $data;
            }
        }

        return $existing;
    }

    /**
     * Column => the per-game condition or value it sums.
     *
     * @return array<string, string>
     */
    private function profileCounters(): array
    {
        $counters = [
            'wins' => 'player.winner = 1',
            'losses' => 'player.winner = 0',
            'kills' => 'scores.kills',
            'deaths' => 'scores.deaths',
            'takedowns' => 'scores.takedowns',
            'first_to_ten_wins' => 'player.winner = 1 AND scores.first_to_ten = 1',
            'first_to_ten_losses' => 'player.winner = 0 AND scores.first_to_ten = 1',
            'second_to_ten_wins' => 'player.winner = 1 AND scores.first_to_ten = 0',
            'second_to_ten_losses' => 'player.winner = 0 AND scores.first_to_ten = 0',
            // 10355545 is the replayID where we started tracking mvp
            'mvp_games' => 'replay.replayID > 10355545',
            'games_mvp' => 'scores.match_award = 1',
            'time_on_fire_games' => 'scores.time_on_fire IS NOT NULL',
            'time_on_fire_total' => 'scores.time_on_fire',
            'total_time_played' => GameLength::playedSql('replay.game_length', 'replay.game_type'),
        ];

        $roles = [
            'bruiser' => 'Bruiser',
            'support' => 'Support',
            'ranged_assassin' => 'Ranged Assassin',
            'melee_assassin' => 'Melee Assassin',
            'healer' => 'Healer',
            'tank' => 'Tank',
        ];

        foreach ($roles as $key => $role) {
            $counters["{$key}_wins"] = "player.winner = 1 AND heroes.new_role = '{$role}'";
            $counters["{$key}_losses"] = "player.winner = 0 AND heroes.new_role = '{$role}'";
        }

        // Solo queue is stored as 0 or 1.
        $stacks = [
            'one' => "IN ('0', '1')",
            'two' => '= 2',
            'three' => '= 3',
            'four' => '= 4',
            'five' => '= 5',
        ];

        foreach ($stacks as $key => $condition) {
            $counters["stack_{$key}_wins"] = "player.winner = 1 AND player.stack_size {$condition}";
            $counters["stack_{$key}_losses"] = "player.winner = 0 AND player.stack_size {$condition}";
        }

        return $counters;
    }

    private function winLossBy($query, string $column)
    {
        return $query
            ->selectRaw("{$column} AS grouping_key")
            ->selectRaw('SUM(player.winner = 1) AS wins, SUM(player.winner = 0) AS losses, MAX(replay.game_date) AS game_date')
            ->groupBy($column)
            ->get()
            ->mapWithKeys(fn ($row) => [$row->grouping_key => [
                'wins' => (int) $row->wins,
                'losses' => (int) $row->losses,
                'games_played' => (int) $row->wins + (int) $row->losses,
                'game_date' => $row->game_date,
            ]]);
    }

    private function formatCache($data, $blizz_id, $region, $battletag)
    {

        $returnData = new \stdClass;
        $returnData->wins = $data->wins;
        $returnData->losses = $data->losses;
        $returnData->first_to_ten_wins = $data->first_to_ten_wins;
        $returnData->first_to_ten_losses = $data->first_to_ten_losses;
        $returnData->first_to_ten_win_rate = ($data->first_to_ten_wins + $data->first_to_ten_losses) > 0 ? round(($data->first_to_ten_wins / ($data->first_to_ten_wins + $data->first_to_ten_losses)) * 100, 2) : 0;
        $returnData->second_to_ten_wins = $data->second_to_ten_wins;
        $returnData->second_to_ten_losses = $data->second_to_ten_losses;
        $returnData->second_to_ten_win_rate = ($data->second_to_ten_wins + $data->second_to_ten_losses) > 0 ? round(($data->second_to_ten_wins / ($data->second_to_ten_wins + $data->second_to_ten_losses)) * 100, 2) : 0;
        $returnData->kdr = $data->deaths > 0 ? round($data->kills / $data->deaths, 2) : $data->kills;
        $returnData->kda = $data->deaths > 0 ? round($data->takedowns / $data->deaths, 2) : $data->takedowns;
        $returnData->account_level = $data->account_level;
        $returnData->win_rate = ($data->wins + $data->losses) > 0 ? round(($data->wins / ($data->wins + $data->losses)) * 100, 2) : 0;
        $returnData->bruiser_win_rate = ($data->bruiser_wins + $data->bruiser_losses) > 0 ? round(($data->bruiser_wins / ($data->bruiser_wins + $data->bruiser_losses)) * 100, 2) : 0;
        $returnData->support_win_rate = ($data->support_wins + $data->support_losses) > 0 ? round(($data->support_wins / ($data->support_wins + $data->support_losses)) * 100, 2) : 0;
        $returnData->ranged_assassin_win_rate = ($data->ranged_assassin_wins + $data->ranged_assassin_losses) > 0 ? round(($data->ranged_assassin_wins / ($data->ranged_assassin_wins + $data->ranged_assassin_losses)) * 100, 2) : 0;
        $returnData->melee_assassin_win_rate = ($data->melee_assassin_wins + $data->melee_assassin_losses) > 0 ? round(($data->melee_assassin_wins / ($data->melee_assassin_wins + $data->melee_assassin_losses)) * 100, 2) : 0;
        $returnData->healer_win_rate = ($data->healer_wins + $data->healer_losses) > 0 ? round(($data->healer_wins / ($data->healer_wins + $data->healer_losses)) * 100, 2) : 0;
        $returnData->tank_win_rate = ($data->tank_wins + $data->tank_losses) > 0 ? round(($data->tank_wins / ($data->tank_wins + $data->tank_losses)) * 100, 2) : 0;
        $returnData->mvp_rate = $data->mvp_games > 0 ? round(($data->games_mvp / $data->mvp_games) * 100, 2) : 0;

        $totalSeconds = $data->total_time_played;
        $days = floor($totalSeconds / (3600 * 24));
        $hours = floor(($totalSeconds % (3600 * 24)) / 3600);
        $minutes = floor(($totalSeconds % 3600) / 60);
        $seconds = $totalSeconds % 60;
        $returnData->total_time_played = "{$days}d, {$hours}h, {$minutes}m, {$seconds}s";

        if ($data->time_on_fire_games > 0) {
            $averageTimeOnFireInSeconds = $data->time_on_fire_total / $data->time_on_fire_games;

            $minutes = floor($averageTimeOnFireInSeconds / 60);
            $seconds = $averageTimeOnFireInSeconds % 60;

            $returnData->average_time_on_fire = "{$minutes}m, {$seconds}s";
        } else {
            $returnData->average_time_on_fire = '0m, 0s';
        }

        $hero_data = null;

        if (is_string($data->hero_data)) {
            $hero_data = collect(json_decode($data->hero_data, true));
        } else {
            $hero_data = collect($data->hero_data);
        }

        $top_three_win_rate_heroes = null;
        $gamePlayedThresholds = [20, 15, 10, 5, 0];

        $heroData = $this->globalDataService->getHeroes();
        $heroData = $heroData->keyBy('id');

        $maps = $this->globalDataService->getAllMapsKeyed();

        $talentData = $this->globalDataService->getAllTalentsKeyed();

        foreach ($gamePlayedThresholds as $threshold) {
            $filtered_hero_data = $hero_data->filter(function ($item) use ($threshold) {
                return $item['games_played'] >= $threshold;
            });

            $top_three_win_rate_heroes = $filtered_hero_data->map(function ($item, $key) use ($heroData, $blizz_id, $region, $battletag) {
                if ($item['games_played'] > 0) {
                    $item['win_rate'] = round(($item['wins'] / $item['games_played']) * 100, 2);
                } else {
                    $item['win_rate'] = 0;
                }
                $item['hero_id'] = $key;
                $item['hero'] = $heroData[$key];
                $item['blizz_id'] = $blizz_id;
                $item['region'] = $region;
                $item['battletag'] = $battletag;
                $item['hovertext'] = $item['win_rate'].'% win rate over '.$item['games_played'].' games';

                return $item;
            })->sortByDesc('win_rate')->take(3)->values()->all();

            if (count($top_three_win_rate_heroes) >= 3) {
                break;
            }
        }

        $returnData->heroes_three_highest_win_rate = $top_three_win_rate_heroes;

        $top_three_most_played_heroes = $hero_data->map(function ($item, $key) use ($heroData, $blizz_id, $region, $battletag) {
            if ($item['games_played'] > 0) {
                $item['win_rate'] = round(($item['wins'] / $item['games_played']) * 100, 2);
            } else {
                $item['win_rate'] = 0;
            }

            $item['hero_id'] = $key;
            $item['hero'] = $heroData[$key];
            $item['blizz_id'] = $blizz_id;
            $item['region'] = $region;
            $item['battletag'] = $battletag;
            $item['hovertext'] = $item['win_rate'].'% win rate over '.$item['games_played'].' games';

            return $item;
        })->sortByDesc('games_played')->take(3)->values()->all();

        $returnData->heroes_three_most_played = $top_three_most_played_heroes;

        $top_three_latest_played_heroes = $hero_data->map(function ($item, $key) use ($heroData, $blizz_id, $region, $battletag) {
            if ($item['games_played'] > 0) {
                $item['win_rate'] = round(($item['wins'] / $item['games_played']) * 100, 2);
            } else {
                $item['win_rate'] = 0;
            }

            $item['hero_id'] = $key;
            $item['hero'] = $heroData[$key];
            $item['blizz_id'] = $blizz_id;
            $item['region'] = $region;
            $item['battletag'] = $battletag;
            $item['hovertext'] = $item['win_rate'].'% win rate over '.$item['games_played'].' games';

            return $item;
        })->sortByDesc('game_date')->take(3)->values()->all();

        $returnData->heroes_three_latest_played = $top_three_latest_played_heroes;

        $qm_mmr_data = MasterMMRDataQM::select('conservative_rating', 'win', 'loss')->filterByType(10000)->filterByGametype(1)->filterByBlizzID($blizz_id)->filterByRegion($region)->first();
        if ($qm_mmr_data) {
            $qm_mmr_data->rank_tier = $this->globalDataService->calculateSubTier($this->globalDataService->getRankTiers(1, 10000), $qm_mmr_data->mmr);
        }

        $ud_mmr_data = MasterMMRDataUD::select('conservative_rating', 'win', 'loss')->filterByType(10000)->filterByGametype(2)->filterByBlizzID($blizz_id)->filterByRegion($region)->first();
        if ($ud_mmr_data) {
            $ud_mmr_data->rank_tier = $this->globalDataService->calculateSubTier($this->globalDataService->getRankTiers(2, 10000), $ud_mmr_data->mmr);
        }

        $hl_mmr_data = MasterMMRDataHL::select('conservative_rating', 'win', 'loss')->filterByType(10000)->filterByGametype(3)->filterByBlizzID($blizz_id)->filterByRegion($region)->first();
        if ($hl_mmr_data) {
            $hl_mmr_data->rank_tier = $this->globalDataService->calculateSubTier($this->globalDataService->getRankTiers(3, 10000), $hl_mmr_data->mmr);
        }

        $tl_mmr_data = MasterMMRDataTL::select('conservative_rating', 'win', 'loss')->filterByType(10000)->filterByGametype(4)->filterByBlizzID($blizz_id)->filterByRegion($region)->first();
        if ($tl_mmr_data) {
            $tl_mmr_data->rank_tier = $this->globalDataService->calculateSubTier($this->globalDataService->getRankTiers(4, 10000), $tl_mmr_data->mmr);
        }

        $sl_mmr_data = MasterMMRDataSL::select('conservative_rating', 'win', 'loss')->filterByType(10000)->filterByGametype(5)->filterByBlizzID($blizz_id)->filterByRegion($region)->first();
        if ($sl_mmr_data) {
            $sl_mmr_data->rank_tier = $this->globalDataService->calculateSubTier($this->globalDataService->getRankTiers(5, 10000), $sl_mmr_data->mmr);
        }
        $ar_mmr_data = MasterMMRDataAR::select('conservative_rating', 'win', 'loss')->filterByType(10000)->filterByGametype(6)->filterByBlizzID($blizz_id)->filterByRegion($region)->first();
        if ($ar_mmr_data) {
            $ar_mmr_data->rank_tier = $this->globalDataService->calculateSubTier($this->globalDataService->getRankTiers(6, 10000), $ar_mmr_data->mmr);
        }

        $returnData->qm_mmr_data = $qm_mmr_data;
        $returnData->ud_mmr_data = $ud_mmr_data;
        $returnData->hl_mmr_data = $hl_mmr_data;
        $returnData->tl_mmr_data = $tl_mmr_data;
        $returnData->sl_mmr_data = $sl_mmr_data;
        $returnData->ar_mmr_data = $ar_mmr_data;

        $map_data = null;

        if (is_string($data->map_data)) {
            $map_data = collect(json_decode($data->map_data, true));
        } else {
            $map_data = collect($data->map_data);
        }

        $top_three_win_rate_maps = null;

        foreach ($gamePlayedThresholds as $threshold) {
            $filtered_map_data = $map_data->filter(function ($item) use ($threshold) {
                return $item['games_played'] >= $threshold;
            });

            $top_three_win_rate_maps = $filtered_map_data->map(function ($item, $key) use ($maps, $blizz_id, $region, $battletag) {
                if ($item['games_played'] > 0) {
                    $item['win_rate'] = round(($item['wins'] / $item['games_played']) * 100, 2);
                } else {
                    $item['win_rate'] = 0;
                }
                $item['map_id'] = $key;
                $item['game_map'] = $maps[$key];

                $item['blizz_id'] = $blizz_id;
                $item['region'] = $region;
                $item['battletag'] = $battletag;
                $item['hovertext'] = $item['win_rate'].'% win rate over '.$item['games_played'].' games';

                return $item;
            })->sortByDesc('win_rate')->take(3)->values()->all();

            if (count($top_three_win_rate_maps) >= 3) {
                break;
            }
        }

        $returnData->maps_three_highest_win_rate = $top_three_win_rate_maps;

        $top_three_most_played_maps = $map_data->map(function ($item, $key) use ($maps, $blizz_id, $region, $battletag) {
            if ($item['games_played'] > 0) {
                $item['win_rate'] = round(($item['wins'] / $item['games_played']) * 100, 2);
            } else {
                $item['win_rate'] = 0;
            }

            $item['map_id'] = $key;
            $item['game_map'] = $maps[$key];

            $item['blizz_id'] = $blizz_id;
            $item['region'] = $region;
            $item['battletag'] = $battletag;
            $item['hovertext'] = $item['win_rate'].'% win rate over '.$item['games_played'].' games';

            return $item;
        })->sortByDesc('games_played')->take(3)->values()->all();

        $returnData->maps_three_most_played = $top_three_most_played_maps;

        $top_three_latest_played_maps = $map_data->map(function ($item, $key) use ($maps, $blizz_id, $region, $battletag) {
            if ($item['games_played'] > 0) {
                $item['win_rate'] = round(($item['wins'] / $item['games_played']) * 100, 2);
            } else {
                $item['win_rate'] = 0;
            }

            $item['map_id'] = $key;
            $item['game_map'] = $maps[$key];

            $item['blizz_id'] = $blizz_id;
            $item['region'] = $region;
            $item['battletag'] = $battletag;
            $item['hovertext'] = $item['win_rate'].'% win rate over '.$item['games_played'].' games';

            return $item;
        })->sortByDesc('game_date')->take(3)->values()->all();

        $returnData->maps_three_latest_played = $top_three_latest_played_maps;

        $returnData->stack_one_wins = $data->stack_one_wins;
        $returnData->stack_one_losses = $data->stack_one_losses;
        $returnData->stack_one_win_rate = ($data->stack_one_wins + $data->stack_one_losses) > 0 ? round(($data->stack_one_wins / ($data->stack_one_wins + $data->stack_one_losses)) * 100, 2) : 0;

        $returnData->stack_two_wins = $data->stack_two_wins;
        $returnData->stack_two_losses = $data->stack_two_losses;
        $returnData->stack_two_win_rate = ($data->stack_two_wins + $data->stack_two_losses) > 0 ? round(($data->stack_two_wins / ($data->stack_two_wins + $data->stack_two_losses)) * 100, 2) : 0;

        $returnData->stack_three_wins = $data->stack_three_wins;
        $returnData->stack_three_losses = $data->stack_three_losses;
        $returnData->stack_three_win_rate = ($data->stack_three_wins + $data->stack_three_losses) > 0 ? round(($data->stack_three_wins / ($data->stack_three_wins + $data->stack_three_losses)) * 100, 2) : 0;

        $returnData->stack_four_wins = $data->stack_four_wins;
        $returnData->stack_four_losses = $data->stack_four_losses;
        $returnData->stack_four_win_rate = ($data->stack_four_wins + $data->stack_four_losses) > 0 ? round(($data->stack_four_wins / ($data->stack_four_wins + $data->stack_four_losses)) * 100, 2) : 0;

        $returnData->stack_five_wins = $data->stack_five_wins;
        $returnData->stack_five_losses = $data->stack_five_losses;
        $returnData->stack_five_win_rate = ($data->stack_five_wins + $data->stack_five_losses) > 0 ? round(($data->stack_five_wins / ($data->stack_five_wins + $data->stack_five_losses)) * 100, 2) : 0;

        $matches = null;

        if (is_string($data->matches)) {
            $matches = json_decode($data->matches, true);
        } else {
            $matches = $data->matches;
        }

        $returnData->matchData = collect($matches)->sortByDesc('game_date')->map(function ($match) use ($maps, $heroData, $talentData, $blizz_id, $region) {
            $match['game_type'] = $this->globalDataService->getGameTypeIDtoString()[$match['game_type']];
            $match['game_map'] = $maps[$match['game_map']];
            $match['hero'] = $heroData[$match['hero']];

            if ($match['level_one']) {
                if ($match['level_one'] != 0) {
                    $match['level_one'] = $talentData->has($match['level_one']) ? $talentData[$match['level_one']] : null;
                }
            }

            if ($match['level_four']) {
                if ($match['level_four'] != 0) {
                    $match['level_four'] = $talentData->has($match['level_four']) ? $talentData[$match['level_four']] : null;
                }

            }

            if ($match['level_seven']) {
                if ($match['level_seven'] != 0) {
                    $match['level_seven'] = $talentData->has($match['level_seven']) ? $talentData[$match['level_seven']] : null;
                }

            }

            if ($match['level_ten']) {
                if ($match['level_ten'] != 0) {
                    $match['level_ten'] = $talentData->has($match['level_ten']) ? $talentData[$match['level_ten']] : null;
                }

            }

            if ($match['level_thirteen']) {
                if ($match['level_thirteen'] != 0) {
                    $match['level_thirteen'] = $talentData->has($match['level_thirteen']) ? $talentData[$match['level_thirteen']] : null;
                }

            }

            if ($match['level_sixteen']) {
                if ($match['level_sixteen'] != 0) {
                    $match['level_sixteen'] = $talentData->has($match['level_sixteen']) ? $talentData[$match['level_sixteen']] : null;
                }

            }

            if ($match['level_twenty']) {
                if ($match['level_twenty'] != 0) {
                    $match['level_twenty'] = $talentData->has($match['level_twenty']) ? $talentData[$match['level_twenty']] : null;
                }
            }

            // Null until the game is rated; map MMR stays null for brawls
            $match['mmr_status'] = $match['player_conservative_rating'] !== null ? 'rated' : (! empty($match['mmr_failed']) ? 'failed' : 'pending');
            unset($match['mmr_failed']);
            foreach (['player', 'hero', 'role', 'map'] as $type) {
                $rating = $match["{$type}_conservative_rating"] ?? null;
                $match["{$type}_conservative_rating"] = $rating === null ? null : round($rating, 2);
                $match["{$type}_mmr"] = $rating === null ? null : round(1800 + 40 * $rating);
                $match["{$type}_change"] = $rating === null ? null : round($match["{$type}_change"], 2);
            }

            // Matches cached before these fields existed don't have them
            if (! empty($match['players'])) {
                $match['players'] = $this->globalDataService->formatMatchPlayers($match['players'], $blizz_id, $region, $heroData);
            }
            $match['downloadable'] = $this->globalDataService->replayFileIsRetained($match['date_added'] ?? null);
            unset($match['date_added']);

            return $match;
        })->values();

        $returnData->weekday_data = $data->weekday_data ? json_decode($data->weekday_data, true) : null;

        return $returnData;
    }

    /**
     * Recent matches can be stored before their MMR is calculated, at 1800. Swaps in
     * the calculated ratings once they exist, so each is looked up until it lands
     * rather than on every load forever. Returns the state with them swapped in.
     */
    private function refreshPendingRatings(string $paramsHash, array $state, $blizz_id): array
    {
        $ratings = [];
        $failed = [];

        foreach ($state['matches'] as $match) {
            if (round(1800 + 40 * $match['player_conservative_rating']) != 1800 || ! empty($match['mmr_failed'])) {
                continue;
            }

            $updated = $this->getUpdatedMMRValues($match['replayID'], $blizz_id);

            if ($updated && round(1800 + 40 * $updated->player_conservative_rating) != 1800) {
                $ratings[$match['replayID']] = $updated;
            } elseif ($updated && $updated->mmr_ran == -1) {
                // The calculator couldn't rate it, so it never will: stop looking
                $failed[$match['replayID']] = true;
            }
        }

        if (! $ratings && ! $failed) {
            return $state;
        }

        $apply = function (array $state) use ($ratings, $failed) {
            $state['matches'] = $this->stateMatches($state);

            foreach ($state['matches'] as &$match) {
                if (isset($failed[$match['replayID']])) {
                    $match['mmr_failed'] = true;
                }

                if (! $rating = $ratings[$match['replayID']] ?? null) {
                    continue;
                }

                foreach (['player', 'hero', 'role', 'map'] as $type) {
                    $match["{$type}_conservative_rating"] = $rating->{"{$type}_conservative_rating"};
                    $match["{$type}_change"] = $rating->{"{$type}_change"};
                }
            }
            unset($match);

            return $state;
        };

        // Under the state lock and onto the stored row, so games added meanwhile aren't overwritten
        $this->withStateLock($paramsHash, function () use ($paramsHash, $apply) {
            $row = PlayerStatsCache::where('params_hash', $paramsHash)->first();

            if ($row) {
                $row->update(['data' => json_encode($apply(json_decode($row->data, true)))]);
            }
        });

        return $apply($state);
    }

    /** The state's newest 7 matches as a list; rows stored by the old rating refresh hold them, or part of them, as a JSON string */
    private function stateMatches(array $state): array
    {
        $matches = $state['matches'] ?? [];
        $matches = is_string($matches) ? (json_decode($matches, true) ?? []) : $matches;

        return collect($matches)
            ->flatMap(fn ($match) => is_string($match) ? (json_decode($match, true) ?? []) : [$match])
            ->sortByDesc('game_date')
            ->take(7)
            ->values()
            ->all();
    }

    private function getUpdatedMMRValues($replayID, $blizz_id)
    {
        return Player::join('replay', 'replay.replayID', '=', 'player.replayID')
            ->select('player.player_conservative_rating', 'player.player_change', 'player.hero_conservative_rating', 'player.hero_change', 'player.role_conservative_rating', 'player.role_change', 'player.map_conservative_rating', 'player.map_change', 'replay.mmr_ran')
            ->where('player.replayID', $replayID)
            ->where('player.blizz_id', $blizz_id)
            ->first();
    }
}
