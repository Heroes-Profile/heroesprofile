<?php

namespace App\Http\Controllers\V2\Global;

use App\Http\Controllers\Global\GlobalLeaderboardController as V1GlobalLeaderboardController;
use App\Models\BannedLeaderboardAccounts;
use App\Models\BattlenetAccount;
use App\Models\HeroesDataTalent;
use App\Models\Leaderboard;
use App\Models\LeaderboardPlayerRank;
use App\Models\MatchPredictionPlayerStat;
use App\Models\MatchPredictionSeason;
use App\Models\SeasonDate;
use App\Rules\GameMapInputValidation;
use App\Rules\GameTypeInputValidation;
use App\Rules\HeroInputByIDValidation;
use App\Rules\RegionInputValidation;
use App\Rules\RoleInputValidation;
use App\Rules\SeasonInputValidation;
use App\Rules\StackSizeInputValidation;
use App\Rules\TierInputByIDValidation;
use App\Services\GlobalQueryService;
use App\Support\GlobalCacheFreshness;
use App\Support\GlobalCacheWindow;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Validator;

/**
 * /Global/Leaderboard for the redesign. Every board takes one region or several (NA,EU). Hero, Role and Map
 * boards can be grouped by Player Rank (Master first), each rank by HP rating.
 */
class GlobalLeaderboardController extends V1GlobalLeaderboardController
{
    private const PLAYER_RANK_TIERS = [6 => 'Master', 5 => 'Diamond', 4 => 'Platinum', 3 => 'Gold', 2 => 'Silver', 1 => 'Bronze'];

    private const BOARD_STACK_SIZES = ['Solo' => 1, 'Duo' => 2, '3 Players' => 3, '4 Players' => 4, '5 Players' => 5, 'All' => 0];

    private const LEVELS = ['level_one', 'level_four', 'level_seven', 'level_ten', 'level_thirteen', 'level_sixteen', 'level_twenty'];

    // Match Prediction's games requirement, relaxed like CalculateLeaderboards' groups
    private const PREDICTION_START_GAMES = 20;

    private const PREDICTION_MIN_PLAYERS = 50;

    private const PREDICTION_MIN_GAMES = 5;

    private const REAL_RANK_LEAGUES = [1 => 'bronze', 2 => 'silver', 3 => 'gold', 4 => 'platinum', 5 => 'diamond', 6 => 'master'];

    private const REAL_RANK_LEAGUE_SIZE = 500;

    // V1's cached SL Rank boards, one per region, shared as they are: same key, same rows, same refresh
    private const REAL_RANK_CACHE_VERSION = 3;

    private const REAL_RANK_CACHE_TTL = 604800;

    private const REAL_RANK_FRESH_CURRENT = 600;

    private const REAL_RANK_FRESH_PAST = 86400;

    public function show(Request $request)
    {
        return parent::show($request)->with('leaderboardgroupby', $this->globalDataService->getLeaderboardGroupBy());
    }

