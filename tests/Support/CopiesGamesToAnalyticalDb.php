<?php

namespace Tests\Support;

use App\Support\AnalyticalDb;
use App\Support\AnalyticalDbCoachingSchema;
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

    /**
     * Gives copied games their analytics: an hp_deep.games row at $extractV (the deep rows themselves stay empty). Deleted
     * again when the test ends, with any coaching rows the per-game views made from them.
     *
     * @param  array<int>  $replayIds
     */
    protected function giveGamesAnalytics(array $replayIds, int $extractV): void
    {
        $ids = AnalyticalDb::ints($replayIds);
        AnalyticalDb::client()->write("INSERT INTO hp_deep.games (replay_id, game_date, game_type, game_map, region, extract_v, parser_version)
            SELECT replay_id, any(game_date), any(game_type), any(game_map), any(region), $extractV, 'test' FROM hp.games WHERE replay_id IN ($ids) GROUP BY replay_id");

        $this->beforeApplicationDestroyed(function () use ($ids) {
            foreach (['games', ...array_keys(AnalyticalDbCoachingSchema::TABLES)] as $table) {
                AnalyticalDb::client()->write("ALTER TABLE hp_deep.$table DELETE WHERE replay_id IN ($ids) SETTINGS mutations_sync = 1");
            }
        });
    }
}
