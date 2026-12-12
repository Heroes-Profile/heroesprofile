<?php

namespace App\Support;

use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;

/**
 * Which databases a request queried, for the debug box on develop, test and local.
 */
class DataSourceDebug
{
    /** @var array<string, true> */
    private static array $mysql = [];

    private static bool $analyticalDb = false;

    /** Decided by this deploy's own configuration, not the request's host. The develop deploy runs as production, so its APP_URL is what identifies it. */
    public static function allowed(): bool
    {
        return str_contains((string) config('app.url'), 'develop')
            || str_contains((string) config('app.url'), 'test.heroesprofile')
            || app()->environment(['local', 'development', 'staging']);
    }

    public static function listen(): void
    {
        DB::listen(function (QueryExecuted $query) {
            self::$mysql[$query->connectionName] = true;
        });
    }

    public static function analyticalDbQueried(): void
    {
        self::$analyticalDb = true;
    }

    /** @return list<string> */
    public static function sources(): array
    {
        $sources = self::$analyticalDb ? [AnalyticalDb::sourceLabel()] : [];
        foreach (array_keys(self::$mysql) as $connection) {
            $config = config('database.connections.'.$connection, []);
            $host = implode(',', (array) ($config['host'] ?? '?'));
            $sources[] = "MySQL $connection ($host/".($config['database'] ?? '?').')';
        }

        return $sources;
    }

    public static function summary(): string
    {
        return implode(' + ', self::sources()) ?: 'none (no database query)';
    }
}
