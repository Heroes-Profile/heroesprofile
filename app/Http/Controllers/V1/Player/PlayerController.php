<?php

namespace App\Http\Controllers\V1\Player;

use App\Http\Controllers\Controller;
use App\Models\Battletag;
use App\Models\BattletagNotAllowedDownloadReplay;
use App\Models\GameType;
use App\Models\MasterMMRDataAR;
use App\Models\MasterMMRDataHL;
use App\Models\MasterMMRDataQM;
use App\Models\MasterMMRDataSL;
use App\Models\MasterMMRDataTL;
use App\Models\MasterMMRDataUD;
use App\Models\PlayerStatsCache;
use App\Models\ProfilePage;
use App\Rules\DateInputValidation;
use App\Rules\GameTypeInputValidation;
use App\Rules\SeasonInputValidation;
use App\Support\AnalyticalDb;
use App\Support\AnalyticalDbPlayerFilters;
use App\Support\GlobalCacheKey;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class PlayerController extends Controller
{
    // Bump when the cached profile changes shape or maths: profile_page rows on another
    // version are deleted and rebuilt, and multi-season/date-range entries get a new hash.
    // Starts at 3 because those hashes already used 1 and 2.
    private const PROFILE_CACHE_VERSION = 4;

    // Building a row is held to one request; a second waits this long for it before building alongside
    private const PROFILE_LOCK_SECONDS = 300;

    private const PROFILE_LOCK_WAIT_SECONDS = 30;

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

        $battletag = $request['battletag'];
        $blizz_id = $request['blizz_id'];
        $region = $request['region'];
        $gameTypeIds = $request['game_type'] ? GameType::whereIn('short_name', (array) $request['game_type'])->pluck('type_id')->sort()->values() : collect();
        $allGameTypeIds = GameType::whereIn('short_name', ['qm', 'ud', 'hl', 'tl', 'sl', 'ar'])->pluck('type_id');
        // profile_page rows are one game type, or null for every type
        if ($gameTypeIds->isEmpty() || $allGameTypeIds->diff($gameTypeIds)->isEmpty()) {
            $game_type = null;
        } elseif ($gameTypeIds->count() === 1) {
            $game_type = $gameTypeIds->first();
        } else {
            $game_type = $gameTypeIds->all();
        }
        $startDate = $request['start_date'];
        $endDate = $request['end_date'];
        $seasonIds = collect((array) $request['season'])
            ->reject(fn ($season) => is_null($season) || $season === 'All')
            ->sort()
            ->values();

        // The player's newest replay for these filters, given the newest one a cache already holds (or null)
        $newestReplayId = fn (?int $knownLatest) => $this->newestReplayId($blizz_id, $region, $game_type, $seasonIds->all(), $startDate, $endDate, $knownLatest);

        // profile_page only holds totals for one season (or all) and one game type (or all)
        if ($startDate || $endDate || $seasonIds->count() > 1 || is_array($game_type)) {
            $cachedData = $this->getCustomProfile($blizz_id, $region, $game_type, $seasonIds->all(), $startDate, $endDate, $newestReplayId);

            return $cachedData ? $this->formatProfile($cachedData, $blizz_id, $region, $battletag) : null;
        }

        $season = $seasonIds->first();

        $cachedData = $this->currentProfileRow($blizz_id, $region, $game_type, $season, $newestReplayId)
            ?? $this->buildProfileRowLocked($blizz_id, $region, $game_type, $season, $newestReplayId);

        if ($cachedData) {
            if ($this->refreshPendingRatings($cachedData, $blizz_id)) {
                $cachedData->save();
            }

            return $this->formatProfile($cachedData, $blizz_id, $region, $battletag);
        }

        return null;
    }

    private function profileRow($blizz_id, $region, $game_type, $season): ?ProfilePage
    {
        return ProfilePage::filterByBlizzID($blizz_id)
            ->filterByRegion($region)
            ->where('game_type', $game_type)
            ->where('season', $season)
            ->first();
    }

    /** The stored row when it can be served as is: current version, complete, and no newer replay for it. */
    private function currentProfileRow($blizz_id, $region, $game_type, $season, callable $newestReplayId): ?ProfilePage
    {
        $row = $this->profileRow($blizz_id, $region, $game_type, $season);

        if (! $row
            || $row->cache_version != self::PROFILE_CACHE_VERSION
            || is_null($row->weekday_data)
            || is_null($row->latest_replayID)
            || ! $this->matchesHaveDetails($row->matches)) {
            return null;
        }

        $latestReplayID = $newestReplayId((int) $row->latest_replayID);

        return ($latestReplayID && $row->latest_replayID < $latestReplayID) ? null : $row;
    }

    /**
     * Builds or tops up the row one request at a time. Unserialised, two loads of the same profile both find
     * no row, both compute it, and the second insert hits the unique key (or, with a null game type or
     * season, which the key doesn't cover, stores a second copy).
     */
    private function buildProfileRowLocked($blizz_id, $region, $game_type, $season, callable $newestReplayId): ?ProfilePage
    {
        $build = fn () => $this->buildProfileRow($blizz_id, $region, $game_type, $season, $newestReplayId);
        $key = 'profile_page:'.implode(':', [$blizz_id, $region, $game_type ?? 'all', $season ?? 'all']);

        try {
            return Cache::store('database')
                ->lock($key, self::PROFILE_LOCK_SECONDS)
                ->block(self::PROFILE_LOCK_WAIT_SECONDS, $build);
        } catch (LockTimeoutException) {
            // Still being built after the wait; build alongside it, and calculateProfile catches a duplicate insert
            return $build();
        }
    }

    private function buildProfileRow($blizz_id, $region, $game_type, $season, callable $newestReplayId): ?ProfilePage
    {
        $cachedData = $this->profileRow($blizz_id, $region, $game_type, $season);

        if ($cachedData && $cachedData->cache_version != self::PROFILE_CACHE_VERSION) {
            $cachedData->delete();
            $cachedData = null;
        }

        if ($cachedData && is_null($cachedData->weekday_data)) {
            $cachedData->delete();
            $cachedData = null;
        }

        if ($cachedData && is_null($cachedData->latest_replayID)) {
            $cachedData->delete();
            $cachedData = null;
        }

        // Recent matches stored before they carried both teams, K/D/A and length
        if ($cachedData && ! $this->matchesHaveDetails($cachedData->matches)) {
            $cachedData->delete();
            $cachedData = null;
        }
        if (! $cachedData) {
            $this->calculateProfile($blizz_id, $region, $game_type, $season);
            $cachedData = $this->profileRow($blizz_id, $region, $game_type, $season);
        }

        // A half-written row can't be added to; rebuild it in full.
        if ($cachedData && is_null($cachedData->latest_replayID)) {
            $cachedData->delete();
            $this->calculateProfile($blizz_id, $region, $game_type, $season);
            $cachedData = $this->profileRow($blizz_id, $region, $game_type, $season);
        }

        // Only replays newer than the cached row's own latest_replayID can make it stale
        $latestReplayID = $cachedData ? $newestReplayId((int) $cachedData->latest_replayID) : null;

        if (($latestReplayID && $cachedData) && $cachedData->latest_replayID < $latestReplayID) {
            $this->calculateProfile($blizz_id, $region, $game_type, $season, $cachedData);
            $cachedData = $this->profileRow($blizz_id, $region, $game_type, $season);
        }

        return $cachedData;
    }

    private function formatProfile($cachedData, $blizz_id, $region, $battletag)
    {
        $isOwner = Auth::check()
            && Auth::user()->blizz_id == $blizz_id
            && Auth::user()->region == $region;

        $cachedData->weekday_data = $isOwner ? $cachedData->weekday_data : null;

        return $this->formatCache($cachedData, $blizz_id, $region, $battletag);
    }

    /**
     * Several seasons or a date range. Computed in full and kept in player_stats_cache
     * until the player has a newer replay in that window.
     */
    /**
     * The player's newest replay for these filters. With $knownLatest (a cache's latest_replayID) it only
     * looks at the player's replays above it and returns $knownLatest when there are none, so the cache
     * is current. Without one it searches all of the player's games.
     */
    private function newestReplayId($blizz_id, $region, $game_type, $seasons, $startDate, $endDate, ?int $knownLatest): ?int
    {
        // Custom games are left out when no game type is chosen, as in the profile query, or a
        // newest custom game would look like new data on every load.
        $where = AnalyticalDbPlayerFilters::where((int) $blizz_id, (int) $region, $game_type, $seasons, $startDate, $endDate)
            .($knownLatest ? ' AND replay_id > '.$knownLatest : '');

        $newest = AnalyticalDb::rows('SELECT max(replay_id) AS latest FROM hp.games WHERE '.$where.' HAVING count() > 0')->first()?->latest;

        return $newest === null ? ($knownLatest ?: null) : (int) $newest;
    }

    private function getCustomProfile($blizz_id, $region, $game_type, $seasons, $startDate, $endDate, callable $newestReplayId)
    {
        $paramsHash = hash('sha256', json_encode(GlobalCacheKey::normalize([
            'page' => 'profile',
            'version' => self::PROFILE_CACHE_VERSION,
            'blizz_id' => $blizz_id,
            'region' => $region,
            'game_type' => $game_type,
            'season' => $seasons,
            'start_date' => $startDate,
            'end_date' => $endDate,
        ])));

        $dbCache = PlayerStatsCache::where('params_hash', $paramsHash)->first();

        // Only replays newer than the cached entry's own latest_replayID can make it stale
        $latestReplayID = $newestReplayId($dbCache ? (int) $dbCache->latest_replayID : null);

        if ($dbCache && (! $latestReplayID || $dbCache->latest_replayID >= $latestReplayID)) {
            $payload = $dbCache->data;
        } else {
            $profile = $this->calculateProfile($blizz_id, $region, $game_type, $seasons, null, $startDate, $endDate, false);

            if (! $profile) {
                return null;
            }

            $payload = json_encode($profile->getAttributes());

            PlayerStatsCache::updateOrCreate(
                ['params_hash' => $paramsHash],
                [
                    'blizz_id' => $blizz_id,
                    'region' => $region,
                    'latest_replayID' => $latestReplayID ?? 0,
                    'data' => $payload,
                ]
            );
        }

        // Round trip so matches/hero_data are plain arrays, the same shape a profile_page row gives formatCache
        $profile = (new ProfilePage)->forceFill(json_decode($payload, true));

        if ($this->refreshPendingRatings($profile, $blizz_id)) {
            PlayerStatsCache::where('params_hash', $paramsHash)
                ->update(['data' => json_encode($profile->getAttributes())]);
        }

        return $profile;
    }

    private function calculateProfile($blizz_id, $region, $game_type, $season, $cachedData = null, $startDate = null, $endDate = null, $persist = true)
    {
        // Games with a scores row. Talents are only shown for the latest matches, but a game without
        // a talents row has never been counted, so the totals keep that rule.
        $counted = AnalyticalDbPlayerFilters::where((int) $blizz_id, (int) $region, $game_type, $season, $startDate, $endDate)
            .' AND has_scores = 1 AND has_talents = 1'
            .($cachedData ? ' AND replay_id > '.(int) $cachedData->latest_replayID : '');

        $counters = $this->profileCounters();

        $totals = AnalyticalDb::rows('SELECT '.collect($counters)
            ->map(fn ($expression, $column) => "{$expression} AS {$column}")
            ->push('count() AS games', 'max(replay_id) AS latest_replayID')
            ->implode(', ').' FROM hp.games WHERE '.$counted)->first();

        if ((int) $totals->games === 0) {
            return $cachedData;
        }

        $account_level = Battletag::where('blizz_id', $blizz_id)
            ->where('region', $region)
            ->max('account_level');

        $latest_replayID = (int) $totals->latest_replayID;

        $matches = AnalyticalDb::rows('SELECT replay_id AS replayID, game_type, toString(game_date) AS game_date, game_map, winner, hero,
                player_conservative_rating, player_change, hero_conservative_rating, hero_change,
                role_conservative_rating, role_change, map_conservative_rating, map_change, team,
                toString(date_added) AS date_added, '.AnalyticalDbPlayerFilters::playedLength().' AS game_length, kills, deaths, assists,
                level_one, level_four, level_seven, level_ten, level_thirteen, level_sixteen, level_twenty
            FROM hp.games WHERE '.$counted.' ORDER BY game_date DESC LIMIT 7')
            ->map(fn ($match) => (object) $match->toArray());

        // Players without a battletags row are left out, as the join to battletags did
        $matchRows = $matches->isEmpty() ? collect() : AnalyticalDb::rows('SELECT replay_id, blizz_id, hero, team, party, hero_level, mastery_taunt,
                player_conservative_rating, battletag FROM hp.games WHERE replay_id IN ('.AnalyticalDb::ints($matches->pluck('replayID')->all()).')
            ORDER BY replay_id, battletag, hero');
        $battletags = DB::table('battletags')->whereIn('player_id', $matchRows->pluck('battletag')->unique()->all())
            ->get(['player_id', 'battletag', 'account_level'])->keyBy('player_id');
        $matchPlayers = $matchRows->filter(fn ($player) => isset($battletags[$player->battletag]))->groupBy('replay_id');

        $matches = $matches->map(function ($match) use ($matchPlayers, $battletags) {
            $match->players = ($matchPlayers[$match->replayID] ?? collect())->map(fn ($player) => [
                'battletag' => $battletags[$player->battletag]->battletag,
                'blizz_id' => $player->blizz_id,
                'hero' => $player->hero,
                'team' => $player->team,
                'party' => $player->party,
                'hero_level' => $player->hero_level,
                'mastery_taunt' => $player->mastery_taunt,
                'player_conservative_rating' => $player->player_conservative_rating,
                'account_level' => $battletags[$player->battletag]->account_level,
            ])->values();

            return $match;
        });

        if ($cachedData) {
            $existingMatches = collect(json_decode($cachedData->matches, true));
            $mergedMatches = $existingMatches->merge($matches);
            $matches = $mergedMatches->sortByDesc('game_date')->take(7);
        }

        $matches = $matches->values();

        $heroData = $this->winLossBy($counted, 'hero');

        if ($cachedData) {
            $existingHeroData = json_decode($cachedData->hero_data, true);
            foreach ($heroData as $hero => $data) {
                if (isset($existingHeroData[$hero])) {
                    $existingHeroData[$hero]['wins'] += $data['wins'];
                    $existingHeroData[$hero]['losses'] += $data['losses'];
                    $existingHeroData[$hero]['games_played'] += $data['games_played'];
                    $existingHeroData[$hero]['game_date'] = max($existingHeroData[$hero]['game_date'], $data['game_date']);
                } else {
                    $existingHeroData[$hero] = $data;
                }
            }
            $heroData = $existingHeroData;
        }

        $mapData = $this->winLossBy($counted, 'game_map');

        if ($cachedData) {
            $existingMapData = json_decode($cachedData->map_data, true);
            foreach ($mapData as $map => $data) {
                if (isset($existingMapData[$map])) {
                    $existingMapData[$map]['wins'] += $data['wins'];
                    $existingMapData[$map]['losses'] += $data['losses'];
                    $existingMapData[$map]['games_played'] += $data['games_played'];
                    $existingMapData[$map]['game_date'] = max($existingMapData[$map]['game_date'], $data['game_date']);
                } else {
                    $existingMapData[$map] = $data;
                }
            }
            $mapData = $existingMapData;
        }

        // Bucket by UTC hour-of-week (0–167): (dayOfWeek-1)*24 + hourOfDay
        // The frontend shifts these buckets by the user's local timezone offset to get local days.
        $weekdayData = AnalyticalDb::rows('SELECT (toDayOfWeek(game_date) - 1) * 24 + toHour(game_date) AS bucket,
                countIf(winner = 1) AS wins, countIf(winner = 0) AS losses FROM hp.games WHERE '.$counted.' GROUP BY bucket')
            ->mapWithKeys(fn ($row) => [(int) $row->bucket => [
                'wins' => (int) $row->wins,
                'losses' => (int) $row->losses,
            ]])
            ->toArray();

        if ($cachedData && $cachedData->weekday_data) {
            $existingWeekdayData = json_decode($cachedData->weekday_data, true);
            foreach ($weekdayData as $bucket => $data) {
                if (isset($existingWeekdayData[$bucket])) {
                    $existingWeekdayData[$bucket]['wins'] += $data['wins'];
                    $existingWeekdayData[$bucket]['losses'] += $data['losses'];
                } else {
                    $existingWeekdayData[$bucket] = $data;
                }
            }
            $weekdayData = $existingWeekdayData;
        }

        if (! $cachedData) {
            $dataToSave = new ProfilePage;
            $dataToSave->blizz_id = $blizz_id;
            $dataToSave->region = $region;
            $dataToSave->game_type = $game_type;
            $dataToSave->season = $season;
            $dataToSave->cache_version = self::PROFILE_CACHE_VERSION;
        } else {
            $dataToSave = $cachedData;
        }

        foreach (array_keys($counters) as $column) {
            $dataToSave->{$column} += (int) $totals->{$column};
        }

        $dataToSave->account_level = $account_level;
        $dataToSave->latest_replayID = $latest_replayID;

        $dataToSave->matches = $matches;
        $dataToSave->hero_data = $heroData;
        $dataToSave->map_data = $mapData;
        $dataToSave->weekday_data = json_encode($weekdayData);

        if ($persist) {
            try {
                $dataToSave->save();
            } catch (UniqueConstraintViolationException) {
                // Another request inserted this row first; the caller reads theirs
            }
        }

        return $dataToSave;
    }

    /**
     * Column => its sum over the games on hp.games. Sums of only NULLs are 0, as COALESCE made them.
     *
     * @return array<string, string>
     */
    private function profileCounters(): array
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

        $roles = [
            'bruiser' => 'Bruiser',
            'support' => 'Support',
            'ranged_assassin' => 'Ranged Assassin',
            'melee_assassin' => 'Melee Assassin',
            'healer' => 'Healer',
            'tank' => 'Tank',
        ];

        foreach ($roles as $key => $role) {
            $counters["{$key}_wins"] = "countIf(winner = 1 AND role = '{$role}')";
            $counters["{$key}_losses"] = "countIf(winner = 0 AND role = '{$role}')";
        }

        // Solo queue is stored as 0 or 1.
        $stacks = [
            'one' => 'IN (0, 1)',
            'two' => '= 2',
            'three' => '= 3',
            'four' => '= 4',
            'five' => '= 5',
        ];

        foreach ($stacks as $key => $condition) {
            $counters["stack_{$key}_wins"] = "countIf(winner = 1 AND stack_size {$condition})";
            $counters["stack_{$key}_losses"] = "countIf(winner = 0 AND stack_size {$condition})";
        }

        return $counters;
    }

    private function winLossBy(string $where, string $column)
    {
        // Groups in the order MySQL first met them, reading the player's games hero by hero (by name), then by replayID.
        // Ties in the top-three lists keep this order.
        $heroOrder = 'indexOf(['.AnalyticalDb::ints($this->globalDataService->getHeroes()->pluck('id')->all()).'], hero)';

        return AnalyticalDb::rows("SELECT {$column} AS grouping_key, countIf(winner = 1) AS wins, countIf(winner = 0) AS losses,
                toString(max(game_date)) AS game_date FROM hp.games WHERE {$where} GROUP BY {$column} ORDER BY min(({$heroOrder}, replay_id))")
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

            foreach (['player', 'hero', 'role'] as $type) {
                $rating = $match["{$type}_conservative_rating"];
                $match["{$type}_conservative_rating"] = round($rating, 2);
                $match["{$type}_mmr"] = round(1800 + 40 * $rating);
                $match["{$type}_change"] = round($match["{$type}_change"], 2);
            }

            // A game whose MMR is not calculated yet has no map rating
            $mapRating = $match['map_conservative_rating'] ?? null;
            $match['map_mmr'] = $mapRating === null ? null : round(1800 + 40 * $mapRating);
            $match['map_change'] = $mapRating === null ? null : round($match['map_change'], 2);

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

    private function matchesHaveDetails($matches): bool
    {
        $matches = is_string($matches) ? json_decode($matches, true) : $matches;

        // Older caches lack the players, or their levels and MMR
        return collect($matches)->every(function ($match) {
            $match = (array) $match;

            return array_key_exists('players', $match)
                && array_key_exists('map_conservative_rating', $match)
                && (empty($match['players']) || array_key_exists('account_level', (array) $match['players'][0]));
        });
    }

    /**
     * Recent matches can be stored before their MMR is calculated, at 1800. Swaps in
     * the calculated ratings once they exist, so each is looked up until it lands
     * rather than on every load forever. Returns whether anything changed.
     */
    private function refreshPendingRatings($data, $blizz_id): bool
    {
        $matches = json_decode(is_string($data->matches) ? $data->matches : json_encode($data->matches), true) ?? [];
        $changed = false;

        foreach ($matches as $key => $match) {
            if (round(1800 + 40 * $match['player_conservative_rating']) != 1800) {
                continue;
            }

            $updated = $this->getUpdatedMMRValues($match['replayID'], $blizz_id);

            if (! $updated || round(1800 + 40 * $updated->player_conservative_rating) == 1800) {
                continue;
            }

            foreach (['player', 'hero', 'role', 'map'] as $type) {
                $matches[$key]["{$type}_conservative_rating"] = $updated->{"{$type}_conservative_rating"};
                $matches[$key]["{$type}_change"] = $updated->{"{$type}_change"};
            }

            $changed = true;
        }

        if ($changed) {
            $data->matches = json_encode($matches);
        }

        return $changed;
    }

    private function getUpdatedMMRValues($replayID, $blizz_id)
    {
        return AnalyticalDb::rows('SELECT player_conservative_rating, player_change, hero_conservative_rating, hero_change,
                role_conservative_rating, role_change, map_conservative_rating, map_change
            FROM hp.games WHERE replay_id = '.(int) $replayID.' AND blizz_id = '.(int) $blizz_id.' LIMIT 1')->first();
    }
}
