<?php

namespace App\Console\Commands;

use App\Support\AnalyticalDb;
use App\Support\AnalyticalDbCoachingSchema;
use App\Support\AnalyticalDbDeepSchema;
use App\Support\AnalyticalDbSchema;
use ClickHouseDB\Client;
use Illuminate\Console\Command;

class AnalyticalDbCreateSchema extends Command
{
    protected $signature = 'analyticaldb:schema
        {--fresh : Drop hp.games, hp.experience, the Hero Overview tables and hp_deep first (local and testing only)}';

    protected $description = 'Create the analyticaldb database and tables (hp.games) on the configured ClickHouse';

    public function handle(): int
    {
        if ($this->option('fresh') && (! app()->environment(['local', 'testing']) || ! AnalyticalDb::isLocal())) {
            $this->error('--fresh drops hp.games and hp.experience, so it only runs in local and testing, against a local ClickHouse.');

            return self::FAILURE;
        }

        $config = config('database.connections.analyticaldb');
        $client = new Client([
            'host' => $config['host'],
            'port' => $config['port'],
            'username' => $config['username'],
            'password' => $config['password'],
        ]);
        // The hp database may not exist yet
        $client->database('default');
        $client->setTimeout(300);

        $client->write('CREATE DATABASE IF NOT EXISTS '.AnalyticalDbSchema::DATABASE);
        if ($this->option('fresh')) {
            // The views first: they'd go on writing into their tables
            foreach (AnalyticalDbSchema::heroPatch() as $table => $parts) {
                foreach (array_keys($parts['views']) as $view) {
                    $client->write('DROP VIEW IF EXISTS '.AnalyticalDbSchema::DATABASE.'.'.$view);
                }
                $client->write('DROP TABLE IF EXISTS '.AnalyticalDbSchema::DATABASE.'.'.$table);
            }
            $client->write('DROP DATABASE IF EXISTS '.AnalyticalDbDeepSchema::DATABASE.' SYNC');
            $client->write('DROP TABLE IF EXISTS '.AnalyticalDbSchema::DATABASE.'.games');
            $client->write('DROP TABLE IF EXISTS '.AnalyticalDbSchema::DATABASE.'.experience');
            $client->write('DROP TABLE IF EXISTS '.AnalyticalDbSchema::DATABASE.'.real_ranks');
        }
        $client->write(AnalyticalDbSchema::GAMES);
        $client->write(AnalyticalDbSchema::EXPERIENCE);
        // Real ranks read the VM MySQL, which a local container doesn't have
        $client->write(AnalyticalDb::isLocal() ? AnalyticalDbSchema::REAL_RANKS_TABLE : AnalyticalDbSchema::REAL_RANKS_DICTIONARY);
        // Hero Overview's counts; on a hp.games that already has games they start empty (backfilled by hand)
        foreach (AnalyticalDbSchema::heroPatch() as $table => $parts) {
            $client->write($parts['table']);
            foreach ($parts['views'] as $view => $select) {
                $client->write(AnalyticalDbSchema::heroPatchView($view, $table, $select));
            }
        }

        // Deep analytics; ability_links and game_versions read the VM MySQL, which a local container doesn't have
        $client->write('CREATE DATABASE IF NOT EXISTS '.AnalyticalDbDeepSchema::DATABASE);
        foreach (AnalyticalDbDeepSchema::tables() as $statement) {
            $client->write($statement);
        }
        $client->write(AnalyticalDb::isLocal() ? AnalyticalDbDeepSchema::ABILITY_LINKS_TABLE : AnalyticalDbDeepSchema::ABILITY_LINKS_DICTIONARY);
        $client->write(AnalyticalDb::isLocal() ? AnalyticalDbDeepSchema::GAME_VERSIONS_TABLE : AnalyticalDbDeepSchema::GAME_VERSIONS_DICTIONARY);
        // Coaching: each table, then the view that keeps it up to date (performance_metrics' reads the others')
        foreach (AnalyticalDbCoachingSchema::tables() as $statement) {
            $client->write($statement);
        }
        foreach (AnalyticalDbCoachingSchema::views() as $statement) {
            $client->write($statement);
        }

        $this->info('analyticaldb schema ready on '.$config['host'].': '.AnalyticalDbSchema::DATABASE.'.games, '.AnalyticalDbSchema::DATABASE.'.experience, the Hero Overview tables, '.AnalyticalDbDeepSchema::DATABASE);

        return self::SUCCESS;
    }
}
