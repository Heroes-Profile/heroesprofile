<?php

namespace App\Services;

use App\Http\Middleware\EnforceApiQuota;
use App\Http\Middleware\TrackSlowRequests;
use App\Models\Api\ApiUsage;
use App\Services\Api\ApiActiveJobLimiter;
use App\Support\AnalyticalDb;
use App\Support\DatabaseTimer;
use App\Support\GlobalCacheFreshness;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Database\Connection;
use Illuminate\Database\Events\ConnectionEstablished;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Spatie\LaravelIgnition\Facades\Flare;

class GlobalQueryService
{
    // Public for ApiJobOwner, whose markers must live as long as the job record
    public const STATUS_TTL_SECONDS = 7200;

    /**
     * What the `global-queries` queue is configured to retry. A failed job is not
     * finished until the queue has spent these.
     */
    private const MAX_ATTEMPTS = 3;

    /**
     * Request attribute set only by the public API, after its own support check and
     * batch rate limit. Without it `group_by_map` is ignored, so the site's anonymous
     * routes can't be made to fan one request out into a query per map.
     */
    public const GROUP_BY_MAP_ALLOWED = 'global.group_by_map_allowed';

    /** Worker jobs past this are reported to Flare as a warning. */
    private const SLOW_JOB_SECONDS = 600;

    /** An attempt that ran longer than this is never retried, whatever stopped it. */
    private const NO_RETRY_AFTER_SECONDS = 600;

    /** MySQL stops any one SELECT of an API job past this. */
    private const API_QUERY_LIMIT_SECONDS = 2700;

    /** Cloud Run's request timeout on the worker. Nothing runs longer. */
    private const WORKER_LIFETIME_SECONDS = 3600;

    /** Cloud Tasks' `maxRetryDuration`: a retry that hasn't come by then won't. */
    private const RETRY_WINDOW_SECONDS = 3600;

    /** Slack before a job past its deadline is taken for dead. */
    private const DEAD_GRACE_SECONDS = 120;

    /** How long inputs that ran past the API limit are refused without running. */
    private const TOO_LARGE_REMEMBER_SECONDS = 86400;

    private const START_LOCK_SECONDS = 30;

    private const START_WAIT_SECONDS = 5;

    public const TOO_LARGE_MESSAGE = 'This query ran past its time limit and was stopped. Narrow it'
        .' — a shorter timeframe, or fewer game types, leagues, maps or heroes — and try again.'
        .' The same request is refused for 24 hours.';

    // What callers see for a failed query; the exception itself is only logged
    private const FAILED_MESSAGE = 'The query failed. Try again in a moment.';

    /** Set while an API job runs, so connections opened mid-job get the limit too. */
    private static ?int $queryLimitMs = null;

    public function handle(
        string $cacheKey,
        string $handlerClass,
        string $handlerMethod,
        array $requestData,
        int $cacheTtlSeconds
    ): JsonResponse {
        $cache = Cache::store('database');
        $bypassCache = app(GlobalDataService::class)->shouldBypassGlobalCache();
        $cacheIndexKey = $this->cacheIndexKey($cacheKey);

        if ($bypassCache) {
            $cache->forget($cacheKey);
            $cache->forget($cacheIndexKey);
        }

        if (! $bypassCache && $cacheTtlSeconds > 0) {
            $cached = $cache->get($cacheKey);
            if ($cached !== null) {
                return response()->json($cached)
                    ->header('X-Global-Cache-Status', 'fresh')
                    ->header('X-Global-Async-Mode', 'cache-hit');
            }
        }

        return $this->startOnce($cacheIndexKey, fn (array $running) => $this->acceptedResponse($running['job_id'], $running['status']), function () use ($cache, $cacheKey, $cacheIndexKey, $handlerClass, $handlerMethod, $requestData, $cacheTtlSeconds, $bypassCache) {
            if ($refusal = $this->tooLargeRefusal($cacheKey)) {
                return $refusal;
            }

            return app(ApiActiveJobLimiter::class)->guard(function () use ($cache, $cacheKey, $cacheIndexKey, $handlerClass, $handlerMethod, $requestData, $cacheTtlSeconds, $bypassCache) {
                $jobId = (string) Str::uuid();

                $jobPayload = [
                    'status' => 'pending',
                    'cache_key' => $cacheKey,
                    'handler_class' => $handlerClass,
                    'handler_method' => $handlerMethod,
                    'request' => $requestData,
                    'cache_ttl_seconds' => $cacheTtlSeconds,
                    'origin' => $this->origin(),
                    'requester' => $this->requester(),
                    'billed_to' => EnforceApiQuota::meteredAs(request()),
                    'error' => null,
                ];

                $cache->put($this->jobKey($jobId), $jobPayload, self::STATUS_TTL_SECONDS);
                $cache->put($cacheIndexKey, [
                    'job_id' => $jobId,
                    'status' => 'pending',
                ], self::STATUS_TTL_SECONDS);

                try {
                    app(CloudTasksDispatcher::class)->dispatch($jobId);
                } catch (\Throwable $e) {
                    $cache->forget($this->jobKey($jobId));
                    $cache->forget($cacheIndexKey);
                    Log::error('Failed to enqueue Cloud Task after retries', [
                        'job_id' => $jobId,
                        'error' => $e->getMessage(),
                    ]);
                    throw $e;
                }

                return [$jobId, $this->withBypassHeader($this->acceptedResponse($jobId, 'pending'), $bypassCache)];
            });
        });
    }

