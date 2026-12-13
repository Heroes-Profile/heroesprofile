<?php

/*
 * Frozen copy of app/Services/AnalyticsPerformanceService.php before the analyticaldb port (MySQL), for php artisan analyticaldb:parity.
 * Only build()'s game lookups; the rest reads BigQuery. Delete with the parity command.
 */

namespace App\Parity\Legacy;

use Illuminate\Support\Facades\DB;

class AnalyticsPerformanceService
{
    /** build()'s game row and its heroes */
    public function game(int $replayId): array
    {
        $replay = DB::connection('heroesprofile')->table('replay')->where('replayID', $replayId)->first(['game_date', 'game_map', 'game_version']);
        $heroes = DB::connection('heroesprofile')->table('player')->where('replayID', $replayId)->pluck('hero')->map(fn ($hero) => (int) $hero)->unique()->values()->all();

        return ['replay' => $replay, 'heroes' => $heroes];
    }
}
