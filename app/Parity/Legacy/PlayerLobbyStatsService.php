<?php

/*
 * Frozen copy of app/Services/PlayerLobbyStatsService.php before the analyticaldb port (MySQL), for php artisan analyticaldb:parity.
 * Only the recent games, uncached. Delete with the parity command.
 */

namespace App\Parity\Legacy;

use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class PlayerLobbyStatsService
{
    private const RECENT_GAMES_PER_MODE = 10;

    /** No index serves "latest games for a player", so the scan is bounded by date instead. */
    private const RECENT_GAMES_DAYS = 90;

    public function __construct(private readonly GlobalData $globalDataService) {}

    /**
     * Last ten games per ranked mode, newest first. Pre-match page only — the
     * Twitch extension doesn't show recent form.
     *
     * @param  Collection<int, object>  $players  each with `blizz_id` and `region`, hidden players already removed
     * @return array<string, array{qm: array, sl: array, ar: array}> keyed by "blizz_id|region"
     */
    public function recentGames(Collection $players): array
    {
        $recentGames = [];
        $missedPlayers = $players;

        $blizzIds = $missedPlayers->pluck('blizz_id')->unique()->values()->all();
        $regions = $missedPlayers->pluck('region')->unique()->values()->all();
        $startReplayID = $this->recentWindowStartReplayID();

        $ranked = DB::table('replay')
            ->join('player', 'player.replayID', '=', 'replay.replayID')
            ->select([
                'player.blizz_id AS blizz_id',
                'replay.region AS region',
                'replay.game_type AS game_type',
                'replay.replayID AS replayID',
                'replay.game_date AS game_date',
                'replay.game_map AS game_map',
                'player.hero AS hero',
                'player.winner AS winner',
                'player.party AS party',
                DB::raw('ROW_NUMBER() OVER (PARTITION BY player.blizz_id, replay.region, replay.game_type ORDER BY replay.replayID DESC) AS row_num'),
            ])
            ->whereIn('player.blizz_id', $blizzIds)
            ->whereIn('replay.region', $regions)
            ->whereIn('replay.game_type', [1, 5, 6])
            ->where('replay.replayID', '>=', $startReplayID)
            ->where('player.replayID', '>=', $startReplayID)
            ->tap(fn ($query) => $this->globalDataService->excludeDuplicateReplays($query));

        $rows = DB::query()
            ->fromSub($ranked, 'ranked')
            ->where('row_num', '<=', self::RECENT_GAMES_PER_MODE)
            ->orderByDesc('replayID')
            ->get()
            ->groupBy(function ($row) {
                return $row->blizz_id.'|'.$row->region;
            });

        $heroes = $this->globalDataService->getHeroesByID();
        $maps = $this->globalDataService->getAllMapsKeyed();

        foreach ($missedPlayers as $player) {
            $key = $player->blizz_id.'|'.$player->region;
            $playerRows = $rows->get($key, collect());

            $games = [];
            foreach ([1 => 'qm', 5 => 'sl', 6 => 'ar'] as $gameType => $prefix) {
                $games[$prefix] = $playerRows->where('game_type', $gameType)
                    ->map(function ($row) use ($heroes, $maps) {
                        $hero = $heroes->get($row->hero);
                        $map = $maps->get($row->game_map);

                        return [
                            'replayID' => $row->replayID,
                            'game_date' => $row->game_date,
                            'winner' => (int) $row->winner === 1,
                            'hero' => $hero ? ['id' => $hero->id, 'name' => $hero->name, 'short_name' => $hero->short_name] : null,
                            'game_map' => $map ? ['name' => $map->name, 'sanitized_map_name' => $map->sanitized_map_name] : null,
                            // Raw party value; the controller turns it into a colour.
                            'party' => $row->party,
                        ];
                    })
                    ->values()
                    ->all();
            }

            $recentGames[$key] = $games;
        }

        return $recentGames;
    }

    /**
     * Lowest replayID among games in the recent window. Taken from the window's
     * first week only: later games are uploaded later, so their replayIDs are higher.
     */
    private function recentWindowStartReplayID(): int
    {
        $windowStart = now()->subDays(self::RECENT_GAMES_DAYS)->toDateString();

        return (int) (DB::table('replay')
            ->where('game_date', '>=', $windowStart)
            ->where('game_date', '<', Carbon::parse($windowStart)->addDays(7)->toDateString())
            ->min('replayID') ?? 0);
    }
}
