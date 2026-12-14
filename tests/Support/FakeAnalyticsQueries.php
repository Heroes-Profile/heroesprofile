<?php

namespace Tests\Support;

use App\Services\AnalyticsQueryService;

/**
 * The Analytics source without ClickHouse's hp_deep rows or BigQuery. Replaces only run(), where every analytics query
 * goes to its source: each query the app builds is recorded with its parameters, and answered with the rows a test
 * gives for that query name (none by default). Caching, filters and post-processing stay real.
 */
class FakeAnalyticsQueries extends AnalyticsQueryService
{
    /** @var array<int, array{queries: array<string, string>, params: array<string, mixed>}> */
    public array $calls = [];

    /** @var array<string, array<int, array<string, mixed>>> rows to answer with, by query name */
    public array $rows = [];

    public function run(array $queries, array $params): array
    {
        $this->calls[] = ['queries' => $queries, 'params' => $params];

        // As the real queries' layer does: the player's run returns its own rows, the global run only "global" ones
        $layer = $params['layer'] ?? null;
        $inLayer = fn ($row) => $layer === null || ! isset($row['who'])
            || ($layer === 'global' ? $row['who'] === 'global' : $row['who'] !== 'global');

        return array_map(fn ($sql) => [], $queries) === []
            ? []
            : array_combine(array_keys($queries), array_map(fn ($name) => array_values(array_filter($this->rows[$name] ?? [], $inLayer)), array_keys($queries)));
    }

    /** @return array<int, string> every query name asked for, in order */
    public function queryNames(): array
    {
        return array_merge(...array_map(fn ($call) => array_keys($call['queries']), $this->calls ?: [['queries' => []]]));
    }
}
