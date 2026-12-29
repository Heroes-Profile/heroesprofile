<?php

namespace App\Services\Api;

use App\Models\GameType;
use App\Models\Map;
use App\Models\SeasonGameVersion;
use App\Services\GlobalDataService;
use App\Support\AnalyticalDb;
use Illuminate\Support\Facades\DB;

/**
 * A page of replays, for callers building their own copy of the data.
 *
 * The one endpoint in the public API with a query of its own rather than a
 * wrapper around a site controller: nothing on the site enumerates replays, and
 * fetching them one at a time would cost a call each — a caller would exhaust any
 * tier long before it caught up.
 *
 * Paged by replay id rather than by offset, so new replays landing between calls
 * don't shift the pages. Games are stored in the order they were played, not by
 * id, so the list stops before the first one still waiting to be processed: a
 * caller past it would never get it.
 */
class ReplayIndexService
{
    /** What the old API returned per page, kept so porting is a rename. */
    public const PAGE_SIZE = 1000;

    /** Replay ids read per query: about 5,000 games when unfiltered */
    private const ID_WINDOW = 5000;

    private const MAX_ID_WINDOW = 5000000;

    /** How far back a waiting game holds the list, so one that never gets processed can't hold it for good */
    private const WAITING_WINDOW = 20000;

    public function __construct(private readonly GlobalDataService $globalDataService) {}

    /**
     * @param  array<string, mixed>  $filters  after, timeframe_type, timeframe, game_type
     *                                         (short codes), game_map (map ids)
     * @return array<string, mixed>
     */
    public function page(array $filters): array
    {
        $after = (int) ($filters['after'] ?? 0);

        $gameTypes = isset($filters['game_type'])
            ? GameType::whereIn('short_name', $filters['game_type'])->pluck('type_id')->all()
            : null;
        $gameMaps = $filters['game_map'] ?? null;

        $versionIds = null;
        if (($filters['timeframe'] ?? null) !== null) {
            $versionIds = SeasonGameVersion::query()
                ->when(
                    ($filters['timeframe_type'] ?? 'minor') === 'minor',
                    fn ($query) => $query->where('game_version', $filters['timeframe']),
                    fn ($query) => $query->where('game_version', 'LIKE', $filters['timeframe'].'%')
                )
                ->pluck('id')->all();
        }
        $versions = SeasonGameVersion::pluck('game_version', 'id');

        // Read before the games, or one stored in between would be missed
        $maxId = $this->globalDataService->getMaxReplayId();
        $firstWaiting = DB::table('replay_fingerprints')
            ->where('parsed', 0)
            ->where('replayID', '>', $maxId - self::WAITING_WINDOW)
            ->min('replayID');

        // Games from hp.games, then their fingerprints from MySQL. Only games with a valid fingerprint are listed, so
        // candidates are read in batches until a page is full or they run out.
        $where = 'game_type != 0 AND is_duplicate = 0'
            .($gameTypes !== null ? ' AND game_type IN ('.AnalyticalDb::ints($gameTypes).')' : '')
            .($gameMaps !== null ? ' AND game_map IN ('.AnalyticalDb::ints($gameMaps).')' : '')
            .($versionIds !== null ? ' AND game_version_id IN ('.AnalyticalDb::ints($versionIds).')' : '')
            .($firstWaiting !== null ? ' AND replay_id < '.(int) $firstWaiting : '');

        $rows = collect();
        $from = $after;
        // hp.games is sorted by type, version, hero and map, so an open replay_id range reads the whole table. A bounded
        // window goes through its by_replay projection. The last window is left open, for games newer than the cached max.
        $window = self::ID_WINDOW;
        // A filter that matches no type, map or version lists nothing, as MySQL's empty whereIn did
        $nothing = $gameTypes === [] || $gameMaps === [] || $versionIds === [];
        while (! $nothing && $rows->count() < self::PAGE_SIZE) {
            $to = $from + $window;
            $open = $to >= $maxId;
            $games = AnalyticalDb::rows('SELECT replay_id, any(region) AS region, any(game_type) AS game_type,
                    any(game_version_id) AS game_version_id, any(game_map) AS game_map, toString(any(game_date)) AS game_date,
                    toString(any(date_added)) AS date_added
                FROM hp.games WHERE replay_id > '.$from.($open ? '' : ' AND replay_id <= '.$to).' AND '.$where.'
                GROUP BY replay_id ORDER BY replay_id LIMIT '.self::PAGE_SIZE);

            if ($games->count() < self::PAGE_SIZE) {
                if ($open) {
                    $from = PHP_INT_MAX;
                } else {
                    // The window is used up. A sparse one (a rare map, say) is widened for the next
                    $from = $to;
                    if ($games->count() < self::PAGE_SIZE / 2) {
                        $window = min($window * 2, self::MAX_ID_WINDOW);
                    }
                }
            }
            if ($games->isEmpty()) {
                if ($from === PHP_INT_MAX) {
                    break;
                }

                continue;
            }

            $fingerprints = DB::table('replay_fingerprints')
                ->whereIn('replayID', $games->pluck('replay_id')->all())
                ->where('valid', 1)
                ->get(['replayID', 'fingerprint', 'parsed', 'deleted'])
                ->keyBy('replayID');

            foreach ($games as $game) {
                $fingerprint = $fingerprints[$game->replay_id] ?? null;
                if ($fingerprint !== null && $rows->count() < self::PAGE_SIZE) {
                    $rows->push((object) [
                        'replayID' => $game->replay_id,
                        'region' => $game->region,
                        'game_type' => $game->game_type,
                        'game_version' => $versions[$game->game_version_id] ?? null,
                        'game_map' => $game->game_map,
                        'game_date' => $game->game_date,
                        'date_added' => $game->date_added,
                        'fingerprint' => $fingerprint->fingerprint,
                        'parsed' => $fingerprint->parsed,
                        'deleted' => $fingerprint->deleted,
                    ]);
                }
            }
            if ($games->count() === self::PAGE_SIZE) {
                $from = (int) $games->last()->replay_id;
            } elseif ($from === PHP_INT_MAX) {
                break;
            }
        }

        $gameTypeNames = $this->globalDataService->getGameTypeIDtoString();
        $maps = Map::select('map_id', 'name')->get()->keyBy('map_id');

        $replays = $rows->map(fn ($row) => [
            'replayID' => (int) $row->replayID,
            'region' => (int) $row->region,
            'fingerprint' => $row->fingerprint,
            'game_type' => $gameTypeNames[$row->game_type]['name'] ?? null,
            'game_version' => $row->game_version,
            'game_map' => $maps[$row->game_map]->name ?? null,
            'game_date' => $row->game_date,
            'parsed' => (int) $row->parsed,
            'deleted' => (int) $row->deleted,
            // Replay files are purged on a rolling window, so availability is a
            // question of age. The old API hardcoded a replay id as the cutoff,
            // which went stale the day after it was written.
            'downloadable' => $row->deleted != 1
                && $this->globalDataService->replayFileIsRetained($row->date_added),
        ])->values();

        $last = $replays->last();

        return [
            'replays' => $replays,
            // Where to resume. Null once a page comes back short, which is the
            // caller's signal that it has caught up.
            'next_after' => $replays->count() === self::PAGE_SIZE ? $last['replayID'] : null,
            'max_replay_id' => (int) AnalyticalDb::rows('SELECT replay_id FROM hp.games ORDER BY replay_id DESC LIMIT 1')->first()?->replay_id,
        ];
    }
}