    public function dispatchAsync(
        string $cacheKey,
        string $handlerClass,
        string $handlerMethod,
        array $requestData,
        int $cacheTtlSeconds
    ): JsonResponse {
        $cache = Cache::store('database');
        $cacheIndexKey = $this->cacheIndexKey($cacheKey);

        return $this->startOnce($cacheIndexKey, fn (array $running) => $this->acceptedResponse($running['job_id'], $running['status']), function () use ($cache, $cacheKey, $cacheIndexKey, $handlerClass, $handlerMethod, $requestData, $cacheTtlSeconds) {
            if ($refusal = $this->tooLargeRefusal($cacheKey)) {
                return $refusal;
            }

            return app(ApiActiveJobLimiter::class)->guard(function () use ($cache, $cacheKey, $cacheIndexKey, $handlerClass, $handlerMethod, $requestData, $cacheTtlSeconds) {
                $jobId = (string) Str::uuid();

                $jobPayload = [
                    'status' => 'pending',
                    'cache_key' => $cacheKey,
                    'handler_class' => $handlerClass,
                    'handler_method' => $handlerMethod,
                    'request' => $requestData,
                    'cache_ttl_seconds' => $cacheTtlSeconds,
                    'origin' => $this->origin(),
                    'requester' => $this->requester(),
                    'billed_to' => EnforceApiQuota::meteredAs(request()),
                    'error' => null,
                ];

                $cache->put($this->jobKey($jobId), $jobPayload, self::STATUS_TTL_SECONDS);
                $cache->put($cacheIndexKey, ['job_id' => $jobId, 'status' => 'pending'], self::STATUS_TTL_SECONDS);

                try {
                    app(CloudTasksDispatcher::class)->dispatch($jobId);
                } catch (\Throwable $e) {
                    $cache->forget($this->jobKey($jobId));
                    $cache->forget($cacheIndexKey);
                    Log::error('Failed to enqueue Cloud Task (dispatchAsync)', [
                        'job_id' => $jobId,
                        'error' => $e->getMessage(),
                    ]);
                    throw $e;
                }

                return [$jobId, $this->acceptedResponse($jobId, 'pending')];
            });
        });
    }

    public function dispatchIfNotPending(
        string $cacheKey,
        string $handlerClass,
        string $handlerMethod,
        array $requestData,
        int $cacheTtlSeconds
    ): ?string {
        $cache = Cache::store('database');
        $cacheIndexKey = $this->cacheIndexKey($cacheKey);

        return $this->startOnce($cacheIndexKey, fn (array $running) => $running['job_id'] ?? null, function () use ($cache, $cacheKey, $cacheIndexKey, $handlerClass, $handlerMethod, $requestData, $cacheTtlSeconds) {
            $jobId = (string) Str::uuid();

            $jobPayload = [
                'status' => 'pending',
                'cache_key' => $cacheKey,
                'handler_class' => $handlerClass,
                'handler_method' => $handlerMethod,
                'request' => $requestData,
                'cache_ttl_seconds' => $cacheTtlSeconds,
                'origin' => $this->origin(),
                'error' => null,
            ];

            $cache->put($this->jobKey($jobId), $jobPayload, self::STATUS_TTL_SECONDS);
            $cache->put($cacheIndexKey, [
                'job_id' => $jobId,
                'status' => 'pending',
            ], self::STATUS_TTL_SECONDS);

            try {
                app(CloudTasksDispatcher::class)->dispatch($jobId);
            } catch (\Throwable $e) {
                $cache->forget($this->jobKey($jobId));
                $cache->forget($cacheIndexKey);
                Log::error('Failed to enqueue Cloud Task (dispatchIfNotPending)', [
                    'job_id' => $jobId,
                    'error' => $e->getMessage(),
                ]);

                return null;
            }

            return $jobId;
        });
    }

