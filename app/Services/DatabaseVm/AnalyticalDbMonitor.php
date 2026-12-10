<?php

namespace App\Services\DatabaseVm;

use ClickHouseDB\Client;
use RuntimeException;

// Admin database dashboard: the VM (from analyticaldb's OS metrics), analyticaldb itself, and the
// history tables in hp_monitor. Reads as the analyticaldb_monitor user.
class AnalyticalDbMonitor
{
    public const RANGES = [
        '1h' => ['seconds' => 3600, 'step' => 60],
        '6h' => ['seconds' => 21600, 'step' => 300],
        '24h' => ['seconds' => 86400, 'step' => 900],
        '7d' => ['seconds' => 604800, 'step' => 7200],
        '30d' => ['seconds' => 2592000, 'step' => 21600],
        '90d' => ['seconds' => 7776000, 'step' => 86400],
    ];

    private const LIST_LIMIT = 25;

    private const MYSQL_GAUGES = ['Threads_connected', 'Threads_running'];

    private const MYSQL_COUNTERS = [
        'Questions', 'Slow_queries', 'Statement_time_ps', 'Aborted_connects',
        'Innodb_buffer_pool_read_requests', 'Innodb_buffer_pool_reads', 'Innodb_row_lock_waits',
        'Innodb_rows_read', 'Innodb_rows_inserted', 'Innodb_rows_updated', 'Innodb_rows_deleted',
    ];

    private ?Client $client = null;

    public function client(): Client
    {
        if ($this->client === null) {
            $config = config('database.connections.analyticaldb_monitor');

            if (empty($config['host']) || empty($config['username'])) {
                throw new RuntimeException('analyticaldb monitoring is not configured (ANALYTICALDB_HOST, ANALYTICALDB_MONITOR_USERNAME).');
            }

            $this->client = new Client([
                'host' => $config['host'],
                'port' => $config['port'],
                'username' => $config['username'],
                'password' => $config['password'],
            ]);
            $this->client->database($config['database']);
            $this->client->setConnectTimeOut(5);
            $this->client->setTimeout(30);
        }

        return $this->client;
    }

    public function vm(): array
    {
        // Per-device metrics (network, block devices, CPUs) come as one row with the devices in key_values
        $metrics = [];
        $keyed = [];
        foreach ($this->rows('SELECT metric, value, key_values FROM system.asynchronous_metrics') as $row) {
            $metrics[$row['metric']] = (float) $row['value'];
            if (! empty($row['key_values'])) {
                $keyed[$row['metric']] = $row['key_values'];
            }
        }

        $sum = function (string $metric, string $keyPattern) use ($keyed) {
            $total = 0.0;
            foreach ($keyed[$metric] ?? [] as $key => $value) {
                if (preg_match($keyPattern, (string) $key)) {
                    $total += (float) $value;
                }
            }

            return $total;
        };
        $devices = '/^(sd[a-z]+|vd[a-z]+|nvme\d+n\d+)$/';

        $memoryTotal = $metrics['OSMemoryTotal'] ?? 0;
        $memoryAvailable = $metrics['OSMemoryAvailable'] ?? 0;
        $idle = $metrics['OSIdleTimeNormalized'] ?? null;
        $iowait = $metrics['OSIOWaitTimeNormalized'] ?? 0;

        return [
            'cpu_cores' => count($keyed['OSIdleTimeCPU'] ?? []),
            'cpu_busy' => $idle === null ? null : max(0, 1 - $idle - $iowait) * 100,
            'cpu_iowait' => $iowait * 100,
            'load' => [$metrics['LoadAverage1'] ?? null, $metrics['LoadAverage5'] ?? null, $metrics['LoadAverage15'] ?? null],
            'memory_total' => $memoryTotal,
            'memory_used' => $memoryTotal - $memoryAvailable,
            'memory_cached' => $metrics['OSMemoryCached'] ?? 0,
            'analyticaldb_resident' => $metrics['MemoryResident'] ?? 0,
            'disk_total' => $metrics['FilesystemMainPathTotalBytes'] ?? 0,
            'disk_used' => $metrics['FilesystemMainPathUsedBytes'] ?? 0,
            'disk_available' => $metrics['FilesystemMainPathAvailableBytes'] ?? 0,
            'net_rx' => $sum('NetworkReceiveBytes', '/^(?!lo$)/'),
            'net_tx' => $sum('NetworkSendBytes', '/^(?!lo$)/'),
            'disk_read' => $sum('BlockReadBytes', $devices),
            'disk_write' => $sum('BlockWriteBytes', $devices),
            'os_uptime' => $metrics['OSUptime'] ?? null,
        ];
    }

