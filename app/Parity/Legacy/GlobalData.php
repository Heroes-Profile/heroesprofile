<?php

/*
 * Frozen copies of the GlobalDataService methods as they read MySQL before the analyticaldb port, for
 * php artisan analyticaldb:parity. Uncached where the original cached. Delete with the parity command.
 */

namespace App\Parity\Legacy;

use App\Models\GameType;
use App\Models\GlobalHeroStats;
use App\Models\Player;
use App\Models\Replay;
use App\Models\SeasonGameVersion;
use App\Services\GlobalDataService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class GlobalData extends GlobalDataService
{
    public function getAllHeroesGlobalWinRates(Request $request)
    {
        return $this->executeAllHeroesGlobalWinRates($request);
    }

    public function canViewMatchReplay(int $replayID): bool
    {
        $gameType = Replay::where('replayID', $replayID)->value('game_type');

        if ($gameType === null) {
            return false;
        }

        if ((int) $gameType !== 0) {
            return true;
        }

        return $this->canViewCustomMatch($replayID);
    }

    public function canViewCustomMatch(int $replayID): bool
    {
        if (! Auth::check()) {
            return false;
        }

        $user = Auth::user();

        $customgames = $user->userSettings->firstWhere('setting', 'customgames');

        if (! $customgames || $customgames->value != 1) {
            return false;
        }

        return Player::query()
            ->join('replay', 'player.replayID', '=', 'replay.replayID')
            ->where('player.replayID', $replayID)
            ->where('player.blizz_id', $user->blizz_id)
            ->where('replay.region', $user->region)
            ->exists();
    }

    public function getMaxReplayId(): int
    {
        return (int) (Replay::max('replayID') ?? 0);
    }

    public function getLatestGameDate()
    {
        return Replay::where('game_date', '<=', now())
            ->orderByDesc('game_date')
            ->value('game_date');
    }

    /**
     * Hero bans for a match, grouped by team and resolved to hero records.
     *
     * `$schema` because esports matches live in sibling schemas; the public API
     * only ever asks for the default one.
     */
    public function getReplayBans($replayID, $schema = 'heroesprofile')
    {
        $heroData = $this->getHeroesByID();

        return DB::table($schema.'.replay_bans')
            ->select('team', 'hero')
            ->where('replayID', $replayID)
            ->orderBy('ban_id')
            ->get()
            ->groupBy('team')
            ->map(function ($teamGroup) use ($heroData) {
                return $teamGroup->map(function ($replayBan) use ($heroData) {
                    $replayBan->hero = $heroData[$replayBan->hero] ?? $replayBan->hero;

                    return $replayBan;
                });
            });
    }

    /**
     * The draft in the order it happened — every ban and pick, one row per action.
     *
     * `type` is a varchar of `0` or `1` in the table; it is reported as `Ban` or
     * `Pick` here, matching what the match page shows for the same rows.
     *
     * `player_slot` is passed through as stored. It does not mean the same thing
     * for both kinds of row — bans carry a team, picks carry the drafting player's
     * slot — so it is left as the number it is rather than given a name that would
     * be wrong half the time.
     */
    public function getReplayDraftOrder($replayID, $schema = 'heroesprofile')
    {
        $heroData = $this->getHeroesByID();

        return DB::table($schema.'.replay_draft_order')
            ->select('pick_number', 'type', 'player_slot', 'hero')
            ->where('replayID', $replayID)
            ->orderBy('pick_number')
            ->get()
            ->map(function ($row) use ($heroData) {
                $row->type = (int) $row->type === 0 ? 'Ban' : 'Pick';
                // Hero 0 is a slot that timed out without a selection.
                $row->hero = $row->hero == 0 ? null : ($heroData[$row->hero] ?? $row->hero);

                return $row;
            });
    }

    public function executeAllHeroesGlobalWinRates(Request $request)
    {
        $data = GlobalHeroStats::query()
            ->join('heroesprofile.heroes as heroes', 'heroes.id', '=', 'global_hero_stats.hero')
            ->select('heroes.name', 'heroes.short_name', 'heroes.id as hero_id', 'global_hero_stats.win_loss', 'heroes.new_role as role')
            ->selectRaw('SUM(global_hero_stats.games_played) as games_played')
            ->filterByGameVersion(SeasonGameVersion::whereIn('game_version', $this->getTimeframeFilterValues($request['timeframe_type'], $request['timeframe']))->pluck('id')->toArray())
            ->filterByGameType($this->getGameTypeFilterValues($request['game_type']))
            ->filterByLeagueTier($request['league_tier'])
            ->filterByHeroLeagueTier($request['hero_league_tier'])
            ->filterByRoleLeagueTier($request['role_league_tier'])
            ->filterByGameMap($this->getGameMapFilterValues($request['game_map']))
            ->filterByHeroLevel($request['hero_level'])
            ->excludeMirror($request['mirror'])
            ->filterByRegion($this->getRegionFilterValues($request['region']))
            ->groupBy('global_hero_stats.hero', 'global_hero_stats.win_loss')
            ->get();

        $sorted = $data->sortBy(function ($item) {
            return [$item->name, $item->win_loss];
        })->values();

        return $this->combineData($sorted);
    }

    /** Never production caching: answers come straight from MySQL */
    public function usesProductionCaching(): bool
    {
        return false;
    }

    /**
     * Newest replay the player has for these filters, used to tell whether a cached
     * profile page is stale. Uncached.
     */
    public function latestPlayerReplayId($blizz_id, $region, $game_type, $season, $startDate = null, $endDate = null): ?int
    {
        $gameTypeIds = $game_type
            ? GameType::whereIn('short_name', (array) $game_type)->pluck('type_id')->toArray()
            : null;

        return DB::table('replay')
            ->join('player', 'player.replayID', '=', 'replay.replayID')
            ->where('player.blizz_id', $blizz_id)
            ->where('replay.region', $region)
            ->when($gameTypeIds, fn ($q) => $q->whereIn('game_type', $gameTypeIds))
            ->tap(function ($q) use ($season, $startDate, $endDate) {
                $this->applySeasonsOrDateRange($q, $season, $startDate, $endDate);
            })
            ->tap(fn ($q) => $this->excludeDuplicateReplays($q))
            ->max('replay.replayID');
    }
}
