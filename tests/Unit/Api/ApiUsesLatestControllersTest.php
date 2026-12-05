<?php

namespace Tests\Unit\Api;

use PHPUnit\Framework\TestCase;

/**
 * The public API answers from the same code as the site's pages, so it calls the newest copy of each
 * internal controller. A V1 controller with a V2 copy (or V2 with a V3) means the API has fallen behind.
 */
class ApiUsesLatestControllersTest extends TestCase
{
    public function test_external_api_calls_the_newest_controller_versions(): void
    {
        $root = dirname(__DIR__, 3);
        $behind = [];

        foreach (glob($root.'/app/Http/Controllers/Api/External/*.php') as $file) {
            preg_match_all('/^use App\\\\Http\\\\Controllers\\\\V(\d+)\\\\([\w\\\\]+)/m', file_get_contents($file), $imports, PREG_SET_ORDER);

            foreach ($imports as [, $version, $class]) {
                $path = str_replace('\\', '/', $class).'.php';

                for ($newer = (int) $version + 1; is_dir($root.'/app/Http/Controllers/V'.$newer); $newer++) {
                    if (is_file($root.'/app/Http/Controllers/V'.$newer.'/'.$path)) {
                        $behind[] = basename($file).': V'.$version.'\\'.$class.' has a V'.$newer.' copy';
                    }
                }
            }
        }

        $this->assertSame([], $behind, 'The public API should call the newest internal controllers');
    }
}
