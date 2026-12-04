<?php

namespace App\Services\Twitch;

/**
 * The message viewers receive, as compact JSON.
 *
 * Twitch caps an Extension PubSub message, and a configuration segment, at 5KB.
 * A full lobby with stats fits in roughly half that because only ids and numbers
 * are sent; the extension looks the rest up in its bundled game data.
 *
 * Shape (version 1):
 *
 *   { v: 1, g: game_id, s: seq, p: phase, t: game mode, m: map, c: channel name,
 *     st: streamer's team|null, pl: [player…] }
 *
 *   player: [team, name|null, blizz_id|null, region|null, hero_id|null,
 *            [7 talent ids, 0 = not picked yet], stats|null, 1 if an A.I.]
 *            (the last element is only present for A.I. players)
 *
 *   stats:  { l: account level, q|s|a: [mmr, rank, win rate, games] }  (quick match,
 *           storm league, aram; a mode the player has no rating in is omitted)
 *
 * Team is the side of the map: 0 left, 1 right. st is null when the channel's
 * linked player is not in the lobby.
 */
final class TwitchPayload
{
    public const VERSION = 1;

    /**
     * @param  array<int, array<string, mixed>>  $players  normalised players, see TwitchSnapshotService
     */
    public static function encode(string $gameId, int $seq, string $phase, ?string $mode, ?string $map, array $players, int $maxBytes, ?string $channelName = null, ?int $streamerTeam = null): string
    {
        $message = [
            'v' => self::VERSION,
            'g' => $gameId,
            's' => $seq,
            'p' => $phase,
            't' => $mode,
            'm' => $map,
            // Names the streamer's team in the extension.
            'c' => $channelName,
            // Links off, panel-wide. Sent on every message so it can change mid-game.
            'belial' => (bool) config('twitch.belial'),
            'st' => $streamerTeam,
            'pl' => array_map(fn ($player) => array_merge([
                $player['team'],
                $player['name'],
                $player['blizz_id'],
                $player['region'],
                $player['hero_id'],
                array_pad(array_slice(array_map('intval', $player['talents']), 0, 7), 7, 0),
                $player['stats'],
            ], ($player['ai'] ?? false) ? [1] : []), $players),
        ];

        $json = self::json($message);

        // Stats go first, least useful part first, until it fits. Heroes and
        // talents are the point of the extension and are never dropped.
        foreach ([[3], [2, 3], null] as $keep) {
            if (strlen($json) <= $maxBytes) {
                return $json;
            }

            foreach ($message['pl'] as &$player) {
                $player[6] = $keep === null ? null : self::trimStats($player[6], $keep);
            }
            unset($player);

            $json = self::json($message);
        }

        return $json;
    }

    /** Sent once when a channel's access has lapsed, so viewers see why it stopped. */
    public static function inactive(): string
    {
        return self::json(['v' => self::VERSION, 'inactive' => true, 'belial' => (bool) config('twitch.belial')]);
    }

    /**
     * Compact per-player stats from a PlayerLobbyStatsService row.
     *
     * @param  array<string, mixed>  $stats
     * @param  array{qm_rank: mixed, sl_rank: mixed, ar_rank: mixed}  $ranks
     * @return array<string, mixed>
     */
    public static function stats(array $stats, array $ranks): array
    {
        $compact = ['l' => $stats['account_level'] ?? null];

        foreach (['qm' => 'q', 'sl' => 's', 'ar' => 'a'] as $mode => $key) {
            $games = (int) ($stats[$mode.'_games_played'] ?? 0);

            if ($stats[$mode.'_mmr'] === null && $games === 0) {
                continue;
            }

            $compact[$key] = [
                $stats[$mode.'_mmr'],
                self::rankName($ranks[$mode.'_rank'] ?? null),
                $stats[$mode.'_win_rate'] === null ? null : round((float) $stats[$mode.'_win_rate'], 1),
                $games,
            ];
        }

        return $compact;
    }

    /**
     * The same figures, but as one combined number in the Quick Match slot.
     *
     * Sent while the mode is unknown - the lobby - and for modes with no stats of
     * their own, such as Unranked Draft or Brawl. The extension leads with that slot
     * whenever it cannot name the mode, so this needs no change on its side.
     *
     * @param  array<string, mixed>  $stats
     * @return array<string, mixed>
     */
    public static function combinedStats(array $stats): array
    {
        $games = (int) ($stats['all_games_played'] ?? 0);

        if ($games === 0) {
            return ['l' => $stats['account_level'] ?? null];
        }

        return [
            'l' => $stats['account_level'] ?? null,
            'q' => [
                null,
                null,
                ($stats['all_win_rate'] ?? null) === null ? null : round((float) $stats['all_win_rate'], 1),
                $games,
            ],
        ];
    }

    /**
     * Which tracked mode a game belongs to, matching what the extension works out
     * from the same string. Null when the game is not one of the three.
     */
    public static function modeKey(?string $mode): ?string
    {
        $value = mb_strtolower((string) $mode);

        if ($value === '') {
            return null;
        }

        if (str_contains($value, 'storm') || str_contains($value, 'hero') || str_contains($value, 'team')) {
            return 'sl';
        }

        if (str_contains($value, 'aram')) {
            return 'ar';
        }

        return str_contains($value, 'quick') ? 'qm' : null;
    }

    /**
     * Drops trailing fields of each mode, keeping only the given positions.
     *
     * @param  array<string, mixed>|null  $stats
     * @param  array<int, int>  $drop  positions to null out
     */
    private static function trimStats(?array $stats, array $drop): ?array
    {
        if ($stats === null) {
            return null;
        }

        foreach (['q', 's', 'a'] as $mode) {
            if (isset($stats[$mode])) {
                foreach ($drop as $position) {
                    $stats[$mode][$position] = null;
                }
            }
        }

        return $stats;
    }

    private static function rankName(mixed $rank): ?string
    {
        if (is_string($rank)) {
            return $rank;
        }

        if (is_array($rank)) {
            return $rank['name'] ?? $rank['rank'] ?? null;
        }

        if (is_object($rank)) {
            return $rank->name ?? $rank->rank ?? null;
        }

        return null;
    }

    private static function json(array $message): string
    {
        return json_encode($message, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }
}
