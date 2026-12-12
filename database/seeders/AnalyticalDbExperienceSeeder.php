<?php

namespace Database\Seeders;

use App\Support\AnalyticalDb;
use App\Support\AnalyticalDbSchema;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * hp.experience from the seeded MySQL replay_experience_breakdown_blob, converted the way the production copy
 * (copy_experience.sh) does it.
 */
class AnalyticalDbExperienceSeeder extends Seeder
{
    public function run(): void
    {
        if (! AnalyticalDb::isLocal()) {
            throw new \RuntimeException('AnalyticalDbExperienceSeeder empties hp.experience, so it only runs against a local ClickHouse.');
        }

        $client = AnalyticalDb::client();
        $client->write(AnalyticalDbSchema::EXPERIENCE);
        $client->write('TRUNCATE TABLE hp.experience');

        $lines = DB::table('replay_experience_breakdown_blob')->whereNotNull('data')->orderBy('replayID')->orderBy('team')->get()
            ->map(fn ($row) => json_encode(self::row((int) $row->replayID, (int) $row->team, $row->data)))
            ->implode("\n");

        if ($lines !== '') {
            $client->write("INSERT INTO hp.experience FORMAT JSONEachRow\n".$lines);
        }

        $this->command?->info('hp.experience: '.($lines === '' ? 0 : substr_count($lines, "\n") + 1).' rows');
    }

    public static function row(int $replayId, int $team, string $data): array
    {
        $row = ['replay_id' => $replayId, 'team' => $team, 't' => [], 'team_level' => [], 'minion_xp' => [], 'creep_xp' => [],
            'structure_xp' => [], 'hero_xp' => [], 'trickle_xp' => []];

        foreach (json_decode($data, true) ?? [] as $point) {
            preg_match('/(\d{2}):(\d{2}):(\d{2})/', (string) ($point['TimeSpan'] ?? ''), $time);
            $row['t'][] = $time ? $time[1] * 3600 + $time[2] * 60 + (int) $time[3] : 0;
            $row['team_level'][] = (int) ($point['TeamLevel'] ?? 0);
            $row['minion_xp'][] = (int) ($point['MinionXP'] ?? 0);
            $row['creep_xp'][] = (int) ($point['CreepXP'] ?? 0);
            $row['structure_xp'][] = (int) ($point['StructureXP'] ?? 0);
            $row['hero_xp'][] = (int) ($point['HeroXP'] ?? 0);
            $row['trickle_xp'][] = (int) ($point['TrickleXP'] ?? 0);
        }

        return $row;
    }
}