    public function analyticaldb(int $seconds): array
    {
        $metrics = [];
        foreach ($this->rows("SELECT metric, value FROM system.metrics WHERE metric IN ('Query', 'TCPConnection', 'HTTPConnection', 'MySQLConnection', 'InterserverConnection', 'Merge', 'PartMutation', 'MemoryTracking')") as $row) {
            $metrics[$row['metric']] = (float) $row['value'];
        }

        $settings = [];
        foreach ($this->rows("SELECT name, value FROM system.server_settings WHERE name IN ('max_server_memory_usage', 'max_server_memory_usage_to_ram_ratio', 'max_concurrent_queries')") as $row) {
            $settings[$row['name']] = $row['value'];
        }

        $server = $this->rows('SELECT version() AS version, uptime() AS uptime')[0];

        return [
            'version' => $server['version'],
            'uptime' => (int) $server['uptime'],
            'metrics' => $metrics,
            'settings' => $settings,
            'processes' => $this->rows('
                SELECT query_id, user, toString(address) AS address, elapsed, read_rows, read_bytes,
                       memory_usage, peak_memory_usage, substring(query, 1, 2000) AS query
                FROM system.processes
                WHERE query_id != queryID()
                ORDER BY elapsed DESC
            '),
            'merges' => $this->rows('
                SELECT database, table, elapsed, progress, num_parts, total_size_bytes_compressed, memory_usage, is_mutation
                FROM system.merges
                ORDER BY elapsed DESC
            '),
            'mutations' => $this->rows('
                SELECT database, table, mutation_id, substring(command, 1, 500) AS command, create_time, parts_to_do, latest_fail_reason
                FROM system.mutations
                WHERE NOT is_done
                ORDER BY create_time
            '),
            'tables' => $this->rows('
                SELECT database, table, sum(p_rows) AS rows, sum(p_bytes) AS bytes_on_disk,
                       sum(p_compressed) AS compressed, sum(p_uncompressed) AS uncompressed,
                       sum(p_parts) AS parts, max(p_parts) AS max_partition_parts
                FROM (
                    SELECT database, table, partition_id, sum(rows) AS p_rows, sum(bytes_on_disk) AS p_bytes,
                           sum(data_compressed_bytes) AS p_compressed, sum(data_uncompressed_bytes) AS p_uncompressed, count() AS p_parts
                    FROM system.parts
                    WHERE active
                    GROUP BY database, table, partition_id
                )
                GROUP BY database, table
                ORDER BY bytes_on_disk DESC
                LIMIT 50
            '),
            'errors' => $this->rows("
                SELECT name, code, value, last_error_time, substring(last_error_message, 1, 500) AS last_error_message
                FROM system.errors
                WHERE last_error_time >= now() - {$seconds}
                ORDER BY last_error_time DESC
                LIMIT 50
            "),
        ];
    }

    // query_log over the range; the dashboard's own queries are left out
    public function queries(int $seconds): array
    {
        $where = "event_date >= toDate(now() - {$seconds}) AND event_time >= now() - {$seconds} AND is_initial_query AND user != currentUser()";
        $limit = self::LIST_LIMIT;

        return [
            'top' => $this->rows("
                SELECT toString(normalized_query_hash) AS hash, any(substring(query, 1, 2000)) AS query, count() AS calls,
                       sum(query_duration_ms) AS total_ms, avg(query_duration_ms) AS avg_ms, max(query_duration_ms) AS max_ms,
                       sum(read_rows) AS read_rows, sum(read_bytes) AS read_bytes, max(memory_usage) AS peak_memory,
                       countIf(type != 'QueryFinish') AS failures
                FROM system.query_log
                WHERE {$where} AND type != 'QueryStart'
                GROUP BY normalized_query_hash
                ORDER BY total_ms DESC
                LIMIT {$limit}
            "),
            'slowest' => $this->rows("
                SELECT event_time, user, query_id, query_duration_ms, read_rows, read_bytes, memory_usage, substring(query, 1, 2000) AS query
                FROM system.query_log
                WHERE {$where} AND type = 'QueryFinish'
                ORDER BY query_duration_ms DESC
                LIMIT {$limit}
            "),
            'failed' => $this->rows("
                SELECT event_time, user, query_id, query_duration_ms, exception_code, substring(exception, 1, 500) AS exception,
                       substring(query, 1, 2000) AS query
                FROM system.query_log
                WHERE {$where} AND type IN ('ExceptionBeforeStart', 'ExceptionWhileProcessing')
                ORDER BY event_time DESC
                LIMIT {$limit}
            "),
            // Queries the user caps stopped (site: 30 s, 4 GB, 4 threads, 50 at once; constraints on the settings)
            'caps' => $this->rows("
                SELECT exception_code AS code,
                       multiIf(code = 159, 'Over the time limit', code = 241, 'Over the memory limit',
                               code = 202, 'Too many at once', code = 452, 'Asked for more than the cap', '') AS cap,
                       user, count() AS stopped, max(event_time) AS last_at, any(substring(query, 1, 2000)) AS query
                FROM system.query_log
                WHERE {$where} AND type IN ('ExceptionBeforeStart', 'ExceptionWhileProcessing')
                  AND exception_code IN (159, 241, 202, 452)
                GROUP BY code, user
                ORDER BY stopped DESC
                LIMIT {$limit}
            "),
        ];
    }

    public function kill(string $queryId): void
    {
        $this->client()->write('KILL QUERY WHERE query_id = :id ASYNC', ['id' => $queryId]);
    }

    // VM and analyticaldb history from the system logs, one value per bucket
    public function history(int $seconds, int $step): array
    {
        $buckets = $this->buckets($seconds, $step);
        $time = "intDiv(toUInt32(event_time), {$step}) * {$step}";
        $since = "event_date >= toDate(now() - {$seconds}) AND event_time >= now() - {$seconds}";

        $vm = $this->rows("
            SELECT t, series, sum(v) AS v
            FROM (
                SELECT {$time} AS t, metric, key,
                       multiIf(metric = 'NetworkReceiveBytes', 'net_rx', metric = 'NetworkSendBytes', 'net_tx',
                               metric = 'BlockReadBytes', 'disk_read', metric = 'BlockWriteBytes', 'disk_write', metric) AS series,
                       avg(value) AS v
                FROM system.asynchronous_metric_log
                WHERE {$since}
                  AND (metric IN ('OSIdleTimeNormalized', 'OSIOWaitTimeNormalized', 'OSMemoryTotal', 'OSMemoryAvailable', 'LoadAverage1',
                                  'FilesystemMainPathTotalBytes', 'FilesystemMainPathUsedBytes')
                       OR (metric IN ('NetworkReceiveBytes', 'NetworkSendBytes') AND key != 'lo')
                       OR (metric IN ('BlockReadBytes', 'BlockWriteBytes') AND match(key, '^(sd[a-z]+|vd[a-z]+|nvme[0-9]+n[0-9]+)$')))
                GROUP BY t, metric, key
            )
            GROUP BY t, series
        ");

        $byKey = [];
        foreach ($vm as $row) {
            $byKey[$row['series']][(int) $row['t']] = (float) $row['v'];
        }
        $at = fn (string $key, int $t) => $byKey[$key][$t] ?? null;

        $vmSeries = ['cpu_busy' => [], 'cpu_iowait' => [], 'memory_used' => [], 'disk_used' => [], 'load1' => [],
            'net_rx' => [], 'net_tx' => [], 'disk_read' => [], 'disk_write' => []];
        foreach ($buckets as $t) {
            $idle = $at('OSIdleTimeNormalized', $t);
            $iowait = $at('OSIOWaitTimeNormalized', $t);
            $memoryTotal = $at('OSMemoryTotal', $t);
            $memoryAvailable = $at('OSMemoryAvailable', $t);
            $diskTotal = $at('FilesystemMainPathTotalBytes', $t);

            $vmSeries['cpu_busy'][] = $idle === null ? null : max(0, 1 - $idle - ($iowait ?? 0)) * 100;
            $vmSeries['cpu_iowait'][] = $iowait === null ? null : $iowait * 100;
            $vmSeries['memory_used'][] = ($memoryTotal && $memoryAvailable !== null) ? (1 - $memoryAvailable / $memoryTotal) * 100 : null;
            $vmSeries['disk_used'][] = $diskTotal ? $at('FilesystemMainPathUsedBytes', $t) / $diskTotal * 100 : null;
            $vmSeries['load1'][] = $at('LoadAverage1', $t);
            foreach (['net_rx', 'net_tx', 'disk_read', 'disk_write'] as $key) {
                $vmSeries[$key][] = $at($key, $t);
            }
        }

        $ch = $this->keyed($this->rows("
            SELECT {$time} AS t,
                   avg(CurrentMetric_Query) AS running,
                   max(CurrentMetric_Query) AS running_max,
                   avg(CurrentMetric_TCPConnection + CurrentMetric_HTTPConnection + CurrentMetric_MySQLConnection) AS connections,
                   avg(CurrentMetric_MemoryTracking) AS memory,
                   sum(ProfileEvent_Query) / {$step} AS qps,
                   sum(ProfileEvent_FailedQuery) / {$step} * 60 AS failed_per_minute,
                   sum(ProfileEvent_SelectedRows) / {$step} AS rows_per_second,
                   avg(CurrentMetric_Merge) AS merges
            FROM system.metric_log
            WHERE {$since}
            GROUP BY t
        "));

        $load = $this->keyed($this->rows("
            SELECT {$time} AS t, sum(query_duration_ms) / 1000 / {$step} AS query_load
            FROM system.query_log
            WHERE {$since} AND type != 'QueryStart'
            GROUP BY t
        "));

        $chSeries = [];
        foreach (['running', 'running_max', 'connections', 'memory', 'qps', 'failed_per_minute', 'rows_per_second', 'merges'] as $key) {
            $chSeries[$key] = array_map(fn ($t) => isset($ch[$t]) ? (float) $ch[$t][$key] : null, $buckets);
        }
        $chSeries['query_load'] = array_map(fn ($t) => isset($load[$t]) ? (float) $load[$t]['query_load'] : 0.0, $buckets);

        return ['labels' => $buckets, 'vm' => $vmSeries, 'analyticaldb' => $chSeries];
    }

    // MySQL history from the hp_monitor tables the refreshable views fill each minute
    public function mysqlHistory(int $seconds, int $step): array
    {
        $buckets = $this->buckets($seconds, $step);
        $names = "'".implode("', '", array_merge(self::MYSQL_GAUGES, self::MYSQL_COUNTERS))."'";

        $rows = $this->rows("
            SELECT intDiv(toUInt32(ts), {$step}) * {$step} AS t, name, avg(value) AS avg_value, max(value) AS max_value
            FROM hp_monitor.mysql_status
            WHERE ts >= now() - {$seconds} - {$step} AND name IN ({$names})
            GROUP BY t, name
        ");

        $byName = [];
        foreach ($rows as $row) {
            $byName[$row['name']][(int) $row['t']] = $row;
        }

        // Counters only ever grow; a drop means MySQL restarted, so that bucket is left empty
        $rate = function (string $name) use ($byName, $buckets, $step) {
            $out = [];
            foreach ($buckets as $t) {
                $now = $byName[$name][$t]['max_value'] ?? null;
                $before = $byName[$name][$t - $step]['max_value'] ?? null;
                $out[] = ($now === null || $before === null || $now < $before) ? null : ($now - $before) / $step;
            }

            return $out;
        };

        $series = [];
        foreach (self::MYSQL_GAUGES as $name) {
            $series[$name] = array_map(fn ($t) => isset($byName[$name][$t]) ? (float) $byName[$name][$t]['avg_value'] : null, $buckets);
        }

        $qps = $rate('Questions');
        $slow = $rate('Slow_queries');
        $statementTime = $rate('Statement_time_ps');
        $requests = $rate('Innodb_buffer_pool_read_requests');
        $diskReads = $rate('Innodb_buffer_pool_reads');
        $inserted = $rate('Innodb_rows_inserted');
        $updated = $rate('Innodb_rows_updated');
        $deleted = $rate('Innodb_rows_deleted');

        $series['qps'] = $qps;
        $series['slow_per_minute'] = array_map(fn ($v) => $v === null ? null : $v * 60, $slow);
        $series['query_load'] = array_map(fn ($v) => $v === null ? null : $v / 1e12, $statementTime);
        $series['buffer_pool_hit'] = array_map(fn ($r, $d) => ($r === null || $d === null || $r == 0) ? null : (1 - $d / $r) * 100, $requests, $diskReads);
        $series['rows_read'] = $rate('Innodb_rows_read');
        $series['rows_written'] = array_map(fn ($i, $u, $d) => ($i === null || $u === null || $d === null) ? null : $i + $u + $d, $inserted, $updated, $deleted);
        $series['lock_waits_per_minute'] = array_map(fn ($v) => $v === null ? null : $v * 60, $rate('Innodb_row_lock_waits'));
        $series['aborted_connects_per_minute'] = array_map(fn ($v) => $v === null ? null : $v * 60, $rate('Aborted_connects'));

        // Connections by user: the six busiest at their peak, the rest summed
        $connections = $this->rows("
            SELECT t, user, max(c) AS c
            FROM (
                SELECT ts, intDiv(toUInt32(ts), {$step}) * {$step} AS t, user, sum(connections) AS c
                FROM hp_monitor.mysql_connections
                WHERE ts >= now() - {$seconds}
                GROUP BY ts, t, user
            )
            GROUP BY t, user
        ");

        $peaks = [];
        $byUser = [];
        foreach ($connections as $row) {
            $peaks[$row['user']] = max($peaks[$row['user']] ?? 0, (int) $row['c']);
            $byUser[$row['user']][(int) $row['t']] = (int) $row['c'];
        }
        arsort($peaks);
        $top = array_slice(array_keys($peaks), 0, 6);

        $byUserSeries = [];
        foreach ($top as $user) {
            $byUserSeries[] = ['user' => $user === '' ? '(none)' : $user, 'data' => array_map(fn ($t) => $byUser[$user][$t] ?? null, $buckets)];
        }

        $limit = self::LIST_LIMIT;
        $statements = $this->rows("
            SELECT schema_name, digest, any(digest_text) AS digest_text,
                   max(count_star) - min(count_star) AS calls,
                   (max(sum_timer_wait) - min(sum_timer_wait)) / 1e12 AS total_seconds,
                   max(sum_rows_examined) - min(sum_rows_examined) AS rows_examined,
                   max(sum_rows_sent) - min(sum_rows_sent) AS rows_sent,
                   max(sum_errors) - min(sum_errors) AS errors,
                   max(sum_no_index_used) - min(sum_no_index_used) AS no_index_used
            FROM hp_monitor.mysql_digests
            WHERE ts >= now() - {$seconds}
            GROUP BY schema_name, digest
            HAVING calls > 0
            ORDER BY total_seconds DESC
            LIMIT {$limit}
        ");

        return ['labels' => $buckets, 'series' => $series, 'connections_by_user' => $byUserSeries, 'statements' => $statements];
    }

    private function buckets(int $seconds, int $step): array
    {
        $end = intdiv(time(), $step) * $step;

        return range($end - intdiv($seconds, $step) * $step + $step, $end, $step);
    }

    private function keyed(array $rows): array
    {
        $out = [];
        foreach ($rows as $row) {
            $out[(int) $row['t']] = $row;
        }

        return $out;
    }

    private function rows(string $sql): array
    {
        return $this->client()->select($sql)->rows();
    }
}
