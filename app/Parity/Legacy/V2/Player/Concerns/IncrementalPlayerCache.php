<?php

/*
 * Frozen copy of IncrementalPlayerCache before the analyticaldb port, for the legacy controllers in
 * App\Parity\Legacy: counted up to the newest game. Delete with the parity command.
 */

namespace App\Parity\Legacy\V2\Player\Concerns;

use App\Models\PlayerStatsCache;
use App\Parity\Legacy\Cutoff;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

/**
 * A player page's mergeable state in player_stats_cache, kept current by counting only games added since the row's
 * counted_until (a replay.date_added cutoff). Pages store counts, sums and maxima, not the answer, and build the
 * response from the state on every request. Put a version in the params hash: a new version is a new row.
 *
 * $fetch(?string $since, string $until) returns the rows added after $since (null for all) up to $until.
 * $merge(?array $state, $rows) returns the state with those rows added ($state is null on a full build).
 * $filters gets the replay ⨝ player query for the check for newer games, with the page's game type, season, map... filters.
 * $countedUntil(rows, until), optional, returns an earlier cutoff to store, e.g. to fetch games still waiting on MMR again.
 * A page that does this must merge idempotently (keyed by replayID), as those rows come back.
 */
trait IncrementalPlayerCache
{
    // A row whose check found nothing new moves its cutoff up once it's this old, so the next check looks at fewer replays
    private int $cutoffRefreshSeconds = 3600;

    private int $stateLockSeconds = 300;

    private int $stateLockWaitSeconds = 30;

    /** The stored state brought up to date, or null when there is none yet (the page builds it in full, async as before). */
    protected function currentState(string $paramsHash, int $blizz_id, int $region, callable $filters, callable $fetch, callable $merge, ?callable $countedUntil = null): ?array
    {
        $row = PlayerStatsCache::where('params_hash', $paramsHash)->first();

        if (! $row || ! $row->counted_until) {
            return null;
        }

        $state = json_decode($row->data, true);
        $until = Cutoff::newest();

        if (! $until || $until <= $row->counted_until) {
            return $state;
        }

        if (! $this->globalDataService->hasGamesAddedBetween($blizz_id, $region, $row->counted_until, $until, $filters)) {
            if (Carbon::parse($row->counted_until)->diffInSeconds(Carbon::parse($until)) >= $this->cutoffRefreshSeconds) {
                // Only if no merge stored a later cutoff meanwhile, or those games would be counted again
                PlayerStatsCache::where('params_hash', $paramsHash)
                    ->where('counted_until', $row->counted_until)
                    ->update(['counted_until' => $until]);
            }

            return $state;
        }

        return $this->withStateLock($paramsHash, function () use ($paramsHash, $blizz_id, $region, $until, $fetch, $merge, $countedUntil) {
            // Another request may have added these games while this one waited
            $row = PlayerStatsCache::where('params_hash', $paramsHash)->first();
            $state = json_decode($row->data, true);

            if ($until <= $row->counted_until) {
                return $state;
            }

            $rows = $fetch($row->counted_until, $until);
            $state = $merge($state, $rows);
            $this->storeState($paramsHash, $blizz_id, $region, $state, $countedUntil ? $countedUntil($rows, $until) : $until);

            return $state;
        }, fn () => $merge($state, $fetch($row->counted_until, $until)));
    }

    /** Counts every game up to the cutoff and stores the state. */
    protected function buildState(string $paramsHash, int $blizz_id, int $region, callable $fetch, callable $merge, bool $store = true, ?callable $countedUntil = null): array
    {
        $until = Cutoff::newest() ?? Carbon::now()->toDateTimeString();
        $build = function (bool $store) use ($paramsHash, $blizz_id, $region, $until, $fetch, $merge, $countedUntil) {
            $rows = $fetch(null, $until);
            $state = $merge(null, $rows);

            if ($store) {
                $this->storeState($paramsHash, $blizz_id, $region, $state, $countedUntil ? $countedUntil($rows, $until) : $until);
            }

            return $state;
        };

        return $store ? $this->withStateLock($paramsHash, fn () => $build(true), fn () => $build(false)) : $build(false);
    }

    /** Games are counted into seasons when they're added, so a change to the season dates starts new rows. */
    protected function seasonDatesKey(): string
    {
        return md5(json_encode(collect($this->globalDataService->getSeasonsData())
            ->map(fn ($season) => [$season->id, $season->start_date, $season->end_date])
            ->values()));
    }

    /** The chosen seasons' dates, for the params hash, so a change to them starts a new row; null with no season filter */
    protected function seasonFilterKey($season): ?string
    {
        $ids = collect((array) $season)->reject(fn ($id) => is_null($id) || $id === '' || $id === 'All')->map(fn ($id) => (int) $id);

        if ($ids->isEmpty()) {
            return null;
        }

        return md5(json_encode(collect($this->globalDataService->getSeasonsData())
            ->filter(fn ($row) => $ids->contains((int) $row->id))
            ->sortBy('id')
            ->map(fn ($row) => [$row->id, $row->start_date, $row->end_date])
            ->values()));
    }

    private function storeState(string $paramsHash, int $blizz_id, int $region, array $state, string $until): void
    {
        PlayerStatsCache::updateOrCreate(
            ['params_hash' => $paramsHash],
            [
                'blizz_id' => $blizz_id,
                'region' => $region,
                'counted_until' => $until,
                'data' => json_encode($state),
            ]
        );
    }

    /**
     * Runs $callback holding the row's lock. If the lock can't be had in time, runs $unlocked instead (null when not
     * given), which must not write: two writers on one row would count the same games twice or lose some.
     */
    private function withStateLock(string $paramsHash, callable $callback, ?callable $unlocked = null)
    {
        try {
            return Cache::store('database')
                ->lock('player_state:'.$paramsHash, $this->stateLockSeconds)
                ->block($this->stateLockWaitSeconds, $callback);
        } catch (LockTimeoutException) {
            return $unlocked ? $unlocked() : null;
        }
    }
}
