<?php

namespace Database\Seeders;

use App\Support\AnalyticalDb;
use App\Support\AnalyticalDbSchema;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * hp.games on the analyticaldb, built from the sample games the Replay, Player, Scores, Talents, ReplayBans and
 * ReplayDraftOrder seeders load. Same rules as production (games_rows.sql on the database VM): every game with player
 * rows, MySQL's NULLs kept; is_complete = 10 players, 5 a side, a scores and a talents row each; has_scores and
 * has_talents per player; bans and draft rows in order with their team and player_slot; banned-account games kept with
 * has_banned = 1; tiers from league_breakdowns once a player has 50 games of the type (10 for hero and role), Storm
 * League also counting HL or TL; the December 2026 games have production's own. Run after those seeders; creates the table if it's missing.
 */
class AnalyticalDbGamesSeeder extends Seeder
{
    private const CHUNK = 500;

    private ?array $exportedTiers = null;

    private const ROLES = ['Support', 'Melee Assassin', 'Tank', 'Bruiser', 'Healer', 'Ranged Assassin'];

    private const SCORES = [
        'level', 'kills', 'assists', 'takedowns', 'deaths', 'highest_kill_streak', 'hero_damage', 'siege_damage',
        'structure_damage', 'minion_damage', 'creep_damage', 'summon_damage', 'time_cc_enemy_heroes', 'healing',
        'self_healing', 'damage_taken', 'experience_contribution', 'town_kills', 'time_spent_dead', 'merc_camp_captures',
        'watch_tower_captures', 'meta_experience', 'protection_allies', 'silencing_enemies', 'rooting_enemies',
        'stunning_enemies', 'clutch_heals', 'escapes', 'vengeance', 'outnumbered_deaths', 'teamfight_escapes',
        'teamfight_healing', 'teamfight_damage_taken', 'teamfight_hero_damage', 'multikill', 'physical_damage',
        'spell_damage', 'regen_globes', 'first_to_ten', 'time_on_fire',
    ];

    private const TALENTS = ['level_one', 'level_four', 'level_seven', 'level_ten', 'level_thirteen', 'level_sixteen', 'level_twenty'];

    public function run(): void
    {
        if (! AnalyticalDb::isLocal()) {
            throw new \RuntimeException('AnalyticalDbGamesSeeder empties hp.games, so it only runs against a local ClickHouse.');
        }

        $client = AnalyticalDb::client();
        $client->setTimeout(300);
        $client->write(AnalyticalDbSchema::GAMES);
        $client->write('TRUNCATE TABLE hp.games');

        [$roles, $versions, $seasons, $duplicates, $banned, $tiers] = $this->lookups();

        $written = 0;
        DB::table('replay')->orderBy('replayID')->select('replayID')->chunk(self::CHUNK, function ($chunk) use (&$written, $client, $roles, $versions, $seasons, $duplicates, $banned, $tiers) {
            $written += $this->write($client, $this->rows($chunk->pluck('replayID')->all(), $roles, $versions, $seasons, $duplicates, $banned, $tiers));
        });

        $this->command?->info("hp.games: {$written} rows");
    }

    /** Adds these replays from MySQL to hp.games, for tests that seed their own games. Returns the rows written. */
    public function insertGames(array $ids): int
    {
        [$roles, $versions, $seasons, $duplicates, $banned, $tiers] = $this->lookups();

        return $this->write(AnalyticalDb::client(), $this->rows($ids, $roles, $versions, $seasons, $duplicates, $banned, $tiers));
    }

    private function lookups(): array
    {
        $roles = DB::table('heroes')->pluck('new_role', 'id');

        return [
            $roles,
            DB::table('season_game_versions')->get(['id', 'game_version', 'season'])->keyBy('game_version'),
            DB::table('season_dates')->get(['id', 'start_date', 'end_date']),
            DB::table('replay_duplicates')->pluck('replayID')->flip(),
            DB::table('banned_accounts')->whereNotNull('blizz_id')->whereNotNull('region')
                ->get(['blizz_id', 'region'])->map(fn ($b) => $b->blizz_id.'|'.$b->region)->flip(),
            $this->tiers($roles, $this->thresholds()),
        ];
    }

