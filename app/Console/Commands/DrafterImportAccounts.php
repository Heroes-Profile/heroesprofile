<?php

namespace App\Console\Commands;

use App\Models\DrafterAiAccount;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

class DrafterImportAccounts extends Command
{
    protected $signature = 'drafter:import-accounts {file : The published dump (.tsv or .tsv.gz)}';

    protected $description = 'Replace the Drafter\'s player skill estimates (drafter_ai_accounts) with a published dump';

    // region, blizz_id, name, discriminator, mmr (empty when unknown), last_played, games, recent_games,
    // top_heroes (hex), card (base64); tab-separated, one account per line, no header
    private const COLUMNS = 10;

    public function handle(): int
    {
        $file = $this->argument('file');
        $handle = @gzopen($file, 'rb');
        if (! $handle) {
            $this->error("Cannot read {$file}");

            return self::FAILURE;
        }

        // Rows are upserted, then accounts missing from the dump are removed, so lookups keep working throughout
        $connection = (new DrafterAiAccount)->getConnection();
        // 137,000 rows: nothing may keep a copy of each statement (query log, debug listeners)
        $connection->disableQueryLog();
        $connection->unsetEventDispatcher();
        $rows = [];
        $count = 0;
        $kept = [];
        $flush = function () use (&$rows, $connection) {
            if ($rows) {
                $connection->table('drafter_ai_accounts')->upsert($rows, ['region', 'blizz_id']);
                $rows = [];
            }
        };

        while (($line = gzgets($handle)) !== false) {
            $fields = explode("\t", rtrim($line, "\r\n"));
            if (count($fields) !== self::COLUMNS) {
                $this->error('Line '.($count + 1).' has '.count($fields).' fields, expected '.self::COLUMNS);
                gzclose($handle);

                return self::FAILURE;
            }
            [$region, $blizzId, $name, $discriminator, $mmr, $lastPlayed, $games, $recentGames, $topHeroes, $card] = $fields;
            $rows[] = [
                'region' => (int) $region,
                'blizz_id' => (int) $blizzId,
                'name' => $name,
                'discriminator' => (int) $discriminator,
                'mmr' => $mmr === '' ? null : (int) $mmr,
                'last_played' => $lastPlayed,
                'games' => (int) $games,
                'recent_games' => (int) $recentGames,
                'top_heroes' => hex2bin($topHeroes),
                'card' => base64_decode($card, true),
            ];
            $kept[(int) $region][(int) $blizzId] = true;
            $count++;
            if (count($rows) >= 200) {
                $flush();
            }
        }
        gzclose($handle);
        $flush();

        if ($count === 0) {
            $this->error('The dump is empty; nothing changed.');

            return self::FAILURE;
        }

        $removed = 0;
        $stale = [];
        foreach ($connection->table('drafter_ai_accounts')->select('region', 'blizz_id')->cursor() as $account) {
            if (! isset($kept[$account->region][$account->blizz_id])) {
                $stale[] = [$account->region, $account->blizz_id];
            }
        }
        foreach ($stale as [$region, $blizzId]) {
            $removed += $connection->table('drafter_ai_accounts')->where('region', $region)->where('blizz_id', $blizzId)->delete();
        }
        Cache::forget('drafter_ai_accounts_through');

        $this->info("{$count} accounts imported, {$removed} removed.");

        return self::SUCCESS;
    }
}
