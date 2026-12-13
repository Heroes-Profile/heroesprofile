<?php

/*
 * Frozen copy of app/Services/Api/RealRankService.php before the analyticaldb port (MySQL), for php artisan analyticaldb:parity.
 * Only the replay's players and game date. Delete with the parity command.
 */

namespace App\Parity\Legacy;

use App\Models\UploadedReplayData;
use App\Models\UploadedReplayPlayer;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class RealRankService
{
    /** Storm League's game_types id. */
    private const STORM_LEAGUE = 5;

    /**
     * The replay's players, as "battletag|region" => true: from the upload-time parse, or once the full parse
     * has run, from `player` (Storm League games only).
     *
     * @return array<string, true>
     */
    private function replayPlayers(int $replayID): array
    {
        $players = UploadedReplayPlayer::where('replayID', $replayID)->get(['battletag', 'region'])
            ->mapWithKeys(fn ($p) => [$p->battletag.'|'.$p->region => true])->all();
        if ($players !== []) {
            return $players;
        }

        return DB::connection('heroesprofile')->table('player')
            ->join('replay', 'replay.replayID', '=', 'player.replayID')
            ->join('battletags', 'battletags.player_id', '=', 'player.battletag')
            ->where('player.replayID', $replayID)
            ->where('replay.game_type', self::STORM_LEAGUE)
            ->get(['battletags.battletag', 'battletags.region'])
            ->mapWithKeys(fn ($p) => [$p->battletag.'|'.$p->region => true])->all();
    }

    /** When the replay was played: from the upload record, or the parsed replay. */
    private function gameDate(int $replayID): ?Carbon
    {
        $date = UploadedReplayData::where('replayID', $replayID)->whereNotNull('game_date')->value('game_date')
            ?? DB::connection('heroesprofile')->table('replay')->where('replayID', $replayID)->value('game_date');

        return $date === null ? null : Carbon::parse($date);
    }
}
