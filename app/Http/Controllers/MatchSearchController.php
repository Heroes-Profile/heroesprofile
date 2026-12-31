<?php

namespace App\Http\Controllers;

use App\Models\Battletag;
use App\Models\BattletagNotAllowedDownloadReplay;
use App\Models\GameType;
use App\Models\LeagueTier;
use App\Models\Map;
use App\Models\MMRTypeID;
use App\Models\SeasonGameVersion;
use App\Rules\DateInputValidation;
use App\Rules\GameMapInputValidation;
use App\Rules\GameTypeInputValidation;
use App\Rules\RegionInputValidation;
use App\Rules\TimeframeMinorInputValidation;
use App\Services\EsportsMatchSearch;
use App\Support\AnalyticalDb;
use App\Support\GameLength;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Validator;

class MatchSearchController extends Controller
{
    private const PAGE_SIZE = 100;

    private const CHUNK_SIZE = 250000;

    private const TIME_BUDGET_SECONDS = 5;

    // Unranked Draft, Hero League and Team League have no games in the search window
    private const GAME_TYPES = ['qm', 'sl', 'ar'];

    /** What the page needs beyond what the dashboard has, for its cards there. */
    public function board(): JsonResponse
    {
        return response()->json([
            'game_versions' => array_values($this->searchableGameVersions()),
            'game_types' => self::GAME_TYPES,
            'esports' => app(EsportsMatchSearch::class)->options(),
            'oldestdate' => $this->searchWindowStart(),
        ]);
    }

    public function show(Request $request)
    {
        $filters = $this->globalDataService->getFilterData();
        $filters->timeframes = $filters->timeframes->whereIn('code', $this->searchableGameVersions())->values();
        $filters->game_types_full = $filters->game_types_full->whereIn('code', self::GAME_TYPES)->values();
        $filters->esports = app(EsportsMatchSearch::class)->options();

        return view('matchSearch')->with([
            'bladeGlobals' => $this->globalDataService->getBladeGlobals(),
            'filters' => $filters,
            'gametypedefault' => self::GAME_TYPES,
            'oldestdate' => $this->searchWindowStart(),
            'advancedfiltering' => $this->globalDataService->getAdvancedFilterShowDefault(),
            'playermatchtablestyle' => $this->globalDataService->getPlayerMatchStyle(),
            'analyticsCutover' => config('analytics.cutover'),
            'replayDownloadBlocked' => Auth::check() && BattletagNotAllowedDownloadReplay::where('battletag', Auth::user()->battletag)->exists(),
        ]);
    }

