<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\ComparesAnswers;
use App\Services\Analytics\BigQueryAnalytics;
use App\Services\Analytics\ClickHouseAnalytics;
use App\Services\AnalyticsQueryService;
use App\Support\AnalyticalDb;
use Illuminate\Console\Command;

/**
 * Runs each Analytics tab's player queries ("you") on BigQuery and on ClickHouse for the same players and compares the
 * rows. BigQuery only has the games someone had processed, so ClickHouse is limited to those of them it has too. Global
 * rows aren't compared: BigQuery's come from its 10% sample, ClickHouse's from every game or its own sample. It only
 * reads BigQuery and ClickHouse (no sample lookup, so no MySQL or cache).
 */
class AnalyticsParity extends Command
{
    use ComparesAnswers;

    protected $signature = 'analytics:parity
        {--player=* : blizz_id:region, repeatable}
        {--auto : add players picked by their BigQuery game count (the most, ~100, ~20)}
        {--tab=* : only these tabs}
        {--out= : write the full report (JSON) here}
        {--raw : with --out, keep both answers of every query that differs}';

    protected $description = 'Compare the Analytics tabs on BigQuery and ClickHouse for the same players and games';

    public function handle(AnalyticsQueryService $service): int
    {
        $bigquery = $service->usingSource(app(BigQueryAnalytics::class));
        $clickhouse = $service->usingSource(app(ClickHouseAnalytics::class));
        $tabs = $this->option('tab') ?: AnalyticsQueryService::TABS;

        $players = $this->players($bigquery);
        if ($players === []) {
            $this->error('Nothing to compare: give --player or --auto.');

            return self::FAILURE;
        }

        $totals = ['match' => 0, 'rounding' => 0, 'order' => 0, 'different' => 0, 'error' => 0];
        $report = [];
        foreach ($players as [$blizzId, $region, $why]) {
            $games = $this->commonGames($bigquery, $blizzId, $region);
            $this->info("{$blizzId}:{$region} ({$why}): ".count($games['common']).' games in both, '.$games['bigquery_only'].' only in BigQuery');
            if ($games['common'] === []) {
                continue;
            }
            $filters = ['game_types' => [], 'maps' => [], 'hero' => 0];

            foreach ($tabs as $tab) {
                try {
                    $old = $this->plain($bigquery->playerRows($tab, $blizzId, $region, $filters + ['only' => $games['common']]));
                    $new = $this->plain($clickhouse->playerRows($tab, $blizzId, $region, $filters + ['only' => $games['common']]));
                } catch (\Throwable $e) {
                    $totals['error']++;
                    $this->error(str_pad('error', 10)."{$tab}: ".get_class($e).': '.mb_substr($e->getMessage(), 0, 500));

                    continue;
                }

                foreach (array_keys($old + $new) as $name) {
                    $result = $this->result("{$blizzId}:{$region} {$tab}.{$name}", $old[$name] ?? null, $new[$name] ?? null);
                    $totals[$result['status']]++;
                    $report[] = $result;
                    $line = str_pad($result['status'], 10).$result['name'];
                    match ($result['status']) {
                        'match', 'rounding' => $this->line($line),
                        'order' => $this->comment($line),
                        default => $this->error($line),
                    };
                    foreach (array_slice($result['differences'], 0, 6) as $difference) {
                        $this->line('            '.$difference);
                    }
                }
            }
        }

        $this->newLine();
        $this->info(collect($totals)->map(fn ($count, $status) => "{$status} {$count}")->implode(', '));
        if ($out = $this->option('out')) {
            file_put_contents($out, json_encode(['players' => $players, 'totals' => $totals, 'queries' => $report], JSON_PRETTY_PRINT));
            $this->info("Report written to {$out}");
        }

        return $totals['different'] + $totals['error'] === 0 ? self::SUCCESS : self::FAILURE;
    }

