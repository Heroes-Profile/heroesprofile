<?php

namespace App\Support;

use ClickHouseDB\Client;
use Illuminate\Support\Collection;
use Illuminate\Support\Fluent;

/**
 * analyticaldb: the game-data database (ClickHouse on the database VM), table hp.games.
 */
class AnalyticalDb
{
    /** @var array<string, Client> */
    private static array $clients = [];

    /** $connection: analyticaldb (the site, read-only) or analyticaldb_monitor (the admin dashboard) */
    public static function client(string $connection = 'analyticaldb'): Client
    {
        if (! isset(self::$clients[$connection])) {
            $config = config('database.connections.'.$connection);

            $client = new Client([
                'host' => $config['host'],
                'port' => $config['port'],
                'username' => $config['username'],
                'password' => $config['password'],
            ]);
            $client->database($config['database']);
            $client->setConnectTimeOut(5);
            // sent as max_execution_time; the site user's profile refuses anything over 30 s
            $client->setTimeout(30);

            self::$clients[$connection] = $client;
        }

        return self::$clients[$connection];
    }

    /** Pages marked ANALYTICALDB_PAGE read analyticaldb, with no cache or queue (ANALYTICALDB_PAGES, per environment). */
    public static function pagesEnabled(): bool
    {
        return (bool) config('database.connections.analyticaldb.pages');
    }

    /** What the global debug box shows as the data source. */
    public static function sourceLabel(): string
    {
        $config = config('database.connections.analyticaldb');

        return 'analyticaldb '.$config['username'].'@'.$config['host'].'/'.$config['database'];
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