    /**
     * Joins the run already going for this query, or starts one. Checked again under a lock, so two identical requests
     * together share a run.
     *
     * @param  callable(array<string, mixed>): mixed  $join
     * @param  callable(): mixed  $start
     */
    private function startOnce(string $cacheIndexKey, callable $join, callable $start): mixed
    {
        $cache = Cache::store('database');

        $running = $cache->get($cacheIndexKey);
        if ($this->stillRunning($running)) {
            return $join($running);
        }

        $lock = $cache->lock('global_query_start:'.sha1($cacheIndexKey), self::START_LOCK_SECONDS);

        try {
            $lock->block(self::START_WAIT_SECONDS);
        } catch (LockTimeoutException) {
            // At worst the query runs twice
            return $start();
        }

        try {
            $running = $cache->get($cacheIndexKey);

            return $this->stillRunning($running) ? $join($running) : $start();
        } finally {
            $lock->release();
        }
    }

    public function poll(string $jobId): JsonResponse
    {
        $cache = Cache::store('database');
        $job = $cache->get($this->jobKey($jobId));

        if (! is_array($job)) {
            return response()->json([
                'async' => true,
                'status' => 'not_found',
                'job_id' => $jobId,
            ], 404);
        }

        if ($job['status'] === 'complete') {
            $data = $cache->get($job['cache_key']);

            if ($data === null) {
                return response()->json([
                    'async' => true,
                    'status' => 'failed',
                    'job_id' => $jobId,
                    'error' => 'Cached result missing after job completion.',
                ], 500);
            }

            return response()->json($data)
                ->header('X-Global-Cache-Status', 'fresh');
        }

        if ($job['status'] === 'failed' && ($job['error_code'] ?? null) === 'query_too_large') {
            return response()->json([
                'async' => true,
                'status' => 'failed',
                'job_id' => $jobId,
                'error_code' => 'query_too_large',
                'error' => self::TOO_LARGE_MESSAGE,
            ], 422);
        }

        if ($this->isDead($job)) {
            return response()->json([
                'async' => true,
                'status' => 'failed',
                'job_id' => $jobId,
                'error' => 'The query stopped without finishing.',
            ], 500);
        }

        if ($job['status'] === 'failed') {
            // Cloud Tasks has another attempt coming, so the job is still running.
            if (($job['attempts'] ?? self::MAX_ATTEMPTS) < self::MAX_ATTEMPTS) {
                return $this->acceptedResponse($jobId, 'processing');
            }

            return response()->json([
                'async' => true,
                'status' => 'failed',
                'job_id' => $jobId,
                'error' => self::FAILED_MESSAGE,
            ], 500);
        }

        return $this->acceptedResponse($jobId, $job['status']);
    }

