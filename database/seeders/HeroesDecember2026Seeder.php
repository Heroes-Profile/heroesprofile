<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/** Xal'atath, added since the other heroes were exported. */
class HeroesDecember2026Seeder extends Seeder
{
    public function run(): void
    {
        $columns = ['id', 'name', 'short_name', 'alt_name', 'role', 'new_role', 'type', 'release_date', 'rework_date', 'last_change_patch_version', 'attribute_id', 'build_copy_name', 'last_updated'];

        $data = [
            [92, 'Xal\'atath', 'xalatath', 'Xalatath', 'Assassin', 'Ranged Assassin', 'Ranged', '2026-09-28 00:00:00', null, null, 'HXAL', 'Xalatath', null],
        ];

        foreach (array_chunk($data, 500) as $chunk) {
            DB::connection('heroesprofile')->table('heroes')->insert(array_map(fn ($row) => array_combine($columns, $row), $chunk));
        }
    }
}
