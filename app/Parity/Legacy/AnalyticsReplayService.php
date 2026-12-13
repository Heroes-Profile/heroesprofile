<?php

/*
 * Frozen copy of app/Services/AnalyticsReplayService.php before the analyticaldb port (MySQL), for php artisan analyticaldb:parity.
 * Only the game lookups; the extract doc and BigQuery parts are left out. Delete with the parity command.
 */

namespace App\Parity\Legacy;

use App\Support\MmrStatus;
use Illuminate\Support\Facades\DB;

class AnalyticsReplayService
{
    public function __construct(private GlobalData $globalDataService) {}

    /**
     * A season game: the only ones archived and processed. Custom games only for whoever the match
     * page would show them to.
     */
    public function isSeasonGame(int $replayId): bool
    {
        return DB::connection('heroesprofile')->table('replay')
            ->where('replayID', $replayId)
            ->where('game_date', '>=', config('analytics.cutover'))
            ->exists()
            && $this->globalDataService->canViewMatchReplay($replayId);
    }

    /** Processed at the current extract version and loaded into BigQuery. */
    public function isReady(int $replayId): bool
    {
        return DB::connection('heroesprofile')->table('replay_deep')
            ->where('replayID', $replayId)
            ->where('extract_v', '>=', config('analytics.extract_v'))
            ->exists();
    }

    /**
     * One of the player's processed season games, for Analytics' one-game view: its hero, map and game
     * type (which become the comparison filters) and what the page's banner shows. Null if it isn't theirs
     * or isn't processed.
     *
     * @return array<string, mixed>|null
     */
    public function game(int $blizzId, int $region, int $replayId): ?array
    {
        $row = DB::connection('heroesprofile')->table('player')
            ->join('replay', 'replay.replayID', '=', 'player.replayID')
            ->where('player.replayID', $replayId)
            ->where('player.blizz_id', $blizzId)
            ->where('replay.region', $region)
            ->where('replay.game_date', '>=', config('analytics.cutover'))
            ->first(['replay.game_date', 'replay.game_type', 'replay.game_map', 'player.hero', 'player.winner']);
        if (! $row || ! $this->isReady($replayId)) {
            return null;
        }

        return [
            'replay_id' => $replayId,
            'hero_id' => (int) $row->hero,
            'hero' => $this->globalDataService->getHeroesByID()->get((int) $row->hero)?->name,
            'game_map_id' => (int) $row->game_map,
            'game_map' => $this->globalDataService->getAllMapsKeyed()->get((int) $row->game_map)?->name,
            'game_type_id' => (int) $row->game_type,
            'game_type' => $this->globalDataService->getGameTypeIDtoString()[$row->game_type]['name'] ?? null,
            'game_date' => $row->game_date,
            'winner' => (bool) $row->winner,
        ];
    }

