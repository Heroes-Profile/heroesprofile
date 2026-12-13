<?php

namespace App\Services\DatabaseVm;

use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\DB;
use RuntimeException;

// Admin database dashboard: MySQL on the database VM, live, as the mysql_vm monitoring user
class MySqlMonitor
{
    private const STATUS = [
        'Uptime', 'Threads_connected', 'Threads_running', 'Max_used_connections', 'Questions', 'Slow_queries',
        'Aborted_connects', 'Aborted_clients', 'Created_tmp_disk_tables',
        'Innodb_buffer_pool_pages_total', 'Innodb_buffer_pool_pages_free', 'Innodb_buffer_pool_pages_data',
        'Innodb_buffer_pool_pages_dirty', 'Innodb_buffer_pool_read_requests', 'Innodb_buffer_pool_reads',
        'Innodb_row_lock_current_waits', 'Innodb_row_lock_waits', 'Innodb_row_lock_time_avg',
        'Innodb_rows_read', 'Innodb_rows_inserted', 'Innodb_rows_updated', 'Innodb_rows_deleted',
    ];

    private const VARIABLES = [
        'version', 'max_connections', 'innodb_buffer_pool_size', 'max_execution_time', 'long_query_time', 'slow_query_log',
    ];

    public function snapshot(): array
    {
        $db = $this->connection();

        return [
            'status' => $this->pairs($db, 'global_status', self::STATUS),
            'variables' => $this->pairs($db, 'global_variables', self::VARIABLES),
            'connections' => $db->select("
                SELECT USER AS user, SUBSTRING_INDEX(HOST, ':', 1) AS host, COUNT(*) AS connections,
                       SUM(COMMAND <> 'Sleep') AS active
                FROM performance_schema.processlist
                WHERE COMMAND <> 'Daemon'
                GROUP BY USER, SUBSTRING_INDEX(HOST, ':', 1)
                ORDER BY connections DESC
            "),
            'processes' => $db->select("
                SELECT ID AS id, USER AS user, HOST AS host, DB AS db, COMMAND AS command, TIME AS time,
                       STATE AS state, LEFT(INFO, 2000) AS info
                FROM performance_schema.processlist
                WHERE COMMAND NOT IN ('Daemon', 'Sleep') AND ID <> CONNECTION_ID()
                ORDER BY TIME DESC
                LIMIT 200
            "),
            // Totals since MySQL started or the digest table was last reset
            'statements' => $db->select('
                SELECT SCHEMA_NAME AS schema_name, LEFT(DIGEST_TEXT, 2000) AS digest_text, COUNT_STAR AS calls,
                       SUM_TIMER_WAIT / 1e12 AS total_seconds, AVG_TIMER_WAIT / 1e12 AS avg_seconds, MAX_TIMER_WAIT / 1e12 AS max_seconds,
                       SUM_ROWS_EXAMINED AS rows_examined, SUM_ROWS_SENT AS rows_sent, SUM_ERRORS AS errors,
                       SUM_NO_INDEX_USED AS no_index_used, LAST_SEEN AS last_seen
                FROM performance_schema.events_statements_summary_by_digest
                ORDER BY SUM_TIMER_WAIT DESC
                LIMIT 25
            '),
            'tables' => $this->tables($db),
            // Statements stopped by max_execution_time (error 3024), per user, since MySQL started
            'caps' => $db->select('
                SELECT USER AS user, SUM_ERROR_RAISED AS stopped, LAST_SEEN AS last_at
                FROM performance_schema.events_errors_summary_by_user_by_error
                WHERE ERROR_NUMBER = 3024 AND SUM_ERROR_RAISED > 0
                ORDER BY SUM_ERROR_RAISED DESC
            '),
        ];
    }

    public function kill(int $id): void
    {
        $this->connection()->statement('KILL QUERY '.$id);
    }

    // Disk size from the tablespaces (needs PROCESS only), row estimates from innodb_table_stats.
    // Partitions (table#p#p0) are summed into their table.
    private function tables(ConnectionInterface $db): array
    {
        $sizes = $db->select("
            SELECT SUBSTRING_INDEX(NAME, '#', 1) AS name, SUM(FILE_SIZE) AS file_size, SUM(ALLOCATED_SIZE) AS allocated_size
            FROM information_schema.INNODB_TABLESPACES
            WHERE NAME LIKE '%/%' AND NAME NOT LIKE 'mysql/%' AND NAME NOT LIKE 'sys/%'
            GROUP BY SUBSTRING_INDEX(NAME, '#', 1)
            ORDER BY allocated_size DESC
            LIMIT 50
        ");

        $rows = [];
        foreach ($db->select("
            SELECT CONCAT(database_name, '/', SUBSTRING_INDEX(table_name, '#', 1)) AS name, SUM(n_rows) AS n_rows
            FROM mysql.innodb_table_stats
            GROUP BY CONCAT(database_name, '/', SUBSTRING_INDEX(table_name, '#', 1))
        ") as $row) {
            $rows[$row->name] = (int) $row->n_rows;
        }

        return array_map(fn ($size) => [
            'name' => $size->name,
            'file_size' => (int) $size->file_size,
            'allocated_size' => (int) $size->allocated_size,
            'rows' => $rows[$size->name] ?? null,
        ], $sizes);
    }

    private function pairs(ConnectionInterface $db, string $table, array $names): array
    {
        $placeholders = implode(', ', array_fill(0, count($names), '?'));
        $out = [];

        foreach ($db->select("SELECT VARIABLE_NAME AS name, VARIABLE_VALUE AS value FROM performance_schema.{$table} WHERE VARIABLE_NAME IN ({$placeholders})", $names) as $row) {
            $out[$row->name] = $row->value;
        }

        return $out;
    }

    private function connection(): ConnectionInterface
    {
        if (empty(config('database.connections.mysql_vm.host')) || empty(config('database.connections.mysql_vm.username'))) {
            throw new RuntimeException('MySQL on the VM is not configured (MYSQL_VM_HOST, MYSQL_VM_USERNAME).');
        }

        return DB::connection('mysql_vm');
    }
}
