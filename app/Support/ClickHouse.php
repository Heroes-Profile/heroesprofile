<?php

namespace App\Support;

use ClickHouseDB\Client;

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
            self::$client->setTimeout(60);
        }

        return self::$client;
    }
}
