<?php

namespace App\Http\Controllers\Tools;

use App\Http\Controllers\Global\GlobalsInputValidationController;
use App\Rules\GameTypeInputValidation;
use App\Rules\RegionInputValidation;
use App\Support\AnalyticalDb;
use Carbon\Carbon;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Validator;

class ActivityGraphsController extends GlobalsInputValidationController
{
    private const START_DATE = '2014-10-01';

    // A month is only final once we are this far past its end - replays for it
    // can still arrive late. Until then it gets queried live.
    private const SETTLE_DAYS = 7;

    // Unsettled months are still moving, but not by the minute.
    private const LIVE_CACHE_SECONDS = 1800;

    // How many previous months the current-month projection is based on.
    private const PROJECTION_MONTHS = 3;

    // Months per backfill query, so each stays inside the site's per-query time limit.
    private const BACKFILL_CHUNK_MONTHS = 12;

    // A request finding the same filter already being backfilled waits this long for it.
    private const BACKFILL_LOCK_SECONDS = 300;

    public function show(Request $request)
    {
        return view('Tools.activityGraphs')
            ->with([
                'bladeGlobals' => $this->globalDataService->getBladeGlobals(),
                'filters' => $this->globalDataService->getFilterData(),
                'gametypedefault' => $this->globalDataService->getGameTypeDefault('multi'),
            ]);
    }

    public function getUniquePlayersPerMonth(Request $request)
    {
        $input = array_filter(
            $request->only(['game_type', 'region']),
            fn ($value) => $value !== null && $value !== '' && $value !== []
        );

        $validator = Validator::make($input, [
            'game_type' => ['sometimes', new GameTypeInputValidation],
            'region' => ['sometimes', new RegionInputValidation],
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()->all()], 422);
        }

        // Sorted and deduplicated so the same selection always hashes to the same key.
        $gameType = isset($input['game_type'])
            ? $this->normalizedIds($this->globalDataService->getGameTypeFilterValues(is_array($input['game_type']) ? $input['game_type'] : explode(',', $input['game_type'])))
            : null;

        $region = isset($input['region'])
            ? $this->normalizedIds(array_values(array_intersect_key(
                $this->globalDataService->getRegionStringToID(),
                array_flip(is_array($input['region']) ? $input['region'] : explode(',', $input['region']))
            )))
            : null;

        $filterHash = hash('sha256', json_encode(['game_type' => $gameType, 'region' => $region]));
        $allCacheKey = 'ActivityGraph|UniquePlayersByMonth|All|'.$filterHash;

        $cache = Cache::store('database');
        $now = Carbon::now();
        $firstUnsettled = $now->copy()->subDays(self::SETTLE_DAYS)->startOfMonth();

        $result = $this->settledMonths($cache, $allCacheKey, $firstUnsettled, $gameType, $region, $filterHash);

        $month = $firstUnsettled->copy();
        while ($month->lessThanOrEqualTo($now)) {
            $monthKey = $month->format('Y-m');

            $result[] = [
                'x_label' => $monthKey,
                'unique_players' => $cache->remember(
                    'ActivityGraph|UniquePlayersByMonth|Live|'.$monthKey.'|'.$filterHash,
                    self::LIVE_CACHE_SECONDS,
                    fn () => $this->queryUniquePlayersForMonth($month, $gameType, $region)
                ),
            ];

            $month->addMonth();
        }

        // The previous months' counts up to the same point, so the page can project
        // the current month from how those months grew after it.
        $last = count($result) - 1;
        if ($last > 0) {
            $previous = [];
            $firstMonth = Carbon::parse(self::START_DATE)->startOfMonth();

            for ($i = 1; $i <= self::PROJECTION_MONTHS; $i++) {
                $start = $now->copy()->startOfMonth()->subMonthsNoOverflow($i);
                if ($start->lessThan($firstMonth)) {
                    break;
                }
                $toDate = $now->copy()->subMonthsNoOverflow($i);

                $previous[] = [
                    'x_label' => $start->format('Y-m'),
                    'unique_players' => $cache->remember(
                        'ActivityGraph|UniquePlayersByMonth|ToDate|'.$now->format('Y-m').'|'.$i.'|'.$filterHash,
                        self::LIVE_CACHE_SECONDS,
                        fn () => $this->queryUniquePlayers($start, $toDate, $gameType, $region)
                    ),
                ];
            }

            $result[$last]['previous_months_to_date'] = $previous;
        }

