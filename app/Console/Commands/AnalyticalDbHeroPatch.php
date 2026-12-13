<?php

namespace App\Console\Commands;

use App\Support\AnalyticalDb;
use App\Support\AnalyticalDbSchema;
use Illuminate\Console\Command;

class AnalyticalDbHeroPatch extends Command
{
    protected $signature = 'analyticaldb:hero-patch
        {--up-to= : Only games up to this replay_id (the views count the newer ones)}
        {--print : Print the SQL instead of running it, for clickhouse-client on the database VM}';

    protected $description = 'Fill the Hero Overview tables from hp.games (emptied first), local and testing only unless --print';

    public function handle(): int
    {
        $upTo = $this->option('up-to') !== null ? (int) $this->option('up-to') : null;
        $truncate = array_map(fn ($table) => "TRUNCATE TABLE hp.$table", array_keys(AnalyticalDbSchema::heroPatch()));
        $statements = [...$truncate, ...AnalyticalDbSchema::heroPatchBackfill($upTo)];

        if ($this->option('print')) {
            foreach ($statements as $statement) {
                $this->line(preg_replace('/\s+/', ' ', $statement).';');
            }

            return self::SUCCESS;
        }

        if (! app()->environment(['local', 'testing']) || ! AnalyticalDb::isLocal()) {
            $this->error('This empties the Hero Overview tables, so it only runs in local and testing, against a local ClickHouse. Use --print for the VM.');

            return self::FAILURE;
        }

        foreach ($statements as $statement) {
            AnalyticalDb::client()->write($statement);
        }
        $this->info('Hero Overview tables filled from hp.games');

        return self::SUCCESS;
    }
}
