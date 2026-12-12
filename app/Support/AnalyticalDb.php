<?php

namespace App\Support;

use App\Http\Middleware\TrackSlowRequests;
use ClickHouseDB\Client;
use ClickHouseDB\Exception\DatabaseException;
use ClickHouseDB\Exception\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Fluent;
use Spatie\LaravelIgnition\Facades\Flare;

/**
 * analyticaldb: the game-data database (ClickHouse on the database VM), table hp.games.
 */
class AnalyticalDb
{
    /** A site query that takes longer than this is reported to Flare */
    public const SLOW_SECONDS = 5;

    /** @var array<string, Client> */
    private static array $clients = [];

    /** Set by withTimeLimit when the caller has a fallback for a timeout, so it's reported as a warning */
    private static bool $timeoutExpected = false;

    /** The client's time limit right now, for the alert */
    private static int $timeLimit = 30;

    /** $connection: analyticaldb (the site, read-only) or analyticaldb_monitor (the admin dashboard) */
    public static function client(string $connection = 'analyticaldb'): Client
    {
        if (! isset(self::$clients[$connection])) {
            $config = config('database.connections.'.$connection);

            $client = new Client([
                'host' => $config['host'],
                'port' => $config['port'],
                'username' => $config['username'],
                'password' => $config['password'],
            ]);
            $client->database($config['database']);
            $client->setConnectTimeOut(5);
            // sent as max_execution_time; the site user's profile refuses anything over 30 s
            $client->setTimeout(30);
            // WHERE / GROUP BY / ORDER BY read the column even when the SELECT reuses its name for an alias
            // (toString(game_date) AS game_date would otherwise turn date filters into string comparisons)
            $client->settings()->set('prefer_column_name_to_alias', 1);

            self::$clients[$connection] = $client;
        }

        return self::$clients[$connection];
    }

    /** What the global debug box shows as the data source. */
    public static function sourceLabel(): string
    {
        $config = config('database.connections.analyticaldb');

        return 'analyticaldb '.$config['username'].'@'.$config['host'].'/'.$config['database'];
    }

    /**
     * Rows as Fluent, so code written for Eloquent rows reads them with ->col and ['col'] alike.
     *
     * @return Collection<int, Fluent>
     */
    public static function rows(string $sql): Collection
    {
        DataSourceDebug::analyticalDbQueried();

        $start = microtime(true);
        try {
            $statement = self::client()->select($sql);
            $rows = $statement->rows();
        } catch (\Throwable $e) {
            // A timeout the caller expected (a global page handing the query to the queue) is a warning: the page still gets its answer
            if (self::isTimeout($e)) {
                self::report(self::$timeoutExpected ? 'handed to the queue after '.self::$timeLimit.'s' : 'stopped at the '.self::$timeLimit.'s limit',
                    $sql, microtime(true) - $start, self::$timeoutExpected ? 'warning' : 'error', [
                        'clickhouse_error' => mb_substr($e->getMessage(), 0, 1000),
                    ]);
            }
            throw $e;
        }

        $seconds = microtime(true) - $start;
        if ($seconds > self::SLOW_SECONDS) {
            $readRows = rescue(fn () => $statement->statistics('rows_read'), null, false);
            self::report('slow', $sql, $seconds, 'warning', [
                'rows_read' => $readRows,
                'bytes_read' => rescue(fn () => $statement->statistics('bytes_read'), null, false),
                'rows_returned' => count($rows),
            ], $readRows !== null ? number_format($readRows).' rows read' : null);
        }

        return collect($rows)->map(fn ($row) => new Fluent($row));
    }

    /**
     * To Flare, naming the code that ran the query (Class::method, file:line) so it can be found from the alert.
     * Production web requests only, the queue's Cloud Tasks runs included (marked [queue]); not console commands.
     */
    private static function report(string $what, string $sql, float $seconds, string $level, array $context, ?string $detail = null): void
    {
        $request = request();
        if (config('app.env') !== 'production' || app()->runningInConsole()) {
            return;
        }
        $queueRun = $request->hasHeader('X-CloudTasks-TaskName');

        // The first frame outside this class is the caller; the frame before it holds the line it called from
        $trace = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 15);
        $caller = 'unknown';
        $location = '';
        foreach ($trace as $i => $frame) {
            if (($frame['class'] ?? null) !== self::class) {
                $caller = str_replace('App\\Http\\Controllers\\', '', $frame['class'] ?? '').'::'.$frame['function'];
                $callSite = $trace[$i - 1] ?? [];
                $location = isset($callSite['file']) ? str_replace(base_path().DIRECTORY_SEPARATOR, '', $callSite['file']).':'.$callSite['line'] : '';
                break;
            }
        }

        $seconds = round($seconds, 2);
        foreach ([
            'caller' => $caller,
            'queue_run' => $queueRun,
            'location' => $location,
            'duration_seconds' => $seconds,
            'time_limit_seconds' => self::$timeLimit,
            'url' => $request->fullUrlWithoutQuery(TrackSlowRequests::HIDDEN_INPUT),
            'method' => $request->method(),
            'route' => optional($request->route())->getName() ?? $request->path(),
            'input' => $request->except(TrackSlowRequests::HIDDEN_INPUT),
            ...$context,
            'sql' => mb_substr($sql, 0, 5000),
        ] as $key => $value) {
            Flare::context($key, $value);
        }

        $detail = $detail ? ", {$detail}" : '';
        $queue = $queueRun ? ' [queue]' : '';
        Flare::reportMessage("analyticaldb{$queue} query {$what} ({$seconds}s{$detail}) in {$caller} ({$location})", $level);
    }

    /** One value of a game from hp.games (any of its rows), null when the game isn't there */
    public static function gameValue(int $replayId, string $expression): mixed
    {
        return self::rows("SELECT $expression AS value FROM hp.games WHERE replay_id = $replayId LIMIT 1")->first()?->value;
    }

    /** Runs $query under a shorter time limit than the client's 30 s, then puts 30 s back. $timeoutExpected: the caller falls back on a timeout, so it's reported as a warning, not an error */
    public static function withTimeLimit(int $seconds, callable $query, bool $timeoutExpected = false): mixed
    {
        $client = self::client();
        $client->setTimeout($seconds);
        $wasExpected = self::$timeoutExpected;
        self::$timeoutExpected = $timeoutExpected;
        self::$timeLimit = $seconds;
        try {
            return $query();
        } finally {
            $client->setTimeout(30);
            self::$timeoutExpected = $wasExpected;
            self::$timeLimit = 30;
        }
    }

    /** Stopped by its time limit: by ClickHouse (TIMEOUT_EXCEEDED) or by the HTTP client hanging up at the same moment */
    public static function isTimeout(\Throwable $e): bool
    {
        return ($e instanceof DatabaseException && $e->getCode() === 159)
            || ($e instanceof QueryException && $e->getCode() === CURLE_OPERATION_TIMEDOUT);
    }

    /** A SQL list of integers, from an id or array of ids. */
    public static function ints(mixed $values): string
    {
        return implode(', ', array_map('intval', (array) $values));
    }
}