    public function getData(Request $request)
    {
        $validator = Validator::make($request->all(), [
            // A list, so the per-item rule below always applies; a plain string skipped it.
            'game_type' => ['required', 'array', new GameTypeInputValidation],
            'game_type.*' => 'in:'.implode(',', self::GAME_TYPES),
            'game_map' => ['sometimes', 'nullable', new GameMapInputValidation],
            'region' => ['sometimes', 'nullable', new RegionInputValidation],
            'game_version' => ['sometimes', 'nullable', new TimeframeMinorInputValidation('minor')],
            'start_date' => ['sometimes', 'nullable', new DateInputValidation],
            'end_date' => ['sometimes', 'nullable', new DateInputValidation],
            'heroes' => 'sometimes|nullable|array|max:10',
            'heroes.*' => 'integer',
            'heroes_match' => 'sometimes|nullable|in:any,all',
            'player_mmr_min' => 'sometimes|nullable|integer',
            'player_mmr_max' => 'sometimes|nullable|integer',
            'hero_mmr_min' => 'sometimes|nullable|integer',
            'hero_mmr_max' => 'sometimes|nullable|integer',
            'role_mmr_min' => 'sometimes|nullable|integer',
            'role_mmr_max' => 'sometimes|nullable|integer',
            'map_mmr_min' => 'sometimes|nullable|integer',
            'map_mmr_max' => 'sometimes|nullable|integer',
            'player_rank' => 'sometimes|nullable|array',
            'player_rank.*' => 'integer',
            'hero_rank' => 'sometimes|nullable|array',
            'hero_rank.*' => 'integer',
            'role_rank' => 'sometimes|nullable|array',
            'role_rank.*' => 'integer',
            'map_rank' => 'sometimes|nullable|array',
            'map_rank.*' => 'integer',
            'players' => 'sometimes|nullable|array|max:10',
            'players.*.blizz_id' => 'required|integer',
            'players.*.region' => 'required|integer|in:1,2,3,5',
            'players_match' => 'sometimes|nullable|in:any,all',
            'before_replayID' => 'sometimes|nullable|integer|min:1',
            // Esports leagues to search instead of the site's replays, and where the last page ended
            'esports' => 'sometimes|nullable|array',
            'esports.*' => 'string|max:100',
            'esports_before' => 'sometimes|nullable|date',
        ]);

        if ($validator->fails()) {
            return [
                'data' => $request->all(),
                'errors' => $validator->errors()->all(),
                'status' => 'failure to validate inputs',
            ];
        }

        $players = collect($request['players'] ?? []);

        // The picker never offers these, so this only catches a hand-built request
        if ($players->isNotEmpty() && $this->containsRestrictedPlayer($players)) {
            return [
                'data' => $request->all(),
                'errors' => ['One or more of those players cannot be searched for.'],
                'status' => 'failure to validate inputs',
            ];
        }

        // Esports leagues picked: only their games, a page at a time by date. They have no game type,
        // patch, HP MMR or rank, so those filters don't apply
        $esports = array_values(array_filter((array) $request['esports'], 'is_string'));
        if ($esports) {
            $rows = app(EsportsMatchSearch::class)->search($request, $esports, $request['esports_before'], self::PAGE_SIZE + 1);
            $more = count($rows) > self::PAGE_SIZE;
            $rows = array_slice($rows, 0, self::PAGE_SIZE);

            return [
                'data' => $rows,
                'next_before_replayID' => null,
                // Send back as esports_before for the next page; null once there are no more
                'esports_before' => $more ? end($rows)['game_date'] : null,
                'page_full' => $more,
                'searched_back_to' => null,
                'oldest_date' => $this->searchWindowStart(),
            ];
        }

        // Walk replayIDs newest first in blocks, so a rare search returns what it has
        // after a few seconds instead of scanning two seasons in one query
        $floor = $this->windowStartReplayID();
        $upper = $request['before_replayID'] ? $request['before_replayID'] - 1
            : (int) AnalyticalDb::rows('SELECT replay_id FROM hp.games ORDER BY replay_id DESC LIMIT 1')->first()?->replay_id;
        $started = microtime(true);
        $replayIDs = [];
        $nextBefore = null;

        while ($upper >= $floor) {
            $lower = max($floor, $upper - self::CHUNK_SIZE + 1);
            $replayIDs = array_merge($replayIDs, $this->matchingReplayIDs($request, $players, $lower, $upper, self::PAGE_SIZE - count($replayIDs)));

            if (count($replayIDs) >= self::PAGE_SIZE) {
                $nextBefore = end($replayIDs);
                break;
            }

            $upper = $lower - 1;

            if ($upper >= $floor && microtime(true) - $started >= self::TIME_BUDGET_SECONDS) {
                $nextBefore = $lower;
                break;
            }
        }

        return [
            'data' => $this->describeReplays($replayIDs),
            // Send back as before_replayID to carry on; null once the window is fully searched
            'next_before_replayID' => $nextBefore,
            'page_full' => count($replayIDs) >= self::PAGE_SIZE,
            'searched_back_to' => $nextBefore ? AnalyticalDb::rows('SELECT toString(game_date) AS game_date FROM hp.games WHERE replay_id >= '.(int) $nextBefore
                .' ORDER BY replay_id LIMIT 1')->first()?->game_date : null,
            'oldest_date' => $this->searchWindowStart(),
        ];
    }

