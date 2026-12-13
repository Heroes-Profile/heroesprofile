<?php

namespace Tests\Support;

use App\Support\AnalyticalDb;
use Database\Seeders\AnalyticalDbGamesSeeder;
use Illuminate\Support\Facades\Artisan;

/**
 * For tests that insert their own games into MySQL: copies them into hp.games, which ClickHouse can't roll back with
 * the test's transaction, so they are deleted again when the test ends.
 */
trait CopiesGamesToAnalyticalDb
{
    protected function copyGamesToAnalyticalDb(array $replayIds): void
    {
        $ids = AnalyticalDb::ints($replayIds);
        // The Hero Overview views counted the games on insert and a delete doesn't reach them: refilled from what's left
        $delete = function () use ($ids) {
            AnalyticalDb::client()->write("ALTER TABLE hp.games DELETE WHERE replay_id IN ($ids) SETTINGS mutations_sync = 1");
            Artisan::call('analyticaldb:hero-patch');
        };

        $delete();
        (new AnalyticalDbGamesSeeder)->insertGames($replayIds);
        $this->beforeApplicationDestroyed($delete);
    }
}