    private function write($client, Collection $rows): int
    {
        $lines = $rows->map(fn ($row) => json_encode($row))->implode("\n");
        if ($lines === '') {
            return 0;
        }
        $client->write("INSERT INTO hp.games FORMAT JSONEachRow\n".$lines);

        return substr_count($lines, "\n") + 1;
    }

    /** replayID => the ten players' tiers, for the games that came with production's */
    private function exportedTiers(): array
    {
        return $this->exportedTiers ??= require __DIR__.'/data/league_tiers_december_2026.php';
    }

    /** The rows of these replays that make a full game */
    private function rows(array $ids, Collection $roles, Collection $versions, Collection $seasons, Collection $duplicates, Collection $banned, array $tiers): Collection
    {
        $replays = DB::table('replay')->whereIn('replayID', $ids)->get()->keyBy('replayID');
        $players = DB::table('player')->whereIn('replayID', $ids)->get()->groupBy('replayID');
        $scores = DB::table('scores')->whereIn('replayID', $ids)->get()->keyBy(fn ($s) => $s->replayID.'|'.$s->battletag);
        $talents = DB::table('talents')->whereIn('replayID', $ids)->get()->keyBy(fn ($t) => $t->replayID.'|'.$t->battletag);
        $bans = DB::table('replay_bans')->whereIn('replayID', $ids)->get()->groupBy('replayID');
        $drafts = DB::table('replay_draft_order')->whereIn('replayID', $ids)->get()->groupBy('replayID');

        $rows = collect();
        foreach ($players as $replayID => $gamePlayers) {
            $replay = $replays[$replayID] ?? null;
            if (! $replay) {
                continue;
            }
            $full = $gamePlayers->filter(fn ($p) => isset($scores[$replayID.'|'.$p->battletag], $talents[$replayID.'|'.$p->battletag]))->count();
            $isComplete = $gamePlayers->count() === 10 && $gamePlayers->where('team', 0)->count() === 5 && $full === 10 ? 1 : 0;

            $version = $versions[$replay->game_version] ?? null;
            $gameDate = (string) $replay->game_date;
            $dateSeason = $seasons->first(fn ($s) => $gameDate >= (string) $s->start_date && $gameDate < (string) $s->end_date);
            $hasBanned = $gamePlayers->contains(fn ($p) => isset($banned[$p->blizz_id.'|'.$replay->region])) ? 1 : 0;

            $gameBans = ($bans[$replayID] ?? collect())->sortBy('ban_id')
                ->map(fn ($b) => ['team' => (int) $b->team, 'hero' => (int) $b->hero])->values()->all();
            $draft = $this->draft($drafts[$replayID] ?? collect());
            $firstPickTeam = null;
            if ($draft) {
                $firstHero = collect($draft)->first(fn ($d) => $d['type'] != 0)['hero'] ?? 0;
                $firstPickTeam = (int) ($gamePlayers->first(fn ($p) => (int) $p->hero === $firstHero)->team ?? 0);
            }

            $heroCounts = $gamePlayers->countBy(fn ($p) => (int) $p->hero);
            // MySQL insert order of the game's players
            $order = $gamePlayers->sortBy('player_table_id')->pluck('player_table_id')->flip();
            foreach ($gamePlayers as $p) {
                $s = $scores[$replayID.'|'.$p->battletag] ?? null;
                $t = $talents[$replayID.'|'.$p->battletag] ?? null;
                $own = $gamePlayers->where('team', $p->team);
                $enemy = $gamePlayers->where('team', '!=', $p->team);
                $mates = $own->where('blizz_id', '!=', $p->blizz_id);
                $heroLevel = min((int) $p->hero_level, 255);
                $exported = $this->exportedTiers()[$replayID] ?? null;
                $tier = $exported ? array_map('intval', str_split(explode(' ', $exported)[$order[$p->player_table_id]])) : ($tiers[$replayID.'|'.$p->battletag] ?? [0, 0, 0]);

                $row = [
                    'replay_id' => (int) $replayID,
                    'game_date' => $gameDate,
                    'date_added' => (string) $replay->date_added,
                    'game_type' => (int) $replay->game_type,
                    'game_map' => (int) $replay->game_map,
                    'game_version_id' => (int) ($version->id ?? 0),
                    'season' => max((int) ($version->season ?? 0), (int) ($dateSeason->id ?? 0)),
                    'region' => (int) $replay->region,
                    'game_length' => (int) $replay->game_length,
                    'mmr_status' => $replay->mmr_ran === null ? null : (int) $replay->mmr_ran,
                    'is_duplicate' => isset($duplicates[$replayID]) ? 1 : 0,
                    'has_banned' => $hasBanned,
                    'is_complete' => $isComplete,
                    'player_match_quality' => $replay->player_match_quality,
                    'hero_match_quality' => $replay->hero_match_quality,
                    'role_match_quality' => $replay->role_match_quality,
                    'map_match_quality' => $replay->map_match_quality ?? null,
                    'bans' => $gameBans,
                    'draft_order' => $draft,
                    'first_pick_team' => $firstPickTeam,
                    'blizz_id' => (int) $p->blizz_id,
                    'battletag' => (int) $p->battletag,
                    'hero' => (int) $p->hero,
                    'role' => (string) ($roles[$p->hero] ?? ''),
                    'hero_level' => $heroLevel,
                    'hero_level_bucket' => $heroLevel < 5 ? 1 : ($heroLevel < 10 ? 5 : ($heroLevel < 15 ? 10 : ($heroLevel < 20 ? 15
                        : ([0 => 20, 1 => 25, 2 => 40, 3 => 60, 4 => 80, 5 => 100][(int) $p->mastery_taunt] ?? 0)))),
                    'mastery_taunt' => $p->mastery_taunt === null ? null : (int) $p->mastery_taunt,
                    'team' => (int) $p->team,
                    'player_order' => (int) $order[$p->player_table_id],
                    'winner' => (int) $p->winner,
                    'party' => $p->party === null ? null : (int) $p->party,
                    'stack_size' => $p->stack_size === null ? null : (int) $p->stack_size,
                    'team_stack_value' => $this->stackValue($own),
                    'enemy_stack_value' => $this->stackValue($enemy),
                    'mirror' => $heroCounts[(int) $p->hero] > 1 ? 1 : 0,
                    'league_tier' => $tier[0],
                    'hero_league_tier' => $tier[1],
                    'role_league_tier' => $tier[2],
                    'map_league_tier' => $tier[3] ?? 0,
                    'allies' => $mates->pluck('hero')->map(fn ($h) => (int) $h)->values()->all(),
                    'ally_roles' => $mates->map(fn ($m) => (string) ($roles[$m->hero] ?? ''))->values()->all(),
                    'enemies' => $enemy->pluck('hero')->map(fn ($h) => (int) $h)->values()->all(),
                    'mmr_date_parsed' => $p->mmr_date_parsed === null ? null : (string) $p->mmr_date_parsed,
                    'match_award' => $s?->match_award === null ? null : (string) $s->match_award,
                ];
                foreach (['player', 'hero', 'role', 'map'] as $kind) {
                    foreach (['conservative_rating', 'mean', 'standard_deviation', 'change'] as $field) {
                        $row["{$kind}_{$field}"] = $p->{"{$kind}_{$field}"} ?? null;
                    }
                }
                $row['has_talents'] = $t ? 1 : 0;
                foreach (self::TALENTS as $level) {
                    $row[$level] = $t?->{$level} === null ? null : (int) $t->{$level};
                }
                // Scores are never negative; max() only guards the unsigned columns
                $row['has_scores'] = $s ? 1 : 0;
                foreach (self::SCORES as $score) {
                    $row[$score] = $s?->{$score} === null ? null : max((int) $s->{$score}, 0);
                }
                $rows->push($row);
            }
        }

        return $rows;
    }