    /**
     * Newest first. Every filter narrows; several heroes or players match a replay
     * containing any one of them.
     */
    private function matchingReplayIDs(Request $request, $players, int $lowerReplayID, int $upperReplayID, int $limit): array
    {
        $gameTypes = GameType::whereIn('short_name', (array) $request['game_type'])->pluck('type_id')->toArray();
        $gameMaps = $request['game_map'] ? Map::whereIn('name', (array) $request['game_map'])->pluck('map_id')->toArray() : null;
        $regions = $request['region'] ? $this->globalDataService->getRegionFilterValues((array) $request['region']) : null;
        $heroes = $request['heroes'];

        // HP MMR on the page is 1800 + 40 × the stored rating
        $ratingRanges = [];
        foreach (['player', 'hero', 'role', 'map'] as $type) {
            foreach (['min' => '>=', 'max' => '<='] as $bound => $operator) {
                $value = $request[$type.'_mmr_'.$bound];
                if (! is_null($value)) {
                    $ratingRanges[] = $type.'_conservative_rating '.$operator.' '.self::float(($value - 1800) / 40);
                }
            }
        }

        $where = ['replay_id BETWEEN '.$lowerReplayID.' AND '.$upperReplayID,
            "game_date >= '".$this->searchWindowStart()."'", 'is_duplicate = 0'];
        $where[] = $gameTypes ? 'game_type IN ('.AnalyticalDb::ints($gameTypes).')' : '0';
        if ($gameMaps) {
            $where[] = 'game_map IN ('.AnalyticalDb::ints($gameMaps).')';
        }
        if ($regions) {
            $where[] = 'region IN ('.AnalyticalDb::ints($regions).')';
        }
        if ($request['game_version']) {
            $versionIds = SeasonGameVersion::whereIn('game_version', (array) $request['game_version'])->pluck('id')->all();
            $where[] = $versionIds ? 'game_version_id IN ('.AnalyticalDb::ints($versionIds).')' : '0';
        }
        if ($request['start_date']) {
            $where[] = "game_date >= '".Carbon::parse($request['start_date'])->toDateTimeString()."'";
        }
        if ($request['end_date']) {
            $where[] = "game_date < '".Carbon::parse($request['end_date'])->addDay()->toDateString()."'";
        }

        // Conditions on one player row of the game: countIf(...) > 0 means some player meets it
        $having = [];
        if ($heroes && count($heroes) > 1 && $request['heroes_match'] === 'all') {
            // AND: a player on each chosen hero, each meeting every rating range and rank
            foreach ($heroes as $hero) {
                $having[] = 'countIf('.$this->playerCondition($request, [$hero], $ratingRanges, $gameTypes).') > 0';
            }
        } elseif ($heroes || $ratingRanges || $request['player_rank'] || $request['hero_rank'] || $request['role_rank'] || $request['map_rank']) {
            // OR: one player, on any chosen hero if there are some, meeting every rating range and rank
            $having[] = 'countIf('.$this->playerCondition($request, $heroes, $ratingRanges, $gameTypes).') > 0';
        }

        if ($players->isNotEmpty()) {
            $pairs = $players->map(fn ($player) => '('.(int) $player['blizz_id'].', '.(int) $player['region'].')')->implode(', ');
            // The players' own games first, from the by_player projection
            $where[] = 'replay_id IN (SELECT replay_id FROM hp.games WHERE (blizz_id, region) IN ('.$pairs.') AND replay_id BETWEEN '.$lowerReplayID.' AND '.$upperReplayID.')';
            if ($request['players_match'] === 'all') {
                foreach ($players as $player) {
                    $having[] = 'countIf(blizz_id = '.(int) $player['blizz_id'].' AND region = '.(int) $player['region'].') > 0';
                }
            }
        }

        return AnalyticalDb::rows('SELECT replay_id FROM hp.games WHERE '.implode(' AND ', $where).' GROUP BY replay_id'
            .($having ? ' HAVING '.implode(' AND ', $having) : '').' ORDER BY replay_id DESC LIMIT '.max(0, $limit))
            ->pluck('replay_id')->map(fn ($id) => (int) $id)->all();
    }

    private static function float(float $value): string
    {
        return rtrim(rtrim(sprintf('%.10F', $value), '0'), '.');
    }

    /**
     * Lowest replayID among games in the search window, so the scan can stop there.
     *
     * Taken from the window's first week rather than all of it: a game played later
     * is uploaded later, after that week's uploads, so its replayID is higher anyway.
     * Reading the whole window would cost millions of index entries.
     */
    private function windowStartReplayID(): int
    {
        $windowStart = $this->searchWindowStart();

        return (int) Cache::remember('match_search_window_start_replay|'.$windowStart, 86400, function () use ($windowStart) {
            return (int) AnalyticalDb::rows("SELECT min(replay_id) AS first FROM hp.games WHERE game_date >= '".$windowStart
                ."' AND game_date < '".Carbon::parse($windowStart)->addDays(7)->toDateString()."'")->first()?->first;
        });
    }

