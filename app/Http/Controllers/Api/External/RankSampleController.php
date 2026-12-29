<?php

namespace App\Http\Controllers\Api\External;

use App\Http\Controllers\Api\External\Concerns\ReceivesUploaderSamples;
use App\Http\Controllers\Controller;
use App\Services\Api\RankSampleService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Loading-screen samples from the uploader's opt-in rank reader, while it's being built - see
 * RankSampleService.
 *
 * Anonymous like the other uploader routes (a key bundled in a public repository would be no secret), so
 * the limits are the protection: a strict per-IP throttle on the route, and the sample limits
 * (ReceivesUploaderSamples).
 */
class RankSampleController extends Controller
{
    use ReceivesUploaderSamples;

    public function store(Request $request, RankSampleService $samples): JsonResponse
    {
        return $this->receive($request, $samples);
    }
}