    /** Every draft row in pick order: (pick_number, type, player_slot, hero) */
    private function draft(Collection $picks): array
    {
        return $picks->sortBy([['pick_number', 'asc'], ['replay_draft_order_id', 'asc']])->map(fn ($d) => [
            'pick_number' => (int) $d->pick_number,
            'type' => (int) $d->type,
            'player_slot' => $d->player_slot === null ? null : (int) $d->player_slot,
            'hero' => (int) $d->hero,
        ])->values()->all();
    }

    /** Counts of 5-, 4-, 3- and 2-stacks and solo players, the calculator's 5-digit key (a NULL stack counts as solo) */
    private function stackValue(Collection $team): string
    {
        $stacks = $team->map(fn ($p) => $p->stack_size === null ? 1 : (int) $p->stack_size);

        return implode('', [$stacks->filter(fn ($v) => $v === 5)->count(), $stacks->filter(fn ($v) => $v === 4)->count(),
            $stacks->filter(fn ($v) => $v === 3)->count(), $stacks->filter(fn ($v) => $v === 2)->count(), $stacks->filter(fn ($v) => $v <= 1)->count()]);
    }

    /** league_breakdowns as (game_type|code) => [[min_mmr, tier], ...] */
    private function thresholds(): array
    {
        $thresholds = [];
        foreach (DB::table('league_breakdowns')->get(['game_type', 'type_role_hero', 'league_tier', 'min_mmr']) as $b) {
            $thresholds[$b->game_type.'|'.$b->type_role_hero][] = [(float) ($b->min_mmr ?? 0), (int) $b->league_tier];
        }

        return $thresholds;
    }

