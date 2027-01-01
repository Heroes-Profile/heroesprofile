<?php

namespace Tests;

use App\Services\CloudTasksDispatcher;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;

abstract class TestCase extends BaseTestCase
{
    use CreatesApplication;

    /** Just after the seed data's newest game (2026-12-31), in season 34: the site's "current" season and patch are ones the seeders fill. */
    public const FROZEN_NOW = '2026-12-31 18:00:00';

    protected function setUp(): void
    {
        // The lookups store is a file cache shared with the local site, whose real data would leak into the tests
        $this->afterApplicationCreated(fn () => config(['cache.stores.lookups' => ['driver' => 'array']]));

        parent::setUp();

        Carbon::setTestNow(Carbon::parse(self::FROZEN_NOW, 'UTC'));
        Http::preventStrayRequests();
        $this->withoutVite();
        $this->spy(CloudTasksDispatcher::class);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }
}
