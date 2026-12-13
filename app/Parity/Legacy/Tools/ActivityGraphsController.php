<?php

/*
 * Frozen copy of app/Http/Controllers/Tools/ActivityGraphsController.php before the analyticaldb port (MySQL), for
 * php artisan analyticaldb:parity. Only the player count. Delete with the parity command.
 */

namespace App\Parity\Legacy\Tools;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class ActivityGraphsController
{
    private function queryUniquePlayers(Carbon $start, Carbon $end, ?array $gameType, ?array $region): int
    {
        return DB::connection('heroesprofile')
            ->table('replay')
            ->join('player', 'player.replayID', '=', 'replay.replayID')
            ->whereBetween('replay.game_date', [$start->toDateTimeString(), $end->toDateTimeString()])
            ->when(! is_null($gameType), fn ($q) => $q->whereIn('replay.game_type', $gameType))
            ->when(! is_null($region), fn ($q) => $q->whereIn('replay.region', $region))
            ->distinct()
            ->count('player.battletag');
    }
}
