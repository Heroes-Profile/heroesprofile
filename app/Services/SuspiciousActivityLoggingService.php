<?php

namespace App\Services;

use App\Models\SuspiciousActivityLog;
use Illuminate\Http\Request;

/**
 * Rows in heroesprofile_logs.suspicious_activity_log for ApiAbuseWatch's probe check:
 * internal API calls a site page wouldn't make. Production only, since local shares
 * the logs schema. Never throws.
 */
class SuspiciousActivityLoggingService
{
    public const ORIGIN_REJECTED = 'origin_rejected';

    public const INVALID_INPUT = 'invalid_input';

    public const API_NOT_FOUND = 'api_not_found';

    public const JOB_FAILED = 'job_failed';

    public static function log(Request $request, string $reason): void
    {
        self::write(ClientIpService::getClientIp($request), $request->header('User-Agent'), $request->path(), $reason);
    }

    public static function write(?string $ip, ?string $userAgent, ?string $path, string $reason): void
    {
        if (config('app.env') !== 'production') {
            return;
        }

        try {
            SuspiciousActivityLog::create([
                'ip' => $ip === null ? null : substr($ip, 0, 45),
                'user_agent' => $userAgent,
                'path' => $path === null ? null : substr($path, 0, 500),
                'reason' => $reason,
            ]);
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