    /** [blizz_id, region, why] for --player and --auto */
    private function players(AnalyticsQueryService $bigquery): array
    {
        $players = [];
        foreach ($this->option('player') as $value) {
            [$blizzId, $region] = array_map('intval', explode(':', $value) + [1 => 1]);
            $players["{$blizzId}:{$region}"] = [$blizzId, $region, 'given'];
        }
        if ($this->option('auto')) {
            $rows = $bigquery->run(['p' => 'SELECT blizz_id, region, COUNT(*) AS games FROM `{dataset}.player_match`
                WHERE game_date >= @cutover AND blizz_id IS NOT NULL GROUP BY 1, 2 HAVING games >= 15 ORDER BY games DESC'], ['cutover' => config('analytics.cutover'), 'sample' => 0])['p'];
            $closest = fn (int $games) => collect($rows)->sortBy(fn ($row) => abs((int) $row['games'] - $games))->first();
            foreach (['the most' => $rows[0] ?? null, '~100 games' => $closest(100), '~20 games' => $closest(20)] as $why => $row) {
                if ($row) {
                    $players["{$row['blizz_id']}:{$row['region']}"] ??= [(int) $row['blizz_id'], (int) $row['region'], $why.' ('.$row['games'].')'];
                }
            }
        }

        return array_values($players);
    }

    /**
     * The player's season games BigQuery has at the current extract version (older ones lack what later versions added)
     * and ClickHouse also has
     *
     * @return array{common: array<int>, bigquery_only: int}
     */
    private function commonGames(AnalyticsQueryService $bigquery, int $blizzId, int $region): array
    {
        $loaded = array_map(fn ($row) => (int) $row['replay_id'], $bigquery->run(['ids' => 'SELECT DISTINCT p.replay_id FROM `{dataset}.player_match` p
            JOIN `{dataset}.match` m ON m.replay_id = p.replay_id AND m.game_date >= @cutover
            WHERE p.blizz_id = @blizz AND p.region = @region AND p.game_date >= @cutover AND m.extract_v >= @extract_v'], [
            'blizz' => $blizzId,
            'region' => $region,
            'cutover' => config('analytics.cutover'),
            'extract_v' => (int) config('analytics.latest_extract_v'),
            'sample' => 0,
            'only' => [],
        ])['ids']);
        if ($loaded === []) {
            return ['common' => [], 'bigquery_only' => 0];
        }

        $common = [];
        foreach (array_chunk($loaded, 5000) as $ids) {
            foreach (AnalyticalDb::rows('SELECT DISTINCT replay_id FROM hp_deep.games WHERE replay_id IN ('.AnalyticalDb::ints($ids).')') as $row) {
                $common[] = (int) $row->replay_id;
            }
        }
        sort($common);

        return ['common' => $common, 'bigquery_only' => count($loaded) - count($common)];
    }

    /** Plain JSON data, booleans as 0 and 1 so BigQuery's true and ClickHouse's 1 compare equal */
    private function plain(array $rows): array
    {
        $data = json_decode(json_encode($rows), true);
        array_walk_recursive($data, function (&$value) {
            $value = is_bool($value) ? (int) $value : $value;
        });

        return $data;
    }

    private function result(string $name, mixed $old, mixed $new): array
    {
        $result = ['name' => $name, 'status' => 'match', 'differences' => []];
        $differences = [];
        $rounding = false;
        $this->compare($old, $new, '$', $differences, $rounding);
        if ($differences === []) {
            $result['status'] = $rounding ? 'rounding' : 'match';
        } else {
            $orderOnly = $this->canonical($old) === $this->canonical($new);
            $result['status'] = $orderOnly ? 'order' : 'different';
            $result['differences'] = $orderOnly ? ['same values, different order (first: '.$differences[0].')'] : $differences;
            if ($this->option('raw')) {
                $result['bigquery'] = $old;
                $result['clickhouse'] = $new;
            }
        }

        return $result;
    }
}
