<?php

/*
 * Frozen copy of app/Services/Api/ReplayUploadService.php before the analyticaldb port (MySQL), for php artisan analyticaldb:parity.
 * Only the same-game duplicate check. Delete with the parity command.
 */

namespace App\Parity\Legacy;

use App\Models\GameType;
use App\Models\Map;
use Illuminate\Support\Facades\DB;
use Throwable;

class ReplayUploadService
{
    private const SAME_GAME_DATE_WINDOW = 5;

    /**
     * A stored replay of the same game: same type, region, map and length, the same 10 players, ended within
     * SAME_GAME_DATE_WINDOW seconds. Null when there is none or the parse lacks what's needed to tell; the
     * backend runs the same check before it saves, so a skipped or failed check here never lets one through.
     *
     * @param  array<string, mixed>  $parsed
     */
    private function sameGameReplayID(array $parsed): ?int
    {
        $players = is_array($parsed['players'] ?? null) ? $parsed['players'] : [];
        $blizzIds = array_values(array_unique(array_filter(
            array_map(fn ($player) => $player['blizz_id'] ?? null, $players),
            fn ($id) => is_int($id) && $id > 0,
        )));
        $gameDate = $this->gameDate($parsed);
        $length = $parsed['length'] ?? null;
        $region = $players[0]['region'] ?? null;
        $mode = $parsed['game_mode'] ?? null;

        if (count($blizzIds) !== 10 || $gameDate === null || ! is_int($length) || ! is_int($region) || ! is_string($mode)) {
            return null;
        }

        try {
            $gameType = GameType::where('name', $mode)->value('type_id');
            $mapId = Map::idFromParser($parsed, Map::parserLookups());

            if ($gameType === null || $mapId === null) {
                return null;
            }

            $date = strtotime($gameDate);

            $replayID = DB::connection('heroesprofile')->table('replay as r')
                ->where('r.region', $region)
                ->where('r.game_type', $gameType)
                ->where('r.game_map', $mapId)
                ->where('r.game_length', $length)
                ->whereBetween('r.game_date', [
                    date('Y-m-d H:i:s', $date - self::SAME_GAME_DATE_WINDOW),
                    date('Y-m-d H:i:s', $date + self::SAME_GAME_DATE_WINDOW),
                ])
                ->whereRaw(
                    '(SELECT COUNT(DISTINCT p.blizz_id) FROM player p WHERE p.replayID = r.replayID AND p.blizz_id IN ('.implode(',', array_fill(0, 10, '?')).')) = 10',
                    $blizzIds,
                )
                ->orderBy('r.replayID')
                ->value('r.replayID');
        } catch (Throwable $e) {
            report($e);

            return null;
        }

        return $replayID === null ? null : (int) $replayID;
    }

    private function gameDate(array $parsed): ?string
    {
        $raw = $parsed['game_date'] ?? null;

        if (! is_string($raw) || $raw === '') {
            return null;
        }

        $timestamp = strtotime($raw);

        // The old site wrote 1970-01-01 whenever the parser gave it nothing usable.
        return $timestamp === false ? null : date('Y-m-d H:i:s', $timestamp);
    }
}