    /**
     * One player row in the replay: on one of `$heroes` (if given), within every rating range and rank. A SQL condition
     * on hp.games' row.
     */
    private function playerCondition(Request $request, ?array $heroes, array $ratingRanges, array $gameTypes): string
    {
        $parts = $ratingRanges;
        if ($heroes) {
            $parts[] = 'hero IN ('.AnalyticalDb::ints($heroes).')';
        }
        if ($request['player_rank']) {
            $parts[] = $this->rankTier('player_conservative_rating', $request['player_rank'], $gameTypes, [10000 => null]);
        }
        // Hero boundaries are per hero, so only the chosen heroes are looked up
        if ($request['hero_rank'] && $heroes) {
            $parts[] = $this->rankTier('hero_conservative_rating', $request['hero_rank'], $gameTypes,
                collect($heroes)->mapWithKeys(fn ($hero) => [$hero => 'hero = '.(int) $hero])->all());
        }
        if ($request['role_rank']) {
            $roleTypes = $this->globalDataService->getHeroes()->pluck('new_role')->unique()
                ->mapWithKeys(fn ($role) => [MMRTypeID::filterByName($role)->value('mmr_type_id') => "role = '".str_replace(['\\', "'"], ['\\\\', "\\'"], $role)."'"])
                ->all();
            $parts[] = $this->rankTier('role_conservative_rating', $request['role_rank'], $gameTypes, $roleTypes);
        }
        // Map boundaries are per map: the chosen maps, or every non-brawl map
        if ($request['map_rank']) {
            $maps = Map::where('type', '!=', 'brawl')
                ->when($request['game_map'], fn ($query) => $query->whereIn('name', (array) $request['game_map']))
                ->get(['map_id', 'name']);
            $mapTypes = MMRTypeID::whereIn('name', $maps->pluck('name'))->pluck('mmr_type_id', 'name');
            $parts[] = $this->rankTier('map_conservative_rating', $request['map_rank'], $gameTypes,
                $maps->filter(fn ($map) => isset($mapTypes[$map->name]))
                    ->mapWithKeys(fn ($map) => [$mapTypes[$map->name] => 'game_map = '.(int) $map->map_id])
                    ->all());
        }

        return $parts ? '('.implode(') AND (', $parts).')' : '1';
    }

    /**
     * Rating within any chosen tier, using that game type's current boundaries.
     *
     * @param  array  $mmrTypes  league_breakdowns type => the SQL condition that selects the rows it applies to, or null for every row
     */
    private function rankTier(string $ratingColumn, array $tierIds, array $gameTypes, array $mmrTypes): string
    {
        $tierNames = LeagueTier::whereIn('tier_id', $tierIds)->pluck('name')->map(fn ($name) => strtolower($name));

        $ranges = [];
        foreach ($gameTypes as $gameType) {
            foreach ($mmrTypes as $mmrType => $scope) {
                $tiers = $this->globalDataService->getRankTiers($gameType, $mmrType);

                foreach ($tierNames as $tierName) {
                    if (! isset($tiers[$tierName])) {
                        continue;
                    }

                    $min = $tiers[$tierName]['min_mmr'];
                    $max = $tiers[$tierName]['max_mmr'];
                    $range = ['game_type = '.(int) $gameType];
                    if ($scope) {
                        $range[] = $scope;
                    }
                    // HP MMR is 1800 + 40 × the stored rating; Bronze has no floor, Master no ceiling
                    if ($min > 0) {
                        $range[] = $ratingColumn.' >= '.self::float(($min - 1800) / 40);
                    }
                    if ($max !== '') {
                        $range[] = $ratingColumn.' < '.self::float(($max - 1800) / 40);
                    }
                    $ranges[] = implode(' AND ', $range);
                }
            }
        }

        // No boundaries found means nothing can be in the tier
        return $ranges ? '('.implode(') OR (', $ranges).')' : '0';
    }