    /** @param  array<int, true>  $nightly  The player's games in the nightly coaching tables (AnalyticsQueryService::nightlyReplays) */
    public function games(int $blizzId, int $region, array $filters, array $nightly = []): array
    {
        $heroes = $this->globalDataService->getHeroes()->keyBy('id');
        $maps = $this->globalDataService->getAllMapsKeyed();
        $gameTypes = $this->globalDataService->getGameTypeIDtoString();
        $talentData = $this->globalDataService->getAllTalentsKeyed();
        $levels = ['level_one', 'level_four', 'level_seven', 'level_ten', 'level_thirteen', 'level_sixteen', 'level_twenty'];

        // Every season game, processed or not, so the Games tab can offer to process the rest
        return DB::connection('heroesprofile')->table('player')
            ->join('replay', 'replay.replayID', '=', 'player.replayID')
            ->leftJoin('replay_deep', function ($join) {
                $join->on('replay_deep.replayID', '=', 'replay.replayID')
                    ->where('replay_deep.extract_v', '>=', config('analytics.extract_v'));
            })
            ->leftJoin('talents', function ($join) {
                $join->on('talents.replayID', '=', 'replay.replayID')
                    ->on('talents.battletag', '=', 'player.battletag');
            })
            ->where('player.blizz_id', $blizzId)
            ->where('replay.region', $region)
            ->where('replay.game_date', '>=', config('analytics.cutover'))
            ->tap(fn ($query) => $this->globalDataService->excludeDuplicateReplays($query))
            ->when($filters['game_types'] !== [], fn ($q) => $q->whereIn('replay.game_type', $filters['game_types']))
            ->when($filters['maps'] !== [], fn ($q) => $q->whereIn('replay.game_map', $filters['maps']))
            ->when($filters['hero'] > 0, fn ($q) => $q->where('player.hero', $filters['hero']))
            ->orderByDesc('replay.game_date')
            ->get(array_merge([
                'replay.replayID', 'replay.game_date', 'replay.game_type', 'replay.game_map', 'replay.mmr_ran', 'player.hero', 'player.winner',
                'player.player_conservative_rating', 'player.player_change', 'player.hero_conservative_rating', 'player.hero_change',
                'player.role_conservative_rating', 'player.role_change', 'player.map_conservative_rating', 'player.map_change',
                'replay_deep.replayID as processed_id',
            ], array_map(fn ($level) => 'talents.'.$level, $levels)))
            ->map(function ($row) use ($heroes, $maps, $gameTypes, $talentData, $levels, $nightly) {
                $game = [
                    'replayID' => (int) $row->replayID,
                    'game_date' => $row->game_date,
                    'game_type' => $gameTypes[$row->game_type] ?? null,
                    'game_map' => $maps->get((int) $row->game_map),
                    'hero_id' => (int) $row->hero,
                    'hero' => $heroes->get((int) $row->hero),
                    'winner' => (int) $row->winner,
                    // Null until the game is rated
                    'player_mmr' => $row->player_conservative_rating === null ? null : round(1800 + (40 * $row->player_conservative_rating)),
                    'player_change' => $row->player_conservative_rating === null ? null : $row->player_change,
                    'hero_mmr' => $row->hero_conservative_rating === null ? null : round(1800 + (40 * $row->hero_conservative_rating)),
                    'hero_change' => $row->hero_conservative_rating === null ? null : $row->hero_change,
                    'role_mmr' => $row->role_conservative_rating === null ? null : round(1800 + (40 * $row->role_conservative_rating)),
                    'role_change' => $row->role_conservative_rating === null ? null : $row->role_change,
                    'map_mmr' => $row->map_conservative_rating === null ? null : round(1800 + (40 * $row->map_conservative_rating)),
                    'map_change' => $row->map_conservative_rating === null ? null : $row->map_change,
                    'mmr_status' => MmrStatus::of($row->mmr_ran),
                    'processed' => $row->processed_id !== null,
                    // Null until processed; false until a nightly run has taken it in (Coaching, Sessions,
                    // Positioning and Objectives leave it out until then)
                    'in_nightly' => $row->processed_id === null ? null : isset($nightly[(int) $row->replayID]),
                ];
                foreach ($levels as $level) {
                    $game[$level] = $row->{$level} ? ($talentData[$row->{$level}] ?? null) : null;
                }

                return $game;
            })
            ->all();
    }

    /** replay()'s region lookup */
    public function region(int $replayId): mixed
    {
        return DB::connection('heroesprofile')->table('replay')->where('replayID', $replayId)->value('region');
    }

    /** trim()'s game and player lookups */
    public function trimRows(int $replayId): array
    {
        $replay = DB::connection('heroesprofile')->table('replay')->where('replayID', $replayId)->first(['game_date', 'game_type', 'game_map']);
        $rows = DB::connection('heroesprofile')->table('player')
            ->leftJoin('battletags', 'battletags.player_id', '=', 'player.battletag')
            ->where('player.replayID', $replayId)
            ->get(['player.blizz_id', 'player.hero', 'player.team', 'player.winner', 'battletags.battletag', 'battletags.opt_out'])
            ->keyBy('blizz_id');

        return [$replay, $rows];
    }
}