    /**
     * @param  int  $attempt  Which of the queue's attempts this is, counting from 1.
     *                        A job is only terminally failed once these run out.
     */
    public function runJob(string $jobId, int $attempt = 1): void
    {
        ignore_user_abort(true);
        ini_set('max_execution_time', '900');

        $cache = Cache::store('database');
        $job = $cache->get($this->jobKey($jobId));

        if (! is_array($job)) {
            throw new \RuntimeException("Job {$jobId} not found.");
        }

        if ($job['status'] === 'complete') {
            return;
        }

        // Already running: Cloud Tasks delivered the task twice, or retried one whose
        // worker it lost track of. A second copy would run the same query alongside the
        // first. If that worker died, the job closes once past its deadline (isDead()),
        // and a failed attempt is marked `failed`, not `processing`, so real retries run.
        if ($job['status'] === 'processing' && ! $this->isDead($job)) {
            return;
        }

        $job = $this->markProcessing($jobId, $job);

        // The worker's own request body is only the job id. Set before running so a
        // crash, out-of-memory included, is reported with what was actually asked.
        $input = Arr::except($job['request'] ?? [], TrackSlowRequests::HIDDEN_INPUT);
        Flare::context('job_handler', $job['handler_class'].'@'.$job['handler_method']);
        Flare::context('job_origin', $job['origin'] ?? 'unknown');
        Flare::context('job_input', $input);
        Flare::context('job_attempt', $attempt);

        $start = microtime(true);
        $dbMark = DatabaseTimer::mark();
        $limited = ($job['origin'] ?? null) === 'api';
        AnalyticalDb::useQueueConnection();

        if ($limited) {
            $this->limitQueries(self::API_QUERY_LIMIT_SECONDS);
        }

        try {
            $handler = app($job['handler_class']);

            if (! method_exists($handler, $job['handler_method'])) {
                throw new \RuntimeException("Handler method {$job['handler_method']} not found.");
            }

            $request = new Request($job['request']);
            $data = $handler->{$job['handler_method']}($request);

            $this->markComplete($jobId, $job, $data);

            $seconds = round(microtime(true) - $start, 2);

            Log::info('Global query job complete', [
                'job_id' => $jobId,
                'cache_key' => $job['cache_key'],
            ]);
        } catch (\Throwable $exception) {
            // API only: site queries are expected to return, so a site timeout is ours to fix, never remembered
            $tooLarge = $limited && ($this->isQueryTimeout($exception) || AnalyticalDb::isTimeout($exception));
            $killed = $this->isQueryKilled($exception);
            $ranTooLong = microtime(true) - $start > self::NO_RETRY_AFTER_SECONDS;

            Log::error('Global query job failed', [
                'job_id' => $jobId,
                'cache_key' => $job['cache_key'],
                'too_large' => $tooLarge,
                'killed' => $killed,
                'error' => $exception->getMessage(),
            ]);

            // Once per job, not per retry
            if ($attempt === 1 && isset($job['requester'])) {
                SuspiciousActivityLoggingService::write(
                    $job['requester']['ip'],
                    $job['requester']['user_agent'],
                    class_basename($job['handler_class']).'@'.$job['handler_method'],
                    SuspiciousActivityLoggingService::JOB_FAILED
                );
            }

            if ($tooLarge) {
                $this->markTooLarge($jobId, $job);
            } else {
                $this->markFailed($jobId, $job, $exception->getMessage(), ($ranTooLong || $killed) ? self::MAX_ATTEMPTS : $attempt);
            }

            $this->chargeJob($job, $start, $dbMark);

            if ($tooLarge) {
                foreach (array_keys(DB::getConnections()) as $name) {
                    DB::purge($name);
                }

                return;
            }

            // Answered 200 so Cloud Tasks doesn't retry it.
            if ($ranTooLong || $killed) {
                report($exception);

                return;
            }

            throw $exception;
        } finally {
            if ($limited) {
                $this->liftQueryLimit();
            }
        }

        $this->chargeJob($job, $start, $dbMark);

        // Outside the try: the job is already complete, and a reporting failure must
        // not mark it failed.
        if ($seconds >= self::SLOW_JOB_SECONDS) {
            Flare::context('duration_seconds', $seconds);
            Flare::reportMessage(
                "Slow job ({$seconds}s): ".class_basename($job['handler_class']).'@'.$job['handler_method'],
                'warning'
            );
        }
    }

    /**
     * Charges a run's worker and database time to the account that started the
     * job. Every attempt is charged, since every attempt held both. Never allowed
     * to fail the job.
     */
    private function chargeJob(array $job, float $start, float $dbMark): void
    {
        $billedTo = $job['billed_to'] ?? null;

        if (! is_array($billedTo)) {
            return;
        }

        try {
            ApiUsage::addTime(
                (int) $billedTo['account_id'],
                (string) $billedTo['endpoint'],
                (int) round((microtime(true) - $start) * 1000),
                DatabaseTimer::since($dbMark)
            );
        } catch (\Throwable $exception) {
            Log::warning('Charging job usage failed', [
                'account_id' => $billedTo['account_id'] ?? null,
                'error' => $exception->getMessage(),
            ]);
        }
    }

