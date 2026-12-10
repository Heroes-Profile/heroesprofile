<?php

namespace App\Support;

use ClickHouseDB\Client;
use Illuminate\Support\Collection;
use Illuminate\Support\Fluent;

class ClickHouse
{
    private static ?Client $client = null;

    public static function client(): Client
    {
        if (self::$client === null) {
            $config = config('database.connections.clickhouse');

            self::$client = new Client([
                'host' => $config['host'],
                'port' => $config['port'],
                'username' => $config['username'],
                'password' => $config['password'],
            ]);
            self::$client->database($config['database']);
            self::$client->setConnectTimeOut(5);
            // sent as max_execution_time; the site user's profile refuses anything over 30 s
            self::$client->setTimeout(30);
        }

        return self::$client;
    }

    // test site: pages read hp.games instead of MySQL and skip the caches and global queue
    public static function pagesEnabled(): bool
    {
        return (bool) config('database.connections.clickhouse.pages');
    }

    /**
     * Rows as Fluent, so code written for Eloquent rows reads them with ->col and ['col'] alike.
     *
     * @return Collection<int, Fluent>
     */
    public static function rows(string $sql): Collection
    {
        return collect(self::client()->select($sql)->rows())->map(fn ($row) => new Fluent($row));
    }

    /** A SQL list of integers, from an id or array of ids. */
    public static function ints(mixed $values): string
    {
        return implode(', ', array_map('intval', (array) $values));
    }
}