    public function getLeaderboardData(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'season' => ['required', new SeasonInputValidation],
            'game_type' => ['required', 'string', new GameTypeInputValidation],
            'type' => 'required|in:match prediction,player,hero,role,map,sl rank',
            'groupsize' => ['required', new StackSizeInputValidation],
            'hero' => ['required_if:type,hero', 'nullable', new HeroInputByIDValidation],
            'map' => ['required_if:type,map', 'nullable', 'string', new GameMapInputValidation],
            // An array or NA,EU
            'region' => ['sometimes', 'nullable', new RegionInputValidation],
            'role' => ['required_if:type,role', 'nullable', new RoleInputValidation],
            'tierrank' => ['sometimes', 'nullable', new TierInputByIDValidation],
            'league' => 'sometimes|nullable|in:grandmaster,master,diamond,platinum,gold,silver,bronze',
        ]);

        if ($validator->fails()) {
            return [
                'data' => $request->all(),
                'errors' => $validator->errors()->all(),
                'status' => 'failure to validate inputs',
            ];
        }

        $type = $request['type'];
        $season = $request['season'];
        $regions = $this->regionIds($request['region']);

        if ($type == 'sl rank') {
            return $this->realRankBoard($season, $regions, $request['league']);
        }

        $gameType = $this->globalDataService->getGameTypeFilterValues($request['game_type']);

        if ($type == 'match prediction') {
            return $this->matchPredictionBoard($season, $gameType, $regions);
        }

        $typeNumber = match ($type) {
            'player' => $this->globalDataService->getMMRTypeValue($type),
            'hero' => $request['hero'],
            'role' => $this->globalDataService->getMMRTypeValue($request['role']),
            // Brawl maps have no mmr_type_ids row, so no board
            'map' => $this->globalDataService->getMMRTypeValue($request['map']) ?? 0,
        };
        $groupsize = $season < 20 ? 0 : (self::BOARD_STACK_SIZES[$request['groupsize']] ?? -1);
        $byPlayerRank = $request['group_by'] === 'rank' && in_array($type, ['hero', 'role', 'map'], true);

        $data = ($byPlayerRank ? LeaderboardPlayerRank::query() : Leaderboard::query())
            ->select('rank', $byPlayerRank ? 'player_league_tier' : 'leaderboard_group', 'min_games_required', 'battletag', 'split_battletag', 'blizz_id', 'region', 'win_rate', 'games_played', 'conservative_rating', 'rating', 'normalized_rating', 'most_played_hero', 'level_one', 'level_four', 'level_seven', 'level_ten', 'level_thirteen', 'level_sixteen', 'level_twenty', 'hero_build_games_played')
            ->filterByGameType($gameType)
            ->filterBySeason($season)
            ->filterByType($typeNumber)
            ->filterByStackSize($groupsize)
            ->when($regions, fn ($query) => $query->whereIn('region', $regions))
            ->when($byPlayerRank, fn ($query) => $query->orderByDesc('player_league_tier'))
            // Rank order keeps each group together and makes the rank shift for dropped accounts below correct
            ->orderBy('rank')
            ->get();

        $heroData = $this->globalDataService->getHeroes()->keyBy('id');
        // The board's own tier column: Player, Hero, Role or Map MMR
        $rankTiers = $this->globalDataService->getRankTiers($gameType, $typeNumber);
        $talentData = Cache::store('lookups')->remember('heroes_data_talents_keyed', 3600, function () {
            return HeroesDataTalent::all()->keyBy('talent_id');
        });
        $patreonAccounts = $this->patreonAccounts();
        $bannedLeaderboardAccounts = BannedLeaderboardAccounts::where('season', $season)->get()->keyBy(fn ($b) => $b->blizz_id.'|'.$b->region);
        $authenticatedUser = Auth::user();
        $regionNames = $this->globalDataService->getRegionIDtoString();
        $talent = fn ($id) => $id ? ($talentData[$id] ?? null) : null;
        $tierrank = $request['tierrank'];

        $seen = [];
        $rank = 0;
        $dropped = 0;

        return $data->map(function ($item) use (&$seen, &$rank, &$dropped, $byPlayerRank, $heroData, $rankTiers, $talent, $type, $typeNumber, $tierrank, $patreonAccounts, $bannedLeaderboardAccounts, $authenticatedUser, $regionNames) {
            $key = $item->blizz_id.'|'.$item->region;

            if (isset($seen[$key]) || $bannedLeaderboardAccounts->has($key) || $this->globalDataService->isHiddenFrom($item->blizz_id, $item->region, $authenticatedUser)) {
                // The ranks below close the gap
                $dropped++;

                return null;
            }
            $seen[$key] = true;

            $item->patreon = $patreonAccounts->has($key) && ! $this->globalDataService->isFlairHidden('patreon', $item->blizz_id, $item->region);
            $item->hp_owner = $this->globalDataService->showOwnerFlair($item->blizz_id, $item->region);
            $item->mmr = round(1800 + 40 * $item->conservative_rating);
            $item->win_rate = round($item->win_rate, 2);
            $item->rating = round($item->rating, 2);
            $item->most_played_hero = $item->most_played_hero ? ($heroData[$item->most_played_hero] ?? null) : null;
            $item->tier = $this->globalDataService->calculateSubTier($rankTiers, $item->mmr);
            $item->tier_id = $this->globalDataService->calculateTierID($item->tier);

            if ($tierrank && $tierrank != intval($item->tier_id)) {
                return null;
            }

            if ($byPlayerRank) {
                // As the SL Rank board: rank runs on across the ranks, Master first
                $item->rank = ++$rank;
                $item->leaderboard_group = 6 - $item->player_league_tier;
                $item->group_name = self::PLAYER_RANK_TIERS[$item->player_league_tier] ?? null;
            } else {
                $item->rank = $item->rank - $dropped;
            }

            $item->region_id = $item->region;
            $item->region = $regionNames[$item->region];

            foreach (self::LEVELS as $level) {
                $item->{$level} = $talent($item->{$level});
            }

            $item->hero = $type == 'hero' ? $heroData[$typeNumber] : null;

            return $item;
        })->filter()->values();
    }

    /** null for every region */
    private function regionIds($region): ?array
    {
        if (blank($region)) {
            return null;
        }

        return array_values(array_unique($this->globalDataService->getRegionFilterValues(is_array($region) ? $region : explode(',', $region))));
    }

    // Same rule as checkIfSiteFlair: only Patreon accounts with site flair enabled
    private function patreonAccounts(): Collection
    {
        return BattlenetAccount::without(['patreonAccount', 'userSettings'])
            ->whereHas('patreonAccount', fn ($query) => $query->where('site_flair', 1))
            ->get(['blizz_id', 'region'])
            ->keyBy(fn ($a) => $a->blizz_id.'|'.$a->region);
    }

    private function matchPredictionBoard($season, $gameType, ?array $regions)
    {
        $leaderboard = MatchPredictionPlayerStat::select('match_prediction_player_stats.battlenet_accounts_id', 'win', 'loss', 'games_played', 'win_rate', 'battletag', 'blizz_id', 'region')
            ->join('battlenet_accounts', 'battlenet_accounts.battlenet_accounts_id', '=', 'match_prediction_player_stats.battlenet_accounts_id')
            ->where('season', $season)
            ->where('game_type', $gameType)
            ->when($regions, fn ($query) => $query->whereIn('battlenet_accounts.region', $regions))
            ->get();

        $leaderboard->each(function ($item) {
            $item->rating = $item->win_rate;
        });

        $authenticatedUser = Auth::user();
        $players = $leaderboard->reject(fn ($item) => $this->globalDataService->isHiddenFrom($item->blizz_id, $item->region, $authenticatedUser))->values();

        // Like CalculateLeaderboards: start at 20 predictions and, while fewer than 50 players qualify, lower it
        // by one per week of the season down to 5. Each step is a group; a higher group always ranks above a lower one.
        $predictionSeason = MatchPredictionSeason::find($season);
        $weeks = 1;
        if ($predictionSeason) {
            $end = $predictionSeason->end_date ? Carbon::parse($predictionSeason->end_date) : Carbon::now();
            $weeks = max(1, intdiv((int) Carbon::parse($predictionSeason->start_date)->diffInDays($end, absolute: true), 7));
        }

        $requirements = [];
        $requirement = self::PREDICTION_START_GAMES;
        while (true) {
            $requirements[] = $requirement;
            $qualifying = $players->where('games_played', '>=', $requirement)->count();
            if ($qualifying >= self::PREDICTION_MIN_PLAYERS || $requirement <= self::PREDICTION_MIN_GAMES) {
                break;
            }
            $requirement = max($requirement - $weeks, self::PREDICTION_MIN_GAMES);
        }

        $ranked = $players->map(function ($item) use ($requirements) {
            $group = collect($requirements)->search(fn ($required) => $item->games_played >= $required);
            if ($group === false) {
                return null;
            }
            $item->leaderboard_group = $group;
            $item->min_games_required = $requirements[$group];

            return $item;
        })->filter()
            ->sort(fn ($a, $b) => [$a->leaderboard_group, $b->rating] <=> [$b->leaderboard_group, $a->rating])
            ->values();

        $regionNames = $this->globalDataService->getRegionIDtoString();
        $counter = 1;

        $ranked->each(function ($item) use (&$counter, $regionNames) {
            $item->rank = $counter;
            $item->split_battletag = explode('#', $item->battletag)[0];
            $item->region_id = $item->region;
            $item->region = $regionNames[$item->region];
            $counter++;
            unset($item->battlenet_accounts_id);
        });

        return $ranked;
    }

    /**
     * V1's SL Rank board for several regions: each region's cached board, merged into board order. Each region's
     * board holds the divisions that reach its own top 500, so together they hold the merged top 500.
     */
    private function realRankBoard($season, ?array $regions, $league = null)
    {
        $seasonDates = SeasonDate::find($season);
        if (! $seasonDates) {
            return [];
        }

        $minGames = $this->realRankMinGames($seasonDates);

        $rows = collect($regions ?? [null])
            ->flatMap(fn ($region) => $this->realRankRows($seasonDates, $region))
            ->when($regions !== null && count($regions) > 1, fn ($rows) => $rows->sort(fn ($a, $b) => $this->compareRealRanks($a, $b)));

        $patreonAccounts = $this->patreonAccounts();
        $authenticatedUser = Auth::user();
        $regionNames = $this->globalDataService->getRegionIDtoString();

        $rank = 0;

        return $rows
            ->reject(fn ($row) => $this->globalDataService->isHiddenFrom($row['blizz_id'], $row['region'], $authenticatedUser))
            // Top 500 per league; rows are already in board order
            ->groupBy('league_tier')
            ->flatMap(fn ($league) => $league->take(self::REAL_RANK_LEAGUE_SIZE))
            ->map(function ($row) use (&$rank, $patreonAccounts, $regionNames, $minGames) {
                $key = $row['blizz_id'].'|'.$row['region'];

                return array_merge($row, [
                    'rank' => ++$rank,
                    // Groups by league, Master first: 0 Master ... 5 Bronze
                    'leaderboard_group' => 6 - $row['league_tier'],
                    'group_name' => ucfirst(self::REAL_RANK_LEAGUES[$row['league_tier']]),
                    'min_games' => $minGames,
                    'split_battletag' => explode('#', $row['battletag'])[0],
                    'region_id' => $row['region'],
                    'region' => $regionNames[$row['region']],
                    'patreon' => $patreonAccounts->has($key) && ! $this->globalDataService->isFlairHidden('patreon', $row['blizz_id'], $row['region']),
                    'hp_owner' => $this->globalDataService->showOwnerFlair($row['blizz_id'], $row['region']),
                ]);
            })
            // After ranking so ranks stay board-wide; Master includes Grandmasters
            ->when($league, fn ($board) => $board->filter(fn ($row) => $league === 'grandmaster'
                ? $row['grandmaster']
                : self::REAL_RANK_LEAGUES[$row['league_tier']] === $league))
            ->values();
    }

    /** One region's board rows (null: every region), from V1's cache, built or refreshed in the background as V1 does */
    private function realRankRows(SeasonDate $seasonDates, ?int $region): array
    {
        $cacheKey = 'real_rank_leaderboard|v'.self::REAL_RANK_CACHE_VERSION.'|'.$seasonDates->id.'|'.$region;
        $parameters = ['season' => (int) $seasonDates->id, 'region' => $region];
        $window = $seasonDates->id == SeasonDate::max('id')
            ? new GlobalCacheWindow(self::REAL_RANK_CACHE_TTL, self::REAL_RANK_FRESH_CURRENT)
            : new GlobalCacheWindow(self::REAL_RANK_CACHE_TTL, self::REAL_RANK_FRESH_PAST);
        $cache = Cache::store('database');

        // Local shares prod's cache table, so only production caches
        $rows = $this->globalDataService->usesProductionCaching() ? $cache->get($cacheKey) : null;
        $stale = $rows !== null && GlobalCacheFreshness::isStale($cacheKey, $window);

        if ($rows === null || ($stale && ! $this->globalDataService->isGlobalAsyncEnabled())) {
            $rows = $this->executeRealRankBoard(new Request($parameters));

            if ($this->globalDataService->usesProductionCaching()) {
                $cache->put($cacheKey, $rows, $window->ttl);
                GlobalCacheFreshness::stamp($cacheKey, $window->ttl);
            }
        } elseif ($stale) {
            app(GlobalQueryService::class)->dispatchIfNotPending($cacheKey, V1GlobalLeaderboardController::class, 'executeRealRankBoard', $parameters, $window->ttl);
        }

        return $rows;
    }

    // The Player leaderboard's requirement: 5 games per week of the season so far (a past season's full length)
    private function realRankMinGames(SeasonDate $seasonDates): int
    {
        $weeks = $seasonDates->id == SeasonDate::max('id')
            ? $this->globalDataService->getWeeksSinceSeasonStart()
            : max(1, (int) round((int) Carbon::parse($seasonDates->start_date)->diffInDays(Carbon::parse($seasonDates->end_date), absolute: true) / 7));

        return $weeks * 5;
    }

    // V1's board order: league, Grandmasters by ladder position, division, games requirement, win rate or games, read count
    private function compareRealRanks(array $a, array $b): int
    {
        $score = fn ($row) => $row['eligible'] ? ($row['win_rate'] ?? 0) : $row['games_played'];

        return [$b['grandmaster'], $b['league_tier']] <=> [$a['grandmaster'], $a['league_tier']]
            ?: ($a['grandmaster'] ? ($a['ladder_position'] ?? 1000) <=> ($b['ladder_position'] ?? 1000) : 0)
            ?: ($a['grandmaster'] ? strcmp((string) ($b['last_seen'] ?? ''), (string) ($a['last_seen'] ?? '')) : 0)
            ?: ($a['division'] ?? 0) <=> ($b['division'] ?? 0)
            ?: $b['eligible'] <=> $a['eligible']
            ?: $score($b) <=> $score($a)
            ?: $b['read_count'] <=> $a['read_count'];
    }
}
