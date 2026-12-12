<?php

namespace App\Support;

use ClickHouseDB\Client;
use ClickHouseDB\Exception\DatabaseException;
use ClickHouseDB\Exception\QueryException;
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
            // WHERE / GROUP BY / ORDER BY read the column even when the SELECT reuses its name for an alias
            // (toString(game_date) AS game_date would otherwise turn date filters into string comparisons)
            $client->settings()->set('prefer_column_name_to_alias', 1);

            self::$clients[$connection] = $client;
        }

        return self::$clients[$connection];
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
        DataSourceDebug::analyticalDbQueried();

        return collect(self::client()->select($sql)->rows())->map(fn ($row) => new Fluent($row));
    }

    /** One value of a game from hp.games (any of its rows), null when the game isn't there */
    public static function gameValue(int $replayId, string $expression): mixed
    {
        return self::rows("SELECT $expression AS value FROM hp.games WHERE replay_id = $replayId LIMIT 1")->first()?->value;
    }

    /** Runs $query under a shorter time limit than the client's 30 s, then puts 30 s back */
    public static function withTimeLimit(int $seconds, callable $query): mixed
    {
        $client = self::client();
        $client->setTimeout($seconds);
        try {
            return $query();
        } finally {
            $client->setTimeout(30);
        }
    }

    /** Stopped by its time limit: by ClickHouse (TIMEOUT_EXCEEDED) or by the HTTP client hanging up at the same moment */
    public static function isTimeout(\Throwable $e): bool
    {
        return ($e instanceof DatabaseException && $e->getCode() === 159)
            || ($e instanceof QueryException && $e->getCode() === CURLE_OPERATION_TIMEDOUT);
    }

    /** A SQL list of integers, from an id or array of ids. */
    public static function ints(mixed $values): string
    {
        return implode(', ', array_map('intval', (array) $values));
    }
}
