<?php

namespace App\Http\Controllers\V2\Global;

use App\Http\Controllers\Global\GlobalLeaderboardController as V1GlobalLeaderboardController;
use App\Models\BannedLeaderboardAccounts;
use App\Models\BattlenetAccount;
use App\Models\HeroesDataTalent;
use App\Models\LeaderboardPlayerRank;
use App\Rules\GameMapInputValidation;
use App\Rules\GameTypeInputValidation;
use App\Rules\HeroInputByIDValidation;
use App\Rules\RegionInputValidation;
use App\Rules\RoleInputValidation;
use App\Rules\SeasonInputValidation;
use App\Rules\StackSizeInputValidation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Validator;

/**
 * /Global/Leaderboard for the redesign: Hero, Role and Map boards can be grouped by Player Rank (Master first),
 * each rank by HP rating. Grouped by games played, and every other board, is V1's.
 */
class GlobalLeaderboardController extends V1GlobalLeaderboardController
{
    private const PLAYER_RANK_TIERS = [6 => 'Master', 5 => 'Diamond', 4 => 'Platinum', 3 => 'Gold', 2 => 'Silver', 1 => 'Bronze'];

    private const BOARD_STACK_SIZES = ['Solo' => 1, 'Duo' => 2, '3 Players' => 3, '4 Players' => 4, '5 Players' => 5, 'All' => 0];

    public function show(Request $request)
    {
        return parent::show($request)->with('leaderboardgroupby', $this->globalDataService->getLeaderboardGroupBy());
    }

    public function getLeaderboardData(Request $request)
    {
        if ($request['group_by'] !== 'rank' || ! in_array($request['type'], ['hero', 'role', 'map'], true)) {
            return parent::getLeaderboardData($request);
        }

        $validator = Validator::make($request->all(), [
            'season' => ['required', new SeasonInputValidation],
            'game_type' => ['required', 'string', new GameTypeInputValidation],
            'type' => 'required|in:hero,role,map',
            'groupsize' => ['required', new StackSizeInputValidation],
            'hero' => ['required_if:type,hero', 'nullable', new HeroInputByIDValidation],
            'map' => ['required_if:type,map', 'nullable', 'string', new GameMapInputValidation],
            'region' => ['sometimes', 'nullable', 'string', new RegionInputValidation],
            'role' => ['required_if:type,role', 'nullable', new RoleInputValidation],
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
        $gameType = $this->globalDataService->getGameTypeFilterValues($request['game_type']);
        $region = $this->globalDataService->getRegionFilterValues($request['region']);
        $typeNumber = match ($type) {
            'hero' => $request['hero'],
            'role' => $this->globalDataService->getMMRTypeValue($request['role']),
            // Brawl maps have no mmr_type_ids row, so no board
            'map' => $this->globalDataService->getMMRTypeValue($request['map']) ?? 0,
        };
        $groupsize = $season < 20 ? 0 : (self::BOARD_STACK_SIZES[$request['groupsize']] ?? -1);

        $data = LeaderboardPlayerRank::query()
            ->select('player_league_tier', 'rank', 'min_games_required', 'battletag', 'split_battletag', 'blizz_id', 'region', 'win_rate', 'games_played', 'conservative_rating', 'rating', 'normalized_rating', 'most_played_hero', 'level_one', 'level_four', 'level_seven', 'level_ten', 'level_thirteen', 'level_sixteen', 'level_twenty', 'hero_build_games_played')
            ->filterByGameType($gameType)
            ->filterBySeason($season)
            ->filterByType($typeNumber)
            ->filterByStackSize($groupsize)
            ->filterByRegion($region)
            ->orderByDesc('player_league_tier')
            ->orderBy('rank')
            ->get();

        $heroData = $this->globalDataService->getHeroes()->keyBy('id');
        // The board's own tier column: Hero, Role or Map MMR
        $rankTiers = $this->globalDataService->getRankTiers($gameType, $typeNumber);
        $talentData = Cache::store('lookups')->remember('heroes_data_talents_keyed', 3600, function () {
            return HeroesDataTalent::all()->keyBy('talent_id');
        });
        $patreonAccounts = BattlenetAccount::without(['patreonAccount', 'userSettings'])
            ->whereHas('patreonAccount', fn ($query) => $query->where('site_flair', 1))
            ->get(['blizz_id', 'region'])
            ->keyBy(fn ($a) => $a->blizz_id.'|'.$a->region);
        $bannedLeaderboardAccounts = BannedLeaderboardAccounts::where('season', $season)->get()->keyBy(fn ($b) => $b->blizz_id.'|'.$b->region);
        $authenticatedUser = Auth::user();
        $regionNames = $this->globalDataService->getRegionIDtoString();
        $talent = fn ($id) => $id ? ($talentData[$id] ?? null) : null;

        $seen = [];
        $rank = 0;

        // As the SL Rank board: rank runs on across the ranks, Master first
        return $data->map(function ($item) use (&$seen, &$rank, $heroData, $rankTiers, $talent, $type, $typeNumber, $patreonAccounts, $bannedLeaderboardAccounts, $authenticatedUser, $regionNames) {
            $key = $item->blizz_id.'|'.$item->region;

            if (isset($seen[$key]) || $bannedLeaderboardAccounts->has($key) || $this->globalDataService->isHiddenFrom($item->blizz_id, $item->region, $authenticatedUser)) {
                return null;
            }
            $seen[$key] = true;

            $item->rank = ++$rank;
            $item->leaderboard_group = 6 - $item->player_league_tier;
            $item->group_name = self::PLAYER_RANK_TIERS[$item->player_league_tier] ?? null;
            $item->patreon = $patreonAccounts->has($key) && ! $this->globalDataService->isFlairHidden('patreon', $item->blizz_id, $item->region);
            $item->hp_owner = $this->globalDataService->showOwnerFlair($item->blizz_id, $item->region);
            $item->mmr = round(1800 + 40 * $item->conservative_rating);
            $item->win_rate = round($item->win_rate, 2);
            $item->rating = round($item->rating, 2);
            $item->most_played_hero = $item->most_played_hero ? ($heroData[$item->most_played_hero] ?? null) : null;
            $item->tier = $this->globalDataService->calculateSubTier($rankTiers, $item->mmr);
            $item->tier_id = $this->globalDataService->calculateTierID($item->tier);
            $item->region_id = $item->region;
            $item->region = $regionNames[$item->region];

            foreach (['level_one', 'level_four', 'level_seven', 'level_ten', 'level_thirteen', 'level_sixteen', 'level_twenty'] as $level) {
                $item->{$level} = $talent($item->{$level});
            }

            $item->hero = $type == 'hero' ? $heroData[$typeNumber] : null;

            return $item;
        })->filter()->values();
    }
}