    /**
     * Sets MySQL's per-statement limit on every connection, open or opened later,
     * until liftQueryLimit(). MySQL stops the SELECT itself, so it ends even if
     * this worker has already been killed.
     */
    private function limitQueries(int $seconds): void
    {
        $milliseconds = $seconds * 1000;
        $listening = self::$queryLimitMs !== null;
        self::$queryLimitMs = $milliseconds;

        foreach (DB::getConnections() as $connection) {
            $this->applyQueryLimit($connection, $milliseconds);
        }

        if (! $listening) {
            Event::listen(ConnectionEstablished::class, function (ConnectionEstablished $event) {
                if (self::$queryLimitMs !== null) {
                    $this->applyQueryLimit($event->connection, self::$queryLimitMs);
                }
            });
        }
    }

    private function liftQueryLimit(): void
    {
        self::$queryLimitMs = null;

        foreach (DB::getConnections() as $connection) {
            if ($connection->getRawPdo() instanceof \PDO) {
                $this->applyQueryLimit($connection, 0);
            }
        }
    }

    private function applyQueryLimit(Connection $connection, int $milliseconds): void
    {
        if ($connection->getDriverName() !== 'mysql') {
            return;
        }

        try {
            $connection->statement('SET SESSION max_execution_time = '.$milliseconds);
        } catch (\Throwable $exception) {
            Log::warning('Setting the query time limit failed', [
                'connection' => $connection->getName(),
                'error' => $exception->getMessage(),
            ]);
        }
    }

    /** MySQL's "maximum statement execution time exceeded", anywhere in the chain, or analyticaldb's time limit */
    private function isQueryTimeout(\Throwable $exception): bool
    {
        return $this->hasMysqlError($exception, 3024) || AnalyticalDb::isTimeout($exception);
    }

    /** Stopped by hand with `KILL QUERY`, so it isn't run again. */
    private function isQueryKilled(\Throwable $exception): bool
    {
        return $this->hasMysqlError($exception, 1317);
    }

    private function hasMysqlError(\Throwable $exception, int $code): bool
    {
        for ($e = $exception; $e !== null; $e = $e->getPrevious()) {
            if ($e instanceof QueryException && (int) ($e->errorInfo[1] ?? 0) === $code) {
                return true;
            }
        }

        return false;
    }

    private function markTooLarge(string $jobId, array $job): void
    {
        $job['error_code'] = 'query_too_large';
        $this->markFailed($jobId, $job, self::TOO_LARGE_MESSAGE, self::MAX_ATTEMPTS);

        Cache::store('database')->put($this->tooLargeKey($job['cache_key']), true, self::TOO_LARGE_REMEMBER_SECONDS);
    }

    /** An API request for inputs stopped as too large in the last 24 hours */
    public function isTooLarge(string $cacheKey): bool
    {
        return $this->origin() === 'api' && Cache::store('database')->has($this->tooLargeKey($cacheKey));
    }

    /** An API request for inputs already stopped as too large, answered without running. */
    private function tooLargeRefusal(string $cacheKey): ?JsonResponse
    {
        if (! $this->isTooLarge($cacheKey)) {
            return null;
        }

        return response()->json([
            'error' => ['code' => 'query_too_large', 'message' => __(self::TOO_LARGE_MESSAGE)],
        ], 422);
    }

    private function tooLargeKey(string $cacheKey): string
    {
        return 'global_too_large:'.hash('sha256', $cacheKey);
    }

    /** Whether a cache index entry points at a job that is really still going. */
    private function stillRunning(mixed $existing): bool
    {
        if (! is_array($existing) || ! in_array($existing['status'] ?? null, ['pending', 'processing'], true)) {
            return false;
        }

        $job = Cache::store('database')->get($this->jobKey($existing['job_id']));

        return ! is_array($job) || ! $this->isDead($job);
    }

    /**
     * A job whose worker was killed, so nothing will ever mark it finished: still
     * processing past the longest it could run, or failed and waiting on a retry
     * that is past the queue's retry window.
     */
    private function isDead(array $job): bool
    {
        $startedAt = $job['started_at'] ?? null;

        if ($startedAt === null) {
            return false;
        }

        $deadline = match (true) {
            $job['status'] === 'processing' => ($job['origin'] ?? null) === 'api'
                ? self::API_QUERY_LIMIT_SECONDS
                : self::WORKER_LIFETIME_SECONDS,
            $job['status'] === 'failed' && ($job['attempts'] ?? self::MAX_ATTEMPTS) < self::MAX_ATTEMPTS => self::RETRY_WINDOW_SECONDS,
            default => null,
        };

        return $deadline !== null && time() - (int) $startedAt > $deadline + self::DEAD_GRACE_SECONDS;
    }

