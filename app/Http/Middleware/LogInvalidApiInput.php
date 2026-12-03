<?php

namespace App\Http\Middleware;

use App\Services\SuspiciousActivityLoggingService;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Logs internal API calls whose input failed validation. The site's own pages send
 * valid input, so these are mostly hand-made requests. Controllers answer them as a
 * 200 with `status: "failure to validate inputs"` or as a 422.
 */
class LogInvalidApiInput
{
    // Failure bodies are small; anything bigger is a real answer and isn't decoded
    private const MAX_BODY_BYTES = 20000;

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if ($response instanceof JsonResponse && $this->isInvalidInput($response)) {
            SuspiciousActivityLoggingService::log($request, SuspiciousActivityLoggingService::INVALID_INPUT);
        }

        return $response;
    }

    private function isInvalidInput(JsonResponse $response): bool
    {
        if ($response->getStatusCode() === 422) {
            return true;
        }

        $content = (string) $response->getContent();

        return $response->getStatusCode() === 200
            && strlen($content) < self::MAX_BODY_BYTES
            && str_contains($content, '"failure to validate inputs"');
    }
}
