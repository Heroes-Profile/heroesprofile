<?php

namespace App\Http\Middleware;

use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken as Middleware;

class VerifyCsrfToken extends Middleware
{
    /**
     * The URIs that should be excluded from CSRF verification.
     *
     * @var array<int, string>
     */
    protected $except = [
        // Mail clients' one-click unsubscribe posts without a token; the signed URL is the proof
        'Api/ChangeEmails/Unsubscribe/*',
    ];
}
