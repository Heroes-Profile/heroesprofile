<?php

/*
 * Frozen copy of app/Services/AnalyticsService.php before the analyticaldb port (MySQL), for php artisan analyticaldb:parity.
 * Only status() and the season games it and request() read. Delete with the parity command.
 */

namespace App\Parity\Legacy;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class AnalyticsService
{
    /**
     * processing: a request is still working through the games, so a page opened later
     * picks up where it left off. Games that never finish (no replay file anywhere) would
     * keep it set, so it also runs out on its own.
     *
     * @return array{total: int, done: int, processing: bool}
     */
    public function status(int $blizzId, int $region): array
    {
        $latest = (int) config('analytics.latest_extract_v');
        $row = $this->seasonGames($blizzId, $region)
            ->leftJoin('replay_deep', fn ($join) => $this->currentLoadedRow($join))
            ->selectRaw('COUNT(*) AS total, COUNT(replay_deep.replayID) AS done, SUM(replay_deep.extract_v < ?) AS outdated, MIN(replay_deep.extract_v) AS oldest', [$latest])
            ->first();
        $total = (int) $row->total;
        $done = (int) $row->done;
        $outdated = (int) $row->outdated;

        // What the last request is working towards: a done count (fewer than all games when capped),
        // or for an update, an outdated count
        $target = Cache::get($this->processingKey($blizzId, $region));
        $processing = $target !== null;
        $target = is_array($target) ? $target : ['done' => (int) $target, 'outdated' => PHP_INT_MAX];
        if ($processing && $done >= min($total, $target['done']) && $outdated <= $target['outdated']) {
            Cache::forget($this->processingKey($blizzId, $region));
            $processing = false;
        }

        return [
            'total' => $total,
            'done' => $done,
            'processing' => $processing,
            'outdated' => $outdated,
            'whats_new' => $outdated > 0 ? $this->whatsNew((int) $row->oldest) : [],
        ];
    }

    /**
     * What versions after this one added, newest last, for the update notices.
     *
     * @return array<string>
     */
    public function whatsNew(int $version): array
    {
        return array_values(array_filter(
            config('analytics.extract_versions'),
            fn ($v) => $v > $version && $v <= (int) config('analytics.latest_extract_v'),
            ARRAY_FILTER_USE_KEY
        ));
    }

    /** The season games as request() ordered them, newest replay first */
    public function seasonGameIds(int $blizzId, int $region): array
    {
        return $this->seasonGames($blizzId, $region)
            ->orderByDesc('replay.replayID')
            ->pluck('replay.replayID')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    private function processingKey(int $blizzId, int $region): string
    {
        return 'analytics:processing:'.$region.':'.$blizzId;
    }

    private function currentLoadedRow($join): void
    {
        $join->on('replay_deep.replayID', '=', 'replay.replayID')
            ->where('replay_deep.extract_v', '>=', config('analytics.extract_v'));
    }

    private function seasonGames(int $blizzId, int $region)
    {
        return DB::connection('heroesprofile')->table('player')
            ->join('replay', 'replay.replayID', '=', 'player.replayID')
            ->where('player.blizz_id', $blizzId)
            ->where('replay.region', $region)
            ->where('replay.game_date', '>=', config('analytics.cutover'))
            ->tap(fn ($query) => app(GlobalData::class)->excludeDuplicateReplays($query));
    }
}
