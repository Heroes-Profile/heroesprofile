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

    /** TOO_MANY_SIMULTANEOUS_QUERIES: a query is tried up to this many times, a random 1-3s apart */
    private const TOO_MANY_AT_ONCE = 202;

    private const TOO_MANY_AT_ONCE_TRIES = 5;

    private const TOO_MANY_AT_ONCE_WAIT_MS = [1000, 3000];

    /** @var array<string, Client> */
    private static array $clients = [];

    /** Set by withTimeLimit when the caller has a fallback for a timeout, so it's reported as a warning */
    private static bool $timeoutExpected = false;

    /** The site user's limit per query; its profile refuses anything longer */
    public const SITE_SECONDS = 30;

    /** The queue user's limit per query, for global queries handed to the background queue */
    public const QUEUE_SECONDS = 300;

    /** The connection self::client() gives: analyticaldb, or analyticaldb_queue inside a queue job */
    private static string $connection = 'analyticaldb';

    /** The client's time limit right now, for the alert */
    private static int $timeLimit = self::SITE_SECONDS;

    /** When withTimeLimit's time runs out (microtime), shared by every query it runs */
    private static ?float $deadline = null;

    /**
     * $connection: analyticaldb (the site, read-only), analyticaldb_queue (the global queue's jobs) or
     * analyticaldb_monitor (the admin dashboard). Null: the one this request reads with.
     */
    public static function client(?string $connection = null): Client
    {
        $connection ??= self::$connection;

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
            // sent as max_execution_time; each user's profile refuses anything over its own limit
            $client->setTimeout($connection === 'analyticaldb_queue' ? self::QUEUE_SECONDS : self::SITE_SECONDS);
            // WHERE / GROUP BY / ORDER BY read the column even when the SELECT reuses its name for an alias
            // (toString(game_date) AS game_date would otherwise turn date filters into string comparisons)
            $client->settings()->set('prefer_column_name_to_alias', 1);
            // gzip responses: Cloud Run sits in other zones than the DB VM, and inter-zone bytes are billed
            $client->enableHttpCompression();

            self::$clients[$connection] = $client;
        }

        return self::$clients[$connection];
    }

    /**
     * The rest of this request reads as the queue user: longer queries, more threads, a few at once. Stays the
     * site user where the queue user isn't set up (local).
     */
    public static function useQueueConnection(): void
    {
        if (config('database.connections.analyticaldb_queue.username')) {
            self::$connection = 'analyticaldb_queue';
            self::$timeLimit = self::QUEUE_SECONDS;
        }
    }

    /** The current connection's own limit per query */
    private static function baseSeconds(): int
    {
        return self::$connection === 'analyticaldb_queue' ? self::QUEUE_SECONDS : self::SITE_SECONDS;
    }

    /** Hosts a local or test ClickHouse runs on (analyticaldb: the docker-compose service) */
    private const LOCAL_HOSTS = ['127.0.0.1', 'localhost', '::1', 'analyticaldb'];

    /** Whether analyticaldb is a local or test ClickHouse, the only place anything may drop or empty its tables */
    public static function isLocal(): bool
    {
        return in_array(config('database.connections.analyticaldb.host'), self::LOCAL_HOSTS, true);
    }

    /** What the debug boxes show as the data source: which database, never its host or user */
    public static function sourceLabel(): string
    {
        return 'analyticaldb';
    }

    /** Whether a query was refused because the user is at its limit of queries at once, with tries left; one usually finishes within seconds */
    public static function shouldRetry(DatabaseException $e, int $try): bool
    {
        return $e->getCode() === self::TOO_MANY_AT_ONCE && $try < self::TOO_MANY_AT_ONCE_TRIES;
    }

    /** Random wait, so a refused burst doesn't retry in lockstep */
    public static function waitForSlot(): void
    {
        usleep(random_int(...self::TOO_MANY_AT_ONCE_WAIT_MS) * 1000);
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
        $waited = 0.0;
        try {
            for ($try = 1; ; $try++) {
                try {
                    $tryStart = microtime(true);
                    self::applyDeadline();
                    $statement = self::client()->select($sql);
                    $rows = $statement->rows();
                    break;
                } catch (DatabaseException $e) {
                    if (! self::shouldRetry($e, $try)) {
                        throw $e;
                    }
                    $wait = microtime(true);
                    self::waitForSlot();
                    $waited += microtime(true) - $wait;
                }
            }
        } catch (\Throwable $e) {
            // A timeout the caller expected (a global page handing the query to the queue) is a warning: the page still gets its answer
            if (self::isTimeout($e)) {
                self::report(self::$timeoutExpected ? 'handed to the queue after '.self::$timeLimit.'s' : 'stopped at the '.self::$timeLimit.'s limit',
                    $sql, microtime(true) - $start, self::$timeoutExpected ? 'warning' : 'error', [
                        'clickhouse_error' => mb_substr($e->getMessage(), 0, 1000),
                        ...self::retryContext($try, $waited),
                    ]);
            }
            throw $e;
        }

        // The try that answered, not the time spent waiting for a slot
        $seconds = microtime(true) - $tryStart;
        if ($seconds > self::SLOW_SECONDS) {
            $readRows = rescue(fn () => $statement->statistics('rows_read'), null, false);
            self::report('slow', $sql, $seconds, 'warning', [
                'rows_read' => $readRows,
                'bytes_read' => rescue(fn () => $statement->statistics('bytes_read'), null, false),
                'rows_returned' => count($rows),
                ...self::retryContext($try, $waited),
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

    /** For an alert on a query that was refused as too many at once before it ran */
    private static function retryContext(int $try, float $waited): array
    {
        return $try > 1 ? ['too_many_at_once_retries' => $try - 1, 'waited_seconds' => round($waited, 2)] : [];
    }

    /** One value of a game from hp.games (any of its rows), null when the game isn't there */
    public static function gameValue(int $replayId, string $expression): mixed
    {
        return self::rows("SELECT $expression AS value FROM hp.games WHERE replay_id = $replayId LIMIT 1")->first()?->value;
    }

    /**
     * Runs $query, every analyticaldb query in it included, within $seconds in all: each query gets the time left.
     * $timeoutExpected: the caller falls back on a timeout, so it's reported as a warning, not an error
     */
    public static function withTimeLimit(int $seconds, callable $query, bool $timeoutExpected = false): mixed
    {
        $was = [self::$deadline, self::$timeLimit, self::$timeoutExpected];
        $deadline = microtime(true) + $seconds;
        self::$deadline = self::$deadline === null ? $deadline : min(self::$deadline, $deadline);
        self::$timeLimit = $seconds;
        self::$timeoutExpected = $timeoutExpected;
        try {
            return $query();
        } finally {
            [self::$deadline, self::$timeLimit, self::$timeoutExpected] = $was;
            self::client()->setTimeout(self::$deadline === null ? self::baseSeconds() : max(1, (int) ceil(self::$deadline - microtime(true))));
        }
    }

    /** The next query's limit: the time withTimeLimit has left, or a timeout straight away once it's spent */
    private static function applyDeadline(): void
    {
        if (self::$deadline === null) {
            return;
        }

        $left = self::$deadline - microtime(true);
        if ($left < 0.5) {
            throw DatabaseException::fromClickHouse('The '.self::$timeLimit.'s time limit ran out before this query started', 159);
        }
        self::client()->setTimeout(max(1, (int) floor($left)));
    }

    /**
     * Stopped by its time limit: by ClickHouse (TIMEOUT_EXCEEDED, or TOO_SLOW when it estimates it won't finish in time)
     * or by the HTTP client hanging up at the same moment
     */
    public static function isTimeout(\Throwable $e): bool
    {
        return ($e instanceof DatabaseException && in_array($e->getCode(), [159, 160], true))
            || ($e instanceof QueryException && $e->getCode() === CURLE_OPERATION_TIMEDOUT);
    }

    /** A SQL list of integers, from an id or array of ids. An empty list is -1, so IN (...) matches nothing, as MySQL's empty whereIn did */
    public static function ints(mixed $values): string
    {
        $values = (array) $values;

        return $values === [] ? '-1' : implode(', ', array_map('intval', $values));
    }
}
