<?php

namespace App\Support;

/**
 * old.* hosts serve the classic design from resources/old, on API v1 and the V1 controllers. Every other host is the
 * redesign, on v2 where a V2 controller exists.
 */
class ClassicDesign
{
    public static function active(): bool
    {
        return str_starts_with(request()->getHost(), 'old.') && is_dir(resource_path('old/views'));
    }
}