    /**
     * replayID|battletag => [player, hero, role] tiers for rated games: the game's own rating against the thresholds,
     * once the player has 50 games of that type (10 for hero and role) up to this one, in game order
     */
    private function tiers(Collection $roles, array $thresholds): array
    {
        $rows = DB::table('player')->join('replay', 'replay.replayID', '=', 'player.replayID')
            ->where('replay.mmr_ran', 1)->whereBetween('replay.game_type', [0, 6])
            ->orderBy('replay.game_date')->orderBy('replay.replayID')
            ->get(['player.replayID', 'player.battletag', 'player.blizz_id', 'player.hero', 'replay.region', 'replay.game_type',
                'player.player_conservative_rating', 'player.hero_conservative_rating', 'player.role_conservative_rating']);

        // Storm League's seed: all of a player's HL or TL games, whichever is more, per player, hero and role
        $ranked = [];
        foreach ($rows as $r) {
            if (in_array((int) $r->game_type, [3, 4], true)) {
                foreach (['p' => '', 'h' => $r->hero, 'r' => $roles[$r->hero] ?? ''] as $kind => $key) {
                    $ranked["{$kind}|{$r->blizz_id}|{$r->region}|{$key}"][$r->game_type] = ($ranked["{$kind}|{$r->blizz_id}|{$r->region}|{$key}"][$r->game_type] ?? 0) + 1;
                }
            }
        }

        $counts = [];
        $tiers = [];
        foreach ($rows as $r) {
            $role = $roles[$r->hero] ?? '';
            $roleIndex = array_search($role, self::ROLES, true);
            $result = [];
            foreach ([
                ['p', '', 50, 10000, $r->player_conservative_rating],
                ['h', $r->hero, 10, (int) $r->hero, $r->hero_conservative_rating],
                ['r', $role, 10, $roleIndex === false ? 0 : 100000 + $roleIndex, $r->role_conservative_rating],
            ] as [$kind, $key, $minimum, $code, $rating]) {
                $countKey = "{$kind}|{$r->blizz_id}|{$r->region}|{$r->game_type}|{$key}";
                $counts[$countKey] = ($counts[$countKey] ?? 0) + 1;
                $games = $counts[$countKey] + ((int) $r->game_type === 5 ? max($ranked["{$kind}|{$r->blizz_id}|{$r->region}|{$key}"] ?? [0]) : 0);

                $tier = 0;
                if ($games >= $minimum && $rating !== null) {
                    foreach ($thresholds[$r->game_type.'|'.$code] ?? [] as [$minMmr, $level]) {
                        if ($minMmr <= 1800 + 40 * $rating && $level > $tier) {
                            $tier = $level;
                        }
                    }
                }
                $result[] = $tier;
            }
            $tiers[$r->replayID.'|'.$r->battletag] = $result;
        }

        return $tiers;
    }
}