        return response()->json($result);
    }

    private function normalizedIds(array $ids): array
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        sort($ids);

        return $ids;
    }

    private function settledMonths($cache, string $allCacheKey, Carbon $firstUnsettled, ?array $gameType, ?array $region, string $filterHash): array
    {
        $cutoff = $firstUnsettled->format('Y-m');
        $read = fn () => array_values(array_filter($cache->get($allCacheKey, []), fn ($row) => $row['x_label'] < $cutoff));

        $settled = $read();
        if (! $this->firstMissingMonth($settled)->lessThan($firstUnsettled)) {
            return $settled;
        }

        $backfill = function (array $settled) use ($cache, $allCacheKey, $firstUnsettled, $gameType, $region, $filterHash) {
            $filled = $this->appendSettledMonths($cache, $settled, $firstUnsettled, $gameType, $region, $filterHash);
            if (count($filled) !== count($settled)) {
                $cache->forever($allCacheKey, $filled);
            }

            return $filled;
        };

        // A second request for the same filter waits for the first one's backfill instead of running it again.
        try {
            return $cache->lock($allCacheKey.'|backfill', self::BACKFILL_LOCK_SECONDS)
                ->block(self::BACKFILL_LOCK_SECONDS, fn () => $backfill($read()));
        } catch (LockTimeoutException) {
            return $backfill($settled);
        }
    }

    private function firstMissingMonth(array $settled): Carbon
    {
        return empty($settled)
            ? Carbon::parse(self::START_DATE)->startOfMonth()
            : Carbon::parse(end($settled)['x_label'].'-01')->startOfMonth()->addMonth();
    }

    private function appendSettledMonths($cache, array $settled, Carbon $firstUnsettled, ?array $gameType, ?array $region, string $filterHash): array
    {
        $keys = [];
        for ($month = $this->firstMissingMonth($settled); $month->lessThan($firstUnsettled); $month->addMonth()) {
            $keys[$month->format('Y-m')] = 'ActivityGraph|UniquePlayersByMonth|'.$month->format('Y-m').'|'.$filterHash;
        }

        if (empty($keys)) {
            return $settled;
        }

        $cachedCounts = $cache->many(array_values($keys));
        $counts = [];
        foreach ($keys as $monthKey => $cacheKey) {
            if ($cachedCounts[$cacheKey] !== null) {
                $counts[$monthKey] = (int) $cachedCounts[$cacheKey];
            }
        }

        $missing = array_keys(array_diff_key($keys, $counts));
        foreach (array_chunk($missing, self::BACKFILL_CHUNK_MONTHS) as $chunk) {
            $fetched = $this->queryUniquePlayersByMonth($chunk, $gameType, $region);

            foreach ($chunk as $monthKey) {
                $counts[$monthKey] = $fetched[$monthKey] ?? 0;
                $cache->forever($keys[$monthKey], $counts[$monthKey]);
            }
        }

        foreach (array_keys($keys) as $monthKey) {
            $settled[] = [
                'x_label' => $monthKey,
                'unique_players' => $counts[$monthKey],
            ];
        }

        return $settled;
    }

    /**
     * Unique players for each of $months ('Y-m', ascending) in one query over their range.
     *
     * @return array<string, int>
     */
    private function queryUniquePlayersByMonth(array $months, ?array $gameType, ?array $region): array
    {
        $start = Carbon::parse($months[0].'-01')->startOfMonth();
        $end = Carbon::parse(end($months).'-01')->endOfMonth();

        return AnalyticalDb::rows(
            "SELECT formatDateTime(toStartOfMonth(game_date), '%Y-%m') AS month, uniqExact(battletag) AS players"
            .' FROM hp.games WHERE '.$this->filterWhere($start, $end, $gameType, $region)
            .' GROUP BY month'
        )->pluck('players', 'month')->map(fn ($players) => (int) $players)->all();
    }

    private function queryUniquePlayersForMonth(Carbon $month, ?array $gameType, ?array $region): int
    {
        return $this->queryUniquePlayers($month->copy()->startOfMonth(), $month->copy()->endOfMonth(), $gameType, $region);
    }

    private function queryUniquePlayers(Carbon $start, Carbon $end, ?array $gameType, ?array $region): int
    {
        return (int) AnalyticalDb::rows('SELECT uniqExact(battletag) AS players FROM hp.games WHERE '.$this->filterWhere($start, $end, $gameType, $region))->first()->players;
    }

    private function filterWhere(Carbon $start, Carbon $end, ?array $gameType, ?array $region): string
    {
        $where = "game_date BETWEEN '".$start->toDateTimeString()."' AND '".$end->toDateTimeString()."'";
        if (! is_null($gameType)) {
            $where .= $gameType ? ' AND game_type IN ('.AnalyticalDb::ints($gameType).')' : ' AND 0';
        }
        if (! is_null($region)) {
            $where .= $region ? ' AND region IN ('.AnalyticalDb::ints($region).')' : ' AND 0';
        }

        return $where;
    }
}
