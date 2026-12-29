<?php

namespace App\Http\Controllers\Api\External;

use App\Http\Controllers\Api\External\Concerns\ReceivesUploaderSamples;
use App\Http\Controllers\Controller;
use App\Services\Api\DraftSampleService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Draft-screen samples from the uploader's overlay, while its draft reader is being built - see DraftSampleService. */
class DraftSampleController extends Controller
{
    use ReceivesUploaderSamples;

    public function store(Request $request, DraftSampleService $samples): JsonResponse
    {
        return $this->receive($request, $samples);
    }
}