    /**
     * Who created the job. Keys are shared, so anyone asking the same question
     * afterwards waits on this job rather than starting their own.
     */
    private function origin(): string
    {
        $request = request();

        if ($request->hasHeader('X-CloudTasks-TaskName')) {
            return 'worker';
        }

        return str_starts_with($request->route()?->getName() ?? '', 'api.external.') ? 'api' : 'site';
    }

    /**
     * The site visitor who started the job, so a failure can be traced back to them.
     * API jobs have their account instead.
     *
     * @return array{ip: ?string, user_agent: ?string}|null
     */
    private function requester(): ?array
    {
        if ($this->origin() !== 'site') {
            return null;
        }

        $request = request();

        return [
            'ip' => ClientIpService::getClientIp($request),
            'user_agent' => $request->header('User-Agent'),
        ];
    }

    /**
     * Whether a job is still queued or running. A failed job with an attempt still
     * coming counts.
     */
    public function isOpen(mixed $job): bool
    {
        if (! is_array($job)) {
            return false;
        }

        if ($this->isDead($job)) {
            return false;
        }

        return match ($job['status']) {
            'pending', 'processing' => true,
            'failed' => ($job['attempts'] ?? self::MAX_ATTEMPTS) < self::MAX_ATTEMPTS,
            default => false,
        };
    }

    public function jobKey(string $jobId): string
    {
        return 'global_job:'.$jobId;
    }

    public function cacheIndexKey(string $cacheKey): string
    {
        return 'global_job_by_cache:'.hash('sha256', $cacheKey);
    }

    private function markProcessing(string $jobId, array $job): array
    {
        $cache = Cache::store('database');

        $job['status'] = 'processing';
        $job['started_at'] = time();
        $cache->put($this->jobKey($jobId), $job, self::STATUS_TTL_SECONDS);
        $cache->put($this->cacheIndexKey($job['cache_key']), [
            'job_id' => $jobId,
            'status' => 'processing',
        ], self::STATUS_TTL_SECONDS);

        return $job;
    }

    private function markComplete(string $jobId, array $job, mixed $data): void
    {
        $cache = Cache::store('database');
        $ttl = max(60, (int) ($job['cache_ttl_seconds'] ?? 3600));

        $cache->put($job['cache_key'], $data, $ttl);
        GlobalCacheFreshness::stamp($job['cache_key'], $ttl);

        $job['status'] = 'complete';
        $job['error'] = null;
        $cache->put($this->jobKey($jobId), $job, self::STATUS_TTL_SECONDS);
        $cache->put($this->cacheIndexKey($job['cache_key']), [
            'job_id' => $jobId,
            'status' => 'complete',
        ], self::STATUS_TTL_SECONDS);
    }

    private function markFailed(string $jobId, array $job, string $error, int $attempt = 1): void
    {
        $cache = Cache::store('database');

        $job['status'] = 'failed';
        $job['error'] = $error;
        $job['attempts'] = $attempt;
        $cache->put($this->jobKey($jobId), $job, self::STATUS_TTL_SECONDS);

        // Cloud Tasks retries up to MAX_ATTEMPTS. Until the last one the job is still in
        // flight, so its index stays and a fresh request waits for it instead of starting
        // a duplicate.
        if ($attempt < self::MAX_ATTEMPTS) {
            $cache->put($this->cacheIndexKey($job['cache_key']), [
                'job_id' => $jobId,
                'status' => 'processing',
            ], self::STATUS_TTL_SECONDS);

            return;
        }

        $cache->forget($this->cacheIndexKey($job['cache_key']));
    }

    private function acceptedResponse(string $jobId, string $status): JsonResponse
    {
        return response()->json([
            'async' => true,
            'status' => $status,
            'job_id' => $jobId,
        ], 202)
            ->header('X-Global-Async-Mode', 'accepted')
            ->header('X-Global-Job-Id', $jobId);
    }

    private function withBypassHeader(JsonResponse $response, bool $bypassCache): JsonResponse
    {
        if ($bypassCache) {
            $response->header('X-Global-Cache-Bypass', 'true');
        }

        return $response;
    }
}
