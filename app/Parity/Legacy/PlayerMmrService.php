<?php

/*
 * Frozen copy of app/Services/PlayerMmrService.php before the analyticaldb port (MySQL), for php artisan analyticaldb:parity.
 * Only the recent game count. Delete with the parity command.
 */

namespace App\Parity\Legacy;

use App\Models\Replay;

class PlayerMmrService
{
    private const RECENT_DAYS = 90;

    public function __construct(private readonly GlobalData $globalDataService) {}

    /**
     * Games in the last 90 days, which `master_mmr_data_*` cannot answer — those
     * rows carry lifetime totals with no notion of when the games happened.
     */
    private function recentGames(int $typeId, int $blizzId, int $region): int
    {
        return Replay::join('player', 'player.replayID', '=', 'replay.replayID')
            ->where('game_type', $typeId)
            ->where('blizz_id', $blizzId)
            ->where('region', $region)
            ->whereDate('game_date', '>', now()->subDays(self::RECENT_DAYS))
            ->tap(fn ($query) => $this->globalDataService->excludeDuplicateReplays($query))
            ->count();
    }
}
