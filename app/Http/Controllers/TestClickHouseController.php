<?php

namespace App\Http\Controllers;

use App\Support\ClickHouse;
use Throwable;

// test branch: confirms the site reaches the ClickHouse VM
class TestClickHouseController extends Controller
{
    public function show()
    {
        $lines = [];

        try {
            $client = ClickHouse::client();

            $lines[] = 'version: '.$client->select('SELECT version() AS v')->fetchOne('v');
            $lines[] = 'hp_stage.heroes: '.$client->select('SELECT count() AS c FROM hp_stage.heroes')->fetchOne('c').' (expected 91)';
            $lines[] = '';
            $lines[] = 'hp_stage tables:';

            $tables = $client->select("SELECT name, total_rows FROM system.tables WHERE database = 'hp_stage' ORDER BY name")->rows();
            foreach ($tables as $table) {
                $lines[] = str_pad($table['name'], 24).number_format((int) $table['total_rows']);
            }
        } catch (Throwable $e) {
            $lines[] = 'ClickHouse error: '.$e->getMessage();
        }

        return response(implode("\n", $lines)."\n", 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }
}