    private function describeReplays(array $replayIDs): array
    {
        if (empty($replayIDs)) {
            return [];
        }

        $gameTypes = $this->globalDataService->getGameTypeIDtoString();
        $maps = Map::all()->keyBy('map_id');
        $heroes = $this->globalDataService->getHeroes()->keyBy('id');
        $regions = $this->globalDataService->getRegionIDtoString();

        // Same player fields as the match history's players column, plus each player's score for the team totals.
        // Players need a battletags row, as MySQL's join did; rows in the order of its replay/player index.
        $ids = AnalyticalDb::ints($replayIDs);
        $players = AnalyticalDb::rows('SELECT replay_id AS replayID, blizz_id, hero, team, winner, party, hero_level, mastery_taunt,
                player_conservative_rating, battletag AS player_id, kills, deaths, assists
            FROM hp.games WHERE replay_id IN ('.$ids.') ORDER BY replay_id, battletag, hero');
        $battletags = Battletag::whereIn('player_id', $players->pluck('player_id')->unique()->all())
            ->get(['player_id', 'battletag', 'account_level'])->keyBy('player_id');
        $players = $players->filter(fn ($player) => $battletags->has($player->player_id))
            ->map(fn ($player) => (object) [
                'replayID' => $player->replayID, 'blizz_id' => $player->blizz_id, 'hero' => $player->hero, 'team' => $player->team,
                'winner' => $player->winner, 'party' => $player->party, 'hero_level' => $player->hero_level,
                'mastery_taunt' => $player->mastery_taunt, 'player_conservative_rating' => $player->player_conservative_rating,
                'battletag' => $battletags[$player->player_id]->battletag, 'account_level' => $battletags[$player->player_id]->account_level,
                'kills' => $player->kills, 'deaths' => $player->deaths, 'assists' => $player->assists,
            ])
            ->groupBy('replayID');

        $versions = SeasonGameVersion::pluck('game_version', 'id');

        return AnalyticalDb::rows('SELECT replay_id AS replayID, toString(any(game_date)) AS game_date, any(game_type) AS game_type,
                any(game_map) AS game_map, any(game_length) AS game_length, any(region) AS region, any(game_version_id) AS game_version_id,
                toString(any(date_added)) AS date_added
            FROM hp.games WHERE replay_id IN ('.$ids.') GROUP BY replay_id ORDER BY replay_id DESC')
            ->map(function ($replay) use ($versions) {
                $replay->game_version = $versions[$replay->game_version_id] ?? null;

                return $replay;
            })
            ->map(function ($replay) use ($players, $gameTypes, $maps, $heroes, $regions) {
                $replayPlayers = $players[$replay->replayID] ?? collect();
                $winningTeam = $replayPlayers->firstWhere('winner', 1)?->team;

                $formatted = $this->globalDataService->formatMatchPlayers(
                    $replayPlayers->map(fn ($player) => collect((array) $player)->except(['winner', 'kills', 'deaths', 'assists'])->all())->all(),
                    null,
                    $replay->region,
                    $heroes
                );

                return [
                    'replayID' => $replay->replayID,
                    'game_date' => $replay->game_date,
                    'game_type' => $gameTypes[$replay->game_type] ?? null,
                    'game_map' => $maps[$replay->game_map] ?? null,
                    'game_length' => GameLength::played($replay->game_length, $replay->game_type),
                    'region' => $regions[$replay->region] ?? null,
                    'game_version' => $replay->game_version,
                    'winner' => $winningTeam,
                    'downloadable' => $this->globalDataService->replayFileIsRetained($replay->date_added),
                    'heroes' => [
                        $replayPlayers->where('team', 0)->map(fn ($player) => $heroes[$player->hero] ?? null)->filter()->values(),
                        $replayPlayers->where('team', 1)->map(fn ($player) => $heroes[$player->hero] ?? null)->filter()->values(),
                    ],
                    // Per team, keyed by team number
                    'players' => collect($formatted)->keyBy(fn ($team) => $team[0]['team'] ?? 0)->all(),
                    'totals' => collect([0, 1])->mapWithKeys(fn ($team) => [$team => [
                        'kills' => (int) $replayPlayers->where('team', $team)->sum('kills'),
                        'deaths' => (int) $replayPlayers->where('team', $team)->sum('deaths'),
                        'assists' => (int) $replayPlayers->where('team', $team)->sum('assists'),
                    ]])->all(),
                ];
            })
            ->all();
    }

    private function containsRestrictedPlayer($players): bool
    {
        return $players->contains(fn ($player) => $this->globalDataService->isRestrictedAccount($player['blizz_id'], $player['region']));
    }

    /**
     * Patches that were live at some point in the search window: everything added since
     * it opened, plus whichever patch was already live when it did.
     */
    private function searchableGameVersions(): array
    {
        $windowStart = $this->searchWindowStart();

        $liveAtStart = SeasonGameVersion::where('patch_release_date', '<', $windowStart)
            ->orderByDesc('patch_release_date')
            ->value('game_version');

        return SeasonGameVersion::where('patch_release_date', '>=', $windowStart)
            ->pluck('game_version')
            ->when($liveAtStart, fn ($versions) => $versions->push($liveAtStart))
            ->all();
    }

    private function searchWindowStart(): string
    {
        $seasons = $this->globalDataService->getSeasonsData();

        return ($seasons[1] ?? $seasons[0])->start_date;
    }
}
