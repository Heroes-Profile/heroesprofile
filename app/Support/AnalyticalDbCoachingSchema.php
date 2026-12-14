<?php

namespace App\Support;

/**
 * Coaching in analyticaldb: the per-game tables BigQuery's nightly coaching job wrote (HeroesProfileDeepAnalytics
 * bigquery/functions.sql and coaching.sql), each kept up to date by a view that refreshes every minute and appends the
 * rows of games new since its last run. Column names follow BigQuery's, so the site's queries carry over.
 *
 * New games: hp_deep.games rows with added_at past the newest source_added_at in the table, at least a minute old
 * (BATCH games at a time, whole seconds). A game that gives a table no rows is looked at again until a later game
 * moves the mark past it. Emptying a table (TRUNCATE) makes its view work through every game again.
 *
 * Players and scores come from hp.games; strong camp heroes are joined when read (coaching_hero_camps), not stored.
 */
class AnalyticalDbCoachingSchema
{
    public const RULES_V = 1;

    // Games per refresh: one run's materialized positions stay small and well under its minute
    public const BATCH = 500;

    // In run order: performance_metrics reads the others' rows
    public const TABLES = [
        'coaching_player_game' => 'blizz_id, replay_id',
        'coaching_events' => 'blizz_id, replay_id',
        'positioning_laning' => 'blizz_id, replay_id',
        'positioning_fights' => 'blizz_id, replay_id',
        'positioning_objectives' => 'blizz_id, replay_id',
        'boss_takes' => 'blizz_id, replay_id',
        'objective_presence' => 'blizz_id, replay_id',
        'performance_metrics' => 'hero_id, metric, replay_id',
    ];

    // Rebuilt from the current season's games every day at 06:00 UTC, in order: signal stats read hero camps
    public const GLOBAL_TABLES = [
        'coaching_hero_camps' => 'hero_id',
        'coaching_signal_stats' => 'signal',
        'performance_baseline' => 'hero_id, metric',
        'performance_weights' => 'hero_id, metric',
        'win_model_features' => 'replay_id, t',
    ];

    // The replay viewer's win model: fitted nightly by the backend (WinModel) on win_model_features; the site reads the newest row
    public const WIN_MODEL_INFO = 'CREATE TABLE IF NOT EXISTS hp_deep.win_model_info (trained_at DateTime, games UInt32, accuracy Float64,
        weights Array(Tuple(feature String, weight Float64))) ENGINE = MergeTree ORDER BY trained_at';

    private const SETTINGS = ' SETTINGS join_use_nulls = 1, enable_materialized_cte = 1';

    // The current season: from the first game of hp.games' newest season
    private const SEASON = 'game_date >= (SELECT min(game_date) FROM hp.games WHERE season = (SELECT max(season) FROM hp.games))';

    /** @return array<string, string> table => CREATE TABLE (columns from its SELECT over no games) */
    public static function tables(): array
    {
        $tables = [];
        foreach (self::TABLES as $table => $order) {
            $tables[$table] = "CREATE TABLE IF NOT EXISTS hp_deep.$table ENGINE = MergeTree ORDER BY ($order) EMPTY AS ".self::select($table, false);
        }
        foreach (self::GLOBAL_TABLES as $table => $order) {
            $tables[$table] = "CREATE TABLE IF NOT EXISTS hp_deep.$table ENGINE = MergeTree ORDER BY ($order) EMPTY AS ".self::globalSelect($table);
        }
        $tables['win_model_info'] = self::WIN_MODEL_INFO;

        return $tables;
    }

    /** @return array<string, string> view => CREATE MATERIALIZED VIEW */
    public static function views(): array
    {
        $views = [];
        foreach (array_keys(self::TABLES) as $table) {
            $depends = $table === 'performance_metrics'
                ? ' DEPENDS ON hp_deep.positioning_laning_refresh, hp_deep.positioning_fights_refresh, hp_deep.positioning_objectives_refresh'
                : '';
            $views[$table.'_refresh'] = "CREATE MATERIALIZED VIEW IF NOT EXISTS hp_deep.{$table}_refresh REFRESH EVERY 1 MINUTE$depends APPEND TO hp_deep.$table AS ".self::select($table, true);
        }
        foreach (array_keys(self::GLOBAL_TABLES) as $table) {
            $depends = $table === 'coaching_signal_stats' ? ' DEPENDS ON hp_deep.coaching_hero_camps_refresh' : '';
            $views[$table.'_refresh'] = "CREATE MATERIALIZED VIEW IF NOT EXISTS hp_deep.{$table}_refresh REFRESH EVERY 1 DAY OFFSET 6 HOUR$depends TO hp_deep.$table AS ".self::globalSelect($table);
        }

        return $views;
    }

    /** A table's SELECT; $live false selects no games (for its CREATE TABLE) */
    public static function select(string $table, bool $live): string
    {
        $sql = match ($table) {
            'coaching_player_game' => self::playerGame(),
            'coaching_events' => self::events(),
            'positioning_laning' => self::laning(),
            'positioning_fights' => self::fightPositions(),
            'positioning_objectives' => self::objectiveArrival(),
            'boss_takes' => self::bossTakes(),
            'objective_presence' => self::objectivePresence(),
            'performance_metrics' => self::metrics(),
        };

        return strtr($sql, [
            '{batch}' => $table === 'performance_metrics' ? self::metricsBatch($live) : self::batch($table, $live),
            '{rules_v}' => (string) self::RULES_V,
        ]).self::SETTINGS;
    }

    // The games a run takes: past the table's mark, at least a minute old, whole seconds
    private static function batch(string $table, bool $live): string
    {
        $where = $live
            ? "added_at > (SELECT max(source_added_at) FROM hp_deep.$table) AND added_at <= now() - 60"
            : '0';

        return 'b AS (SELECT replay_id, added_at FROM hp_deep.games FINAL WHERE '.$where.' ORDER BY added_at LIMIT '.self::BATCH.' WITH TIES)';
    }

    // performance_metrics follows coaching_player_game's rows, so the tables it reads have the game
    private static function metricsBatch(bool $live): string
    {
        $where = $live
            ? 'source_added_at > (SELECT max(source_added_at) FROM hp_deep.performance_metrics)'
            : '0';

        return 'b AS (SELECT replay_id, max(source_added_at) AS added_at FROM hp_deep.coaching_player_game WHERE '.$where
            .' GROUP BY replay_id ORDER BY added_at LIMIT '.self::BATCH.' WITH TIES)';
    }

    // Players (coach_players): hp.games, with the game's build for ability_links
    private const PLAYERS = <<<'SQL'
        pm AS MATERIALIZED (
          SELECT g.replay_id AS replay_id, g.blizz_id AS blizz_id, toInt32(g.team) AS team, toInt32(g.hero) AS hero_id, g.winner = 1 AS winner,
            g.game_date AS game_date, g.game_type AS game_type, g.game_map AS game_map, g.region AS region, toInt32(g.game_length) AS length_s,
            toInt64(ifNull(gv.build, 0)) AS build,
            if(length(g.talent_times) > 0, g.talent_times, ifNull(tt.talent_times, [])) AS talent_times, b.added_at AS source_added_at
          FROM hp.games g JOIN b ON b.replay_id = g.replay_id
          LEFT JOIN hp_deep.game_versions gv ON gv.id = g.game_version_id
          -- Backfilled games' pick times wait in the staging table until the one hp.games update at the end
          LEFT JOIN (SELECT replay_id, blizz_id, talent_times FROM hp_deep.talent_times_backfill WHERE replay_id IN (SELECT replay_id FROM b)) tt
            ON tt.replay_id = g.replay_id AND tt.blizz_id = g.blizz_id
          WHERE g.replay_id IN (SELECT replay_id FROM b)
        )
        SQL;

    // Hero positions, one row per point: n counts from 1, est 0 = a real position
    private const POINTS = <<<'SQL'
        pts AS MATERIALIZED (
          SELECT replay_id, blizz_id, toInt32(team) AS team, game_map, n, toInt32(pt) AS t_s, toInt32(px) AS x, toInt32(py) AS y, pe AS est,
            intDiv(toInt32(pt), 10) AS bucket
          FROM hp_deep.hero_positions h ARRAY JOIN h.t AS pt, h.x AS px, h.y AS py, h.est AS pe, arrayEnumerate(h.t) AS n
          WHERE replay_id IN (SELECT replay_id FROM b) AND blizz_id != 0
        )
        SQL;

    private const OBJECTIVES = <<<'SQL'
        obs AS MATERIALIZED (
          SELECT replay_id, kind, type, CAST(team AS Nullable(Int32)) AS team, toInt32(t) AS t_s, player_blizz_id,
            CAST(x AS Nullable(Int32)) AS x, CAST(y AS Nullable(Int32)) AS y
          FROM hp_deep.objectives WHERE replay_id IN (SELECT replay_id FROM b)
        )
        SQL;

    // Hero deaths chained into fights (coach_deaths): a death more than 15 s after the previous one starts a new fight
    private const DEATHS = <<<'SQL'
        d1 AS (
          SELECT replay_id, toInt32(t) AS t_s, victim_blizz_id AS victim, toInt32(victim_team) AS victim_team, killer_blizz_ids AS killers,
            CAST(x AS Nullable(Int32)) AS x, CAST(y AS Nullable(Int32)) AS y,
            row_number() OVER (PARTITION BY replay_id ORDER BY t, victim_blizz_id) AS rn,
            lagInFrame(toInt32(t)) OVER (PARTITION BY replay_id ORDER BY t, victim_blizz_id ROWS BETWEEN 1 PRECEDING AND CURRENT ROW) AS prev_t
          FROM hp_deep.deaths WHERE replay_id IN (SELECT replay_id FROM b)
        ),
        d2 AS (
          SELECT *, sum(if(rn = 1 OR t_s - prev_t > 15, 1, 0)) OVER (PARTITION BY replay_id ORDER BY t_s, victim ROWS UNBOUNDED PRECEDING) AS fight
          FROM d1
        ),
        d3 AS MATERIALIZED (
          SELECT *,
            row_number() OVER (PARTITION BY replay_id, fight ORDER BY t_s, victim) AS death_order,
            count() OVER (PARTITION BY replay_id, fight) AS fight_deaths,
            sum(victim_team = 0) OVER (PARTITION BY replay_id, fight ORDER BY t_s, victim ROWS BETWEEN UNBOUNDED PRECEDING AND 1 PRECEDING) AS dead0_before,
            sum(victim_team = 1) OVER (PARTITION BY replay_id, fight ORDER BY t_s, victim ROWS BETWEEN UNBOUNDED PRECEDING AND 1 PRECEDING) AS dead1_before
          FROM d2
        )
        SQL;

    // Each death with the fight score (own deaths minus enemy deaths) before it (coach_death_moments)
    private const DEATH_MOMENTS = <<<'SQL'
        md AS (
          SELECT replay_id, victim AS blizz_id, t_s, x, y, fight_deaths, death_order,
            if(victim_team = 0, toInt64(dead0_before) - toInt64(dead1_before), toInt64(dead1_before) - toInt64(dead0_before)) AS behind_before
          FROM d3 WHERE victim != 0
        )
        SQL;

    // Fights of 2+ deaths, with each team's talent tier (0, 1 = level 10, 2 = level 20) when it started
    private const FIGHTS = <<<'SQL'
        reach AS (
          SELECT replay_id, toInt32(team) AS team, minIfOrNull(toInt32(t), level >= 10) AS l10, minIfOrNull(toInt32(t), level >= 20) AS l20
          FROM hp_deep.team_levels WHERE replay_id IN (SELECT replay_id FROM b) GROUP BY replay_id, team
        ),
        fights AS MATERIALIZED (
          SELECT f.replay_id AS replay_id, f.fight AS fight, f.first_s AS first_s, f.start_s AS start_s, f.end_s AS end_s, f.cx AS cx, f.cy AS cy,
            f.n AS n, f.dead0 AS dead0, f.dead1 AS dead1,
            if(r0.l20 <= f.first_s, 2, if(r0.l10 <= f.first_s, 1, 0)) AS tier0,
            if(r1.l20 <= f.first_s, 2, if(r1.l10 <= f.first_s, 1, 0)) AS tier1
          FROM (
            SELECT replay_id, fight, min(t_s) AS first_s, min(t_s) - 10 AS start_s, max(t_s) AS end_s, avg(x) AS cx, avg(y) AS cy, count() AS n,
              countIf(victim_team = 0) AS dead0, countIf(victim_team = 1) AS dead1
            FROM d3 GROUP BY replay_id, fight
          ) f
          LEFT JOIN reach r0 ON r0.replay_id = f.replay_id AND r0.team = 0
          LEFT JOIN reach r1 ON r1.replay_id = f.replay_id AND r1.team = 1
          WHERE f.n >= 2
        )
        SQL;

    // Every player x every fight in their game (coach_fight_players)
    private const FIGHT_PLAYERS = <<<'SQL'
        near AS (
          SELECT f.replay_id AS replay_id, f.fight AS fight, p.blizz_id AS blizz_id, max(p.est = 0) AS real_point
          FROM (SELECT *, arrayJoin(range(intDiv(start_s, 10), intDiv(end_s, 10) + 1)) AS bucket FROM fights) f
          JOIN pts p ON p.replay_id = f.replay_id AND p.bucket = f.bucket
          WHERE p.t_s BETWEEN f.start_s AND f.end_s AND sqrt(pow(p.x - f.cx, 2) + pow(p.y - f.cy, 2)) <= 25
          GROUP BY f.replay_id, f.fight, p.blizz_id
        ),
        involved AS (
          SELECT DISTINCT replay_id, fight, victim AS blizz_id FROM d3
          UNION DISTINCT
          SELECT DISTINCT replay_id, fight, arrayJoin(killers) AS blizz_id FROM d3
        ),
        -- What a team gave up in the 60 s after a fight: enemy map objective or camp, or its own structures
        cost AS (
          SELECT f.replay_id AS replay_id, f.fight AS fight,
            countIf((o.kind IN ('objective', 'camp') AND o.team = 1) OR (o.kind IN ('town', 'building') AND o.team = 0)) AS lost0,
            countIf((o.kind IN ('objective', 'camp') AND o.team = 0) OR (o.kind IN ('town', 'building') AND o.team = 1)) AS lost1
          FROM fights f JOIN obs o ON o.replay_id = f.replay_id
          WHERE o.t_s BETWEEN f.end_s AND f.end_s + 60
          GROUP BY f.replay_id, f.fight
        ),
        pf AS MATERIALIZED (
          SELECT pm.replay_id AS replay_id, pm.blizz_id AS blizz_id, f.fight AS fight, f.first_s AS first_s, f.n AS n,
            (i.blizz_id IS NOT NULL OR nr.blizz_id IS NOT NULL) AS present,
            (i.blizz_id IS NOT NULL OR ifNull(nr.real_point, 0) = 1) AS present_real,
            if(pm.team = 0, f.dead0 > f.dead1, f.dead1 > f.dead0) AS lost,
            if(pm.team = 0, f.tier0 < f.tier1, f.tier1 < f.tier0) AS tier_down,
            ifNull(if(pm.team = 0, c.lost0, c.lost1), 0) > 0 AS costly
          FROM pm JOIN fights f ON f.replay_id = pm.replay_id
          LEFT JOIN involved i ON i.replay_id = pm.replay_id AND i.fight = f.fight AND i.blizz_id = pm.blizz_id
          LEFT JOIN near nr ON nr.replay_id = pm.replay_id AND nr.fight = f.fight AND nr.blizz_id = pm.blizz_id
          LEFT JOIN cost c ON c.replay_id = f.replay_id AND c.fight = f.fight
        )
        SQL;

    // Map objectives your team won (own camp captures, enemy structures destroyed), and whether you were there
    private const OBJECTIVE_EVENTS = <<<'SQL'
        obj_ev AS MATERIALIZED (
          SELECT pm.replay_id AS replay_id, pm.blizz_id AS blizz_id, o.t_s AS t_s, o.kind AS kind, o.x AS x, o.y AS y,
            o.player_blizz_id = pm.blizz_id AS by_you,
            row_number() OVER (PARTITION BY pm.replay_id, pm.blizz_id ORDER BY o.t_s, o.kind, o.x, o.y) AS ev
          FROM pm JOIN obs o ON o.replay_id = pm.replay_id
          WHERE o.x IS NOT NULL AND ((o.kind = 'camp' AND o.team = pm.team) OR (o.kind IN ('town', 'building') AND o.team != pm.team))
        ),
        obj AS (
          SELECT e.replay_id AS replay_id, e.blizz_id AS blizz_id, e.t_s AS t_s, e.kind AS kind, e.x AS x, e.y AS y,
            ifNull(e.by_you, 0) = 1 OR ifNull(n.near, 0) = 1 AS present
          FROM obj_ev e
          LEFT JOIN (
            SELECT e.replay_id AS replay_id, e.blizz_id AS blizz_id, e.ev AS ev, 1 AS near
            FROM (SELECT *, arrayJoin(range(intDiv(t_s - 15, 10), intDiv(t_s + 5, 10) + 1)) AS bucket FROM obj_ev) e
            JOIN pts p ON p.replay_id = e.replay_id AND p.blizz_id = e.blizz_id AND p.bucket = e.bucket
            WHERE p.t_s BETWEEN e.t_s - 15 AND e.t_s + 5 AND sqrt(pow(p.x - e.x, 2) + pow(p.y - e.y, 2)) <= 30
            GROUP BY e.replay_id, e.blizz_id, e.ev
          ) n ON n.replay_id = e.replay_id AND n.blizz_id = e.blizz_id AND n.ev = e.ev
        )
        SQL;

    // Each game's ability_links build: its own, or the newest mapped build before it, or the oldest
    private const MAPPED_BUILD = <<<'SQL'
        builds AS (SELECT DISTINCT toInt64(build) AS build FROM hp_deep.ability_links),
        mapped AS (
          SELECT g.replay_id AS replay_id, ifNull(maxIfOrNull(bl.build, bl.build <= g.build), min(bl.build)) AS mbuild
          FROM (SELECT DISTINCT replay_id, build FROM pm) g CROSS JOIN builds bl
          GROUP BY g.replay_id, g.build
        )
        SQL;

    // Heroic timing: the level-10 pick (talent_times[4]) to the first cast of a Heroic ability
    private const HEROIC = <<<'SQL'
        picks AS (SELECT replay_id, blizz_id, toInt32(talent_times[4]) AS pick_s FROM pm WHERE length(talent_times) >= 4),
        heroic_uses AS (
          SELECT u.replay_id AS replay_id, u.blizz_id AS blizz_id, toInt32(u.first_use) AS first_use_s
          FROM hp_deep.ability_usage u
          JOIN mapped mp ON mp.replay_id = u.replay_id
          JOIN hp_deep.ability_links l ON l.build = mp.mbuild AND l.abil_link = u.abil_link
          WHERE u.replay_id IN (SELECT replay_id FROM b) AND l.slot = 'Heroic'
        ),
        heroic AS (
          SELECT p.replay_id AS replay_id, p.blizz_id AS blizz_id, p.pick_s AS pick_s,
            minIfOrNull(h.first_use_s, h.first_use_s >= p.pick_s - 1) AS first_heroic_s
          FROM picks p LEFT JOIN heroic_uses h ON h.replay_id = p.replay_id AND h.blizz_id = p.blizz_id
          GROUP BY p.replay_id, p.blizz_id, p.pick_s
        )
        SQL;

    // Repeat deaths to the same enemy hero in a duel or small gank (2 killers at most); early matchups: died twice
    // to the same hero before 8:00, then again within 5 minutes of the second death
    private const NEMESIS = <<<'SQL'
        nemesis AS MATERIALIZED (
          SELECT replay_id, victim AS blizz_id, killer_hero, t_s,
            row_number() OVER (PARTITION BY replay_id, victim, killer_hero ORDER BY t_s) AS nth
          FROM (
            SELECT replay_id, victim_blizz_id AS victim, toInt32(t) AS t_s, toInt32(arrayJoin(killer_heroes)) AS killer_hero
            FROM hp_deep.deaths
            WHERE replay_id IN (SELECT replay_id FROM b) AND victim_blizz_id != 0 AND length(killer_heroes) BETWEEN 1 AND 2
          )
        ),
        matchup AS (
          SELECT n2.replay_id AS replay_id, n2.blizz_id AS blizz_id, n2.killer_hero AS killer_hero, n2.t_s AS second_s,
            ifNull(n3.t_s <= n2.t_s + 300, 0) = 1 AS repeated
          FROM (SELECT * FROM nemesis WHERE nth = 2 AND t_s < 480) n2
          LEFT JOIN (SELECT * FROM nemesis WHERE nth = 3) n3
            ON n3.replay_id = n2.replay_id AND n3.blizz_id = n2.blizz_id AND n3.killer_hero = n2.killer_hero
        )
        SQL;

    // Travel (activity); games where nobody was ever mounted while travelling (ARAM, mountless brawls) don't count
    private const TRAVEL = <<<'SQL'
        travel AS (
          SELECT replay_id, blizz_id, toInt32(travel_s) AS travel_s, toInt32(unmounted_travel_s) AS unmounted_travel_s, unmounted_trips,
            sum(toInt32(travel_s) - toInt32(unmounted_travel_s)) OVER (PARTITION BY replay_id) > 0 AS mounts_used
          FROM hp_deep.activity WHERE replay_id IN (SELECT replay_id FROM b)
        )
        SQL;

    // A first or only death within 3 cells of a bush
    private const BUSH = <<<'SQL'
        near_bush AS (
          SELECT DISTINCT game_map, toInt32(x) + dx AS x, toInt32(y) + dy AS y
          FROM hp_deep.map_bushes ARRAY JOIN range(-3, 4) AS dx ARRAY JOIN range(-3, 4) AS dy
          WHERE dx * dx + dy * dy <= 9 AND game_map IN (SELECT game_map FROM pm)
        ),
        bush AS (
          SELECT md.replay_id AS replay_id, md.blizz_id AS blizz_id, md.t_s AS t_s
          FROM md JOIN pm ON pm.replay_id = md.replay_id AND pm.blizz_id = md.blizz_id
          JOIN near_bush nb ON nb.game_map = pm.game_map AND nb.x = md.x AND nb.y = md.y
          WHERE md.fight_deaths = 1 OR md.death_order = 1
        )
        SQL;

    private static function playerGame(): string
    {
        return 'WITH {batch}, '.implode(', ', [
            self::PLAYERS, self::POINTS, self::OBJECTIVES, self::DEATHS, self::DEATH_MOMENTS, self::FIGHTS, self::FIGHT_PLAYERS,
            self::OBJECTIVE_EVENTS, self::MAPPED_BUILD, self::HEROIC, self::NEMESIS, self::TRAVEL, self::BUSH,
        ]).', '.<<<'SQL'
            -- Team deaths in the first 10 minutes, to compare players whose team was doing equally well early
            et AS (
              SELECT t.replay_id AS replay_id, t.team AS team,
                countIf(d.t_s < 600 AND d.victim_team = t.team) AS own_e, countIf(d.t_s < 600 AND d.victim_team != t.team) AS enemy_e
              FROM (SELECT DISTINCT replay_id, team FROM pm) t LEFT JOIN d3 d ON d.replay_id = t.replay_id
              GROUP BY t.replay_id, t.team
            )
            SELECT {rules_v} AS rules_v, pm.replay_id AS replay_id, pm.blizz_id AS blizz_id, pm.region AS region, pm.hero_id AS hero_id, pm.team AS team,
              pm.game_date AS game_date, pm.game_type AS game_type, pm.game_map AS game_map,
              toUInt8(pm.winner) AS win, pm.length_s AS length_s,
              ifNull(pfa.fights, 0) AS fights, ifNull(pfa.present_n, 0) AS fights_present, ifNull(pfa.present_real_n, 0) AS fights_present_real,
              ifNull(pfa.lost_n, 0) AS fights_lost, ifNull(pfa.lost_absent, 0) AS lost_absent, ifNull(pfa.lost_absent_costly, 0) AS lost_absent_costly,
              ifNull(pfa.tier_down_n, 0) AS tier_down_fights, ifNull(pfa.tier_down_present, 0) AS tier_down_present, ifNull(pfa.tier_down_lost, 0) AS tier_down_lost,
              ifNull(dd.deaths, 0) AS deaths, ifNull(dd.picked_alone, 0) AS picked_alone, ifNull(dd.caught_first, 0) AS caught_first, ifNull(dd.overstay, 0) AS overstay,
              ifNull(ob.obj_events, 0) AS obj_events, ifNull(ob.obj_present, 0) AS obj_present,
              h.pick_s AS heroic_pick_s, h.first_heroic_s AS first_heroic_s, h.first_heroic_s - h.pick_s AS heroic_delay_s,
              et.own_e AS e_team_deaths, et.enemy_e AS e_enemy_deaths,
              ifNull(pfa.e_lost_absent, 0) AS e_lost_absent,
              ifNull(dd.e_picked_alone, 0) AS e_picked_alone, ifNull(dd.e_caught_first, 0) AS e_caught_first, ifNull(dd.e_overstay, 0) AS e_overstay,
              ifNull(ob.e_obj_events, 0) AS e_obj_events, ifNull(ob.e_obj_present, 0) AS e_obj_present,
              ifNull(nm.repeat_deaths, 0) AS repeat_deaths,
              ifNull(mu.matchups_lost, 0) AS matchups_lost, ifNull(mu.matchups_unadapted, 0) AS matchups_unadapted,
              ifNull(ob.camp_events, 0) AS camp_events, ifNull(ob.camp_present, 0) AS camp_present,
              tr.travel_s AS travel_s, tr.unmounted_travel_s AS unmounted_travel_s, ifNull(tr.mounts_used, 0) = 1 AS mounts_used,
              ifNull(bd.bush_deaths, 0) AS bush_deaths, ifNull(bd.e_bush_deaths, 0) AS e_bush_deaths,
              pm.game_map IN (SELECT game_map FROM hp_deep.map_bushes) AS bush_map,
              pm.source_added_at AS source_added_at
            FROM pm
            LEFT JOIN (
              SELECT replay_id, blizz_id, count() AS fights, countIf(present) AS present_n, countIf(present_real) AS present_real_n, countIf(lost) AS lost_n,
                countIf(lost AND NOT present) AS lost_absent, countIf(lost AND NOT present AND costly) AS lost_absent_costly,
                countIf(tier_down) AS tier_down_n, countIf(tier_down AND present) AS tier_down_present, countIf(tier_down AND present AND lost) AS tier_down_lost,
                countIf(first_s < 600 AND lost AND NOT present) AS e_lost_absent
              FROM pf GROUP BY replay_id, blizz_id
            ) pfa ON pfa.replay_id = pm.replay_id AND pfa.blizz_id = pm.blizz_id
            LEFT JOIN (
              SELECT replay_id, blizz_id, count() AS deaths, countIf(fight_deaths = 1) AS picked_alone,
                countIf(fight_deaths >= 2 AND death_order = 1) AS caught_first, countIf(behind_before >= 2) AS overstay,
                countIf(t_s < 600 AND fight_deaths = 1) AS e_picked_alone, countIf(t_s < 600 AND fight_deaths >= 2 AND death_order = 1) AS e_caught_first,
                countIf(t_s < 600 AND behind_before >= 2) AS e_overstay
              FROM md GROUP BY replay_id, blizz_id
            ) dd ON dd.replay_id = pm.replay_id AND dd.blizz_id = pm.blizz_id
            LEFT JOIN (
              SELECT replay_id, blizz_id, count() AS obj_events, countIf(present) AS obj_present,
                countIf(t_s < 600) AS e_obj_events, countIf(t_s < 600 AND present) AS e_obj_present,
                countIf(kind = 'camp') AS camp_events, countIf(kind = 'camp' AND present) AS camp_present
              FROM obj GROUP BY replay_id, blizz_id
            ) ob ON ob.replay_id = pm.replay_id AND ob.blizz_id = pm.blizz_id
            LEFT JOIN heroic h ON h.replay_id = pm.replay_id AND h.blizz_id = pm.blizz_id
            LEFT JOIN (SELECT replay_id, blizz_id, countIf(nth >= 3) AS repeat_deaths FROM nemesis GROUP BY replay_id, blizz_id) nm
              ON nm.replay_id = pm.replay_id AND nm.blizz_id = pm.blizz_id
            LEFT JOIN (SELECT replay_id, blizz_id, count() AS matchups_lost, countIf(repeated) AS matchups_unadapted FROM matchup GROUP BY replay_id, blizz_id) mu
              ON mu.replay_id = pm.replay_id AND mu.blizz_id = pm.blizz_id
            LEFT JOIN travel tr ON tr.replay_id = pm.replay_id AND tr.blizz_id = pm.blizz_id
            LEFT JOIN (SELECT replay_id, blizz_id, count() AS bush_deaths, countIf(t_s < 600) AS e_bush_deaths FROM bush GROUP BY replay_id, blizz_id) bd
              ON bd.replay_id = pm.replay_id AND bd.blizz_id = pm.blizz_id
            LEFT JOIN et ON et.replay_id = pm.replay_id AND et.team = pm.team
            SQL;
    }

    // Each flagged moment, for the "your recent examples" lists and replay links. skipped_camp isn't stored: it's a
    // missed camp ('missed_objective', detail '... a camp') on a hero coaching_hero_camps marks strong.
    private static function events(): string
    {
        return 'WITH {batch}, '.implode(', ', [
            self::PLAYERS, self::POINTS, self::OBJECTIVES, self::DEATHS, self::DEATH_MOMENTS, self::FIGHTS, self::FIGHT_PLAYERS,
            self::OBJECTIVE_EVENTS, self::MAPPED_BUILD, self::HEROIC, self::NEMESIS, self::TRAVEL, self::BUSH,
        ]).' '.<<<'SQL'
            SELECT {rules_v} AS rules_v, pm.replay_id AS replay_id, pm.blizz_id AS blizz_id, pm.region AS region, pm.hero_id AS hero_id,
              pm.game_date AS game_date, pm.game_map AS game_map, e.kind AS kind, e.t_s AS t_s, e.detail AS detail, e.ref_hero_id AS ref_hero_id,
              pm.source_added_at AS source_added_at
            FROM pm JOIN (
              SELECT replay_id, blizz_id, 'overstay' AS kind, t_s, concat('Died ', toString(behind_before), ' deaths behind in the fight') AS detail, CAST(NULL AS Nullable(Int32)) AS ref_hero_id FROM md WHERE behind_before >= 2
              UNION ALL SELECT replay_id, blizz_id, 'caught_first', t_s, concat('First death of a ', toString(fight_deaths), '-death fight'), NULL FROM md WHERE fight_deaths >= 2 AND death_order = 1
              UNION ALL SELECT replay_id, blizz_id, 'picked_alone', t_s, 'Died with no other death within 15 s', NULL FROM md WHERE fight_deaths = 1
              UNION ALL SELECT replay_id, blizz_id, 'missed_lost_fight', first_s, if(costly, 'Missed a lost fight; the team then gave up an objective or structure', 'Missed a lost fight'), NULL FROM pf WHERE lost AND NOT present
              UNION ALL SELECT replay_id, blizz_id, 'tier_down_fight', first_s, if(lost, 'Fought a talent tier down and lost', 'Fought a talent tier down'), NULL FROM pf WHERE tier_down AND present
              UNION ALL SELECT replay_id, blizz_id, 'missed_objective', t_s, concat('Not there when your team took ', if(kind = 'camp', 'a camp', 'a structure')), NULL FROM obj WHERE NOT present
              UNION ALL SELECT replay_id, blizz_id, 'slow_heroic', first_heroic_s, concat('First heroic ', toString(first_heroic_s - pick_s), ' s after picking it'), NULL FROM heroic WHERE first_heroic_s - pick_s > 60
              UNION ALL SELECT replay_id, blizz_id, 'unused_heroic', pick_s, 'Picked a heroic and never cast it', NULL FROM heroic WHERE first_heroic_s IS NULL
              UNION ALL SELECT replay_id, blizz_id, 'repeat_nemesis', t_s, concat('Died to the same hero for the ', toString(nth), if(nth = 3, 'rd', 'th'), ' time'), killer_hero FROM nemesis WHERE nth >= 3
              UNION ALL SELECT replay_id, blizz_id, 'matchup_unadapted', second_s, 'Died twice to this hero before 8:00, then again within 5 minutes', killer_hero FROM matchup WHERE repeated
              UNION ALL SELECT replay_id, blizz_id, 'unmounted_trip', toInt32(trip.t), concat('Walked ', toString(trip.dur), ' s without mounting'), NULL FROM travel ARRAY JOIN unmounted_trips AS trip WHERE mounts_used
              UNION ALL SELECT replay_id, blizz_id, 'bush_death', t_s, 'Caught at a bush: first or only death, within 3 units of a bush', NULL FROM bush
            ) e ON e.replay_id = pm.replay_id AND e.blizz_id = pm.blizz_id
            SQL;
    }

    // Laning across the whole game, from real positions after the first minute (coach_laning). In a lane: within 8
    // of its path; at base: within 22 of a lane end; at a camp: within 10; in a fight: 10 s before its first death to
    // 5 s after its last. Lane time is over "open" time (not in a fight, not at base). One row per player, game and
    // phase ('early' to 10:00, 'mid' to 20:00, 'late', 'all').
    private static function laning(): string
    {
        return 'WITH {batch}, '.implode(', ', [self::PLAYERS, self::POINTS, self::DEATHS]).', '.<<<'SQL'
            ends AS (
              SELECT l.game_map AS game_map, toInt32(l.x) AS x, toInt32(l.y) AS y
              FROM hp_deep.map_lanes l
              JOIN (SELECT game_map, lane, max(seq) AS last FROM hp_deep.map_lanes GROUP BY game_map, lane) m ON m.game_map = l.game_map AND m.lane = l.lane
              WHERE l.seq = 0 OR l.seq = m.last
            ),
            lf AS (
              SELECT replay_id, min(t_s) - 10 AS s, max(t_s) + 5 AS e FROM d3 GROUP BY replay_id, fight HAVING count() >= 2
            ),
            rp AS (
              SELECT *, multiIf(t_s < 600, 'early', t_s < 1200, 'mid', 'late') AS phase FROM pts WHERE est = 0 AND t_s >= 60
            ),
            in_fight AS (
              SELECT DISTINCT p.replay_id AS replay_id, p.blizz_id AS blizz_id, p.n AS n FROM rp p JOIN lf f ON f.replay_id = p.replay_id WHERE p.t_s BETWEEN f.s AND f.e
            ),
            at_base AS (
              SELECT DISTINCT p.replay_id AS replay_id, p.blizz_id AS blizz_id, p.n AS n FROM rp p JOIN ends e ON e.game_map = p.game_map
              WHERE sqrt(pow(p.x - e.x, 2) + pow(p.y - e.y, 2)) < 22
            ),
            at_camp AS (
              SELECT DISTINCT p.replay_id AS replay_id, p.blizz_id AS blizz_id, p.n AS n FROM rp p JOIN hp_deep.map_camps c ON c.game_map = p.game_map
              WHERE sqrt(pow(p.x - toInt32(c.x), 2) + pow(p.y - toInt32(c.y), 2)) < 10
            ),
            -- Teammates' positions per 5 s (every point), for soaking alone
            slots AS (
              SELECT replay_id, blizz_id, team, intDiv(t_s, 5) AS slot, avg(x) AS x, avg(y) AS y FROM pts GROUP BY replay_id, blizz_id, team, slot
            ),
            open AS (
              SELECT p.replay_id AS replay_id, p.blizz_id AS blizz_id, p.team AS team, p.n AS n, p.t_s AS t_s, p.x AS x, p.y AS y, p.phase AS phase,
                c.lane AS lane, if(p.team = 0, c.progress, 1 - c.progress) AS push, ac.n IS NOT NULL AS camp
              FROM rp p
              LEFT JOIN in_fight f ON f.replay_id = p.replay_id AND f.blizz_id = p.blizz_id AND f.n = p.n
              LEFT JOIN at_base bs ON bs.replay_id = p.replay_id AND bs.blizz_id = p.blizz_id AND bs.n = p.n
              LEFT JOIN at_camp ac ON ac.replay_id = p.replay_id AND ac.blizz_id = p.blizz_id AND ac.n = p.n
              LEFT JOIN (SELECT game_map, toInt32(x) AS x, toInt32(y) AS y, lane, progress FROM hp_deep.map_lane_cells WHERE dist <= 8) c
                ON c.game_map = p.game_map AND c.x = p.x AND c.y = p.y
              WHERE f.n IS NULL AND bs.n IS NULL
            ),
            company AS (
              SELECT DISTINCT o.replay_id AS replay_id, o.blizz_id AS blizz_id, o.n AS n
              FROM open o JOIN slots s ON s.replay_id = o.replay_id AND s.team = o.team AND s.slot = intDiv(o.t_s, 5)
              WHERE s.blizz_id != o.blizz_id AND o.lane IS NOT NULL AND sqrt(pow(o.x - s.x, 2) + pow(o.y - s.y, 2)) <= 15
            ),
            marked AS (
              SELECT o.*, c.n IS NOT NULL AS with_team,
                -- A change of lane between consecutive in-lane points
                ifNull(o.lane IS NOT NULL AND lagInFrame(o.lane) OVER (PARTITION BY o.replay_id, o.blizz_id, o.lane IS NOT NULL ORDER BY o.t_s
                  ROWS BETWEEN 1 PRECEDING AND CURRENT ROW) != o.lane, 0) = 1 AS switched
              FROM open o LEFT JOIN company c ON c.replay_id = o.replay_id AND c.blizz_id = o.blizz_id AND c.n = o.n
            ),
            lane_counts AS (
              SELECT replay_id, blizz_id, ph, lane, count() AS cnt FROM marked ARRAY JOIN [phase, 'all'] AS ph WHERE lane IS NOT NULL
              GROUP BY replay_id, blizz_id, ph, lane
            ),
            main AS (
              SELECT replay_id, blizz_id, ph, argMax(lane, cnt) AS top_lane, max(cnt) AS top_n FROM lane_counts GROUP BY replay_id, blizz_id, ph
            )
            SELECT m.replay_id AS replay_id, m.blizz_id AS blizz_id, row_phase AS phase, count() AS open_points,
              countIf(m.lane IS NOT NULL) / count() AS lane_share,
              countIf(m.lane IS NULL AND m.camp) / count() AS camp_share,
              countIf(m.lane IS NULL AND NOT m.camp) / count() AS away_share,
              any(mn.top_lane) AS main_lane,
              any(mn.top_n) / nullIf(countIf(m.lane IS NOT NULL), 0) AS main_lane_share,
              countIf(m.switched) AS lane_switches,
              countIf(m.lane IS NOT NULL AND NOT m.with_team) / nullIf(countIf(m.lane IS NOT NULL), 0) AS solo_lane_share,
              avg(m.push) AS lane_push,
              countIf(m.push > 0.5) / nullIf(countIf(m.lane IS NOT NULL), 0) AS enemy_side_share,
              any(g.source_added_at) AS source_added_at
            FROM marked m ARRAY JOIN [m.phase, 'all'] AS row_phase
            LEFT JOIN main mn ON mn.replay_id = m.replay_id AND mn.blizz_id = m.blizz_id AND mn.ph = row_phase
            JOIN (SELECT DISTINCT replay_id, source_added_at FROM pm) g ON g.replay_id = m.replay_id
            GROUP BY m.replay_id, m.blizz_id, row_phase
            SQL;
    }

    // Where each player stands when a fight (2+ deaths) starts (coach_fight_positions): their average position over the
    // 10 s before the first death against their team's centre and the line to the enemy's. ahead: units in front of
    // the team centre; rank 1 is the front. Late: first within 25 of the fight's centre only after it started. Died at
    // the front: the team's furthest-forward death in a fight where it lost 2+.
    private static function fightPositions(): string
    {
        return 'WITH {batch}, '.implode(', ', [self::PLAYERS, self::POINTS, self::OBJECTIVES, self::DEATHS, self::FIGHTS, self::FIGHT_PLAYERS]).', '.<<<'SQL'
            -- Each fight's players present, with its times and centre, so positions are joined two tables at a time
            present AS MATERIALIZED (
              SELECT fp.replay_id AS replay_id, fp.fight AS fight, fp.blizz_id AS blizz_id, pm.team AS team,
                f.first_s AS first_s, f.start_s AS start_s, f.end_s AS end_s, f.cx AS cx, f.cy AS cy
              FROM pf fp
              JOIN pm ON pm.replay_id = fp.replay_id AND pm.blizz_id = fp.blizz_id
              JOIN fights f ON f.replay_id = fp.replay_id AND f.fight = fp.fight
              WHERE fp.present
            ),
            pre AS (
              SELECT pr.replay_id AS replay_id, pr.fight AS fight, pr.blizz_id AS blizz_id, pr.team AS team, avg(p.x) AS x, avg(p.y) AS y
              FROM (SELECT *, arrayJoin(range(intDiv(start_s, 10), intDiv(first_s, 10) + 1)) AS bucket FROM present) pr
              JOIN pts p ON p.replay_id = pr.replay_id AND p.blizz_id = pr.blizz_id AND p.bucket = pr.bucket
              WHERE p.t_s BETWEEN pr.start_s AND pr.first_s
              GROUP BY pr.replay_id, pr.fight, pr.blizz_id, pr.team
            ),
            cent AS (SELECT replay_id, fight, team, avg(x) AS cx, avg(y) AS cy, count() AS n FROM pre GROUP BY replay_id, fight, team),
            axis AS (
              SELECT own.replay_id AS replay_id, own.fight AS fight, own.team AS team, own.cx AS cx, own.cy AS cy,
                (en.cx - own.cx) / nullIf(sqrt(pow(en.cx - own.cx, 2) + pow(en.cy - own.cy, 2)), 0) AS ux,
                (en.cy - own.cy) / nullIf(sqrt(pow(en.cx - own.cx, 2) + pow(en.cy - own.cy, 2)), 0) AS uy
              FROM cent own JOIN cent en ON en.replay_id = own.replay_id AND en.fight = own.fight AND en.team = 1 - own.team
              WHERE own.n >= 3
            ),
            depth AS (
              SELECT pre.replay_id AS replay_id, pre.fight AS fight, pre.blizz_id AS blizz_id, pre.team AS team,
                (pre.x - a.cx) * a.ux + (pre.y - a.cy) * a.uy AS ahead,
                rank() OVER (PARTITION BY pre.replay_id, pre.fight, pre.team ORDER BY (pre.x - a.cx) * a.ux + (pre.y - a.cy) * a.uy DESC) AS rank_front,
                count() OVER (PARTITION BY pre.replay_id, pre.fight, pre.team) AS team_n
              FROM pre JOIN axis a ON a.replay_id = pre.replay_id AND a.fight = pre.fight AND a.team = pre.team
              WHERE a.ux IS NOT NULL
            ),
            arrival AS (
              SELECT pr.replay_id AS replay_id, pr.fight AS fight, pr.blizz_id AS blizz_id, min(p.t_s) > any(pr.first_s) AS late
              FROM (SELECT *, arrayJoin(range(intDiv(start_s, 10), intDiv(end_s, 10) + 1)) AS bucket FROM present) pr
              JOIN pts p ON p.replay_id = pr.replay_id AND p.blizz_id = pr.blizz_id AND p.bucket = pr.bucket
              WHERE p.t_s BETWEEN pr.start_s AND pr.end_s AND sqrt(pow(p.x - pr.cx, 2) + pow(p.y - pr.cy, 2)) <= 25
              GROUP BY pr.replay_id, pr.fight, pr.blizz_id
            ),
            front_deaths AS (
              SELECT d.replay_id AS replay_id, d.victim AS blizz_id,
                row_number() OVER (PARTITION BY d.replay_id, d.fight, d.victim_team ORDER BY (d.x - a.cx) * a.ux + (d.y - a.cy) * a.uy DESC) = 1
                  AND count() OVER (PARTITION BY d.replay_id, d.fight, d.victim_team) >= 2 AS front
              FROM d3 d JOIN axis a ON a.replay_id = d.replay_id AND a.fight = d.fight AND a.team = d.victim_team
              WHERE d.victim != 0 AND a.ux IS NOT NULL
            )
            SELECT dp.replay_id AS replay_id, dp.blizz_id AS blizz_id, count() AS fights_measured,
              avg(dp.ahead) AS fight_ahead,
              countIf(dp.rank_front = 1 AND dp.team_n >= 3) / count() AS front_share,
              countIf(dp.rank_front = dp.team_n AND dp.team_n >= 3) / count() AS back_share,
              countIf(ar.late) / nullIf(countIf(ar.late IS NOT NULL), 0) AS late_share,
              any(fd.front_deaths) AS front_deaths,
              any(g.source_added_at) AS source_added_at
            FROM depth dp
            LEFT JOIN arrival ar ON ar.replay_id = dp.replay_id AND ar.fight = dp.fight AND ar.blizz_id = dp.blizz_id
            LEFT JOIN (SELECT replay_id, blizz_id, countIf(front) AS front_deaths FROM front_deaths GROUP BY replay_id, blizz_id) fd
              ON fd.replay_id = dp.replay_id AND fd.blizz_id = dp.blizz_id
            JOIN (SELECT DISTINCT replay_id, source_added_at FROM pm) g ON g.replay_id = dp.replay_id
            GROUP BY dp.replay_id, dp.blizz_id
            SQL;
    }

    // Getting to your team's camp captures and enemy structure kills (coach_objective_arrival): seconds before the
    // capture the player was first within 30, looking back up to 60 s, at events they were at. Contesting: share of
    // the enemy's camp captures where the player was within 30 from 15 s before to 5 s after.
    private static function objectiveArrival(): string
    {
        return 'WITH {batch}, '.implode(', ', [self::PLAYERS, self::POINTS, self::OBJECTIVES, self::OBJECTIVE_EVENTS]).', '.<<<'SQL'
            own AS (
              SELECT o.replay_id AS replay_id, o.blizz_id AS blizz_id, o.t_s AS t_s, min(p.t_s) AS arrived
              FROM obj o JOIN pts p ON p.replay_id = o.replay_id AND p.blizz_id = o.blizz_id
              WHERE o.present AND p.t_s BETWEEN o.t_s - 60 AND o.t_s + 5 AND sqrt(pow(p.x - o.x, 2) + pow(p.y - o.y, 2)) <= 30
              GROUP BY o.replay_id, o.blizz_id, o.t_s
            ),
            enemy AS (
              SELECT DISTINCT pm.replay_id AS replay_id, pm.blizz_id AS blizz_id, ob.t_s AS t_s, ob.x AS x, ob.y AS y
              FROM pm JOIN obs ob ON ob.replay_id = pm.replay_id
              WHERE ob.kind = 'camp' AND ob.team != pm.team AND ob.x IS NOT NULL
            ),
            there AS (
              SELECT DISTINCT e.replay_id AS replay_id, e.blizz_id AS blizz_id, e.t_s AS t_s
              FROM enemy e JOIN pts p ON p.replay_id = e.replay_id AND p.blizz_id = e.blizz_id
              WHERE p.t_s BETWEEN e.t_s - 15 AND e.t_s + 5 AND sqrt(pow(p.x - e.x, 2) + pow(p.y - e.y, 2)) <= 30
            ),
            contested AS (
              SELECT e.replay_id AS replay_id, e.blizz_id AS blizz_id, e.t_s AS t_s, max(th.t_s IS NOT NULL) AS there
              FROM (SELECT DISTINCT replay_id, blizz_id, t_s FROM enemy) e
              LEFT JOIN there th ON th.replay_id = e.replay_id AND th.blizz_id = e.blizz_id AND th.t_s = e.t_s
              GROUP BY e.replay_id, e.blizz_id, e.t_s
            ),
            a AS (SELECT replay_id, blizz_id, avg(t_s - arrived) AS objective_lead_s, count() AS objectives_reached FROM own GROUP BY replay_id, blizz_id),
            c AS (SELECT replay_id, blizz_id, count() AS enemy_camps, countIf(there = 1) / count() AS contest_share FROM contested GROUP BY replay_id, blizz_id)
            SELECT assumeNotNull(coalesce(a.replay_id, c.replay_id)) AS replay_id, assumeNotNull(coalesce(a.blizz_id, c.blizz_id)) AS blizz_id,
              a.objective_lead_s AS objective_lead_s, a.objectives_reached AS objectives_reached, c.enemy_camps AS enemy_camps, c.contest_share AS contest_share,
              any(g.source_added_at) AS source_added_at
            FROM a FULL JOIN c ON c.replay_id = a.replay_id AND c.blizz_id = a.blizz_id
            JOIN (SELECT DISTINCT replay_id, source_added_at FROM pm) g ON g.replay_id = coalesce(a.replay_id, c.replay_id)
            GROUP BY replay_id, blizz_id, a.objective_lead_s, a.objectives_reached, c.enemy_camps, c.contest_share
            SQL;
    }

    // Boss takes (coach_boss_takes): every boss camp capture, and where each player was over the 20 s before it.
    // status, first match wins: present (within 15 of the camp), dead (died in the minute before), objective (within
    // 25 of an objective unit alive then; before v6, an objective event within 30 s and 40+ from the camp), lane (in a
    // lane on their own half), elsewhere. own = the player's team took it; take_n = the game's 1st, 2nd... boss.
    private static function bossTakes(): string
    {
        return 'WITH {batch}, '.implode(', ', [self::PLAYERS, self::POINTS, self::OBJECTIVES]).', '.<<<'SQL'
            takes AS (
              SELECT replay_id, team AS taker, t_s, x, y, row_number() OVER (PARTITION BY replay_id ORDER BY t_s) AS take_n
              FROM obs WHERE kind = 'camp' AND type = 'Boss Camp' AND x IS NOT NULL AND team IS NOT NULL
            ),
            win AS (
              SELECT k.replay_id AS replay_id, k.t_s AS t_s, p.blizz_id AS blizz_id, p.team AS team, p.game_map AS game_map,
                min(sqrt(pow(p.x - k.x, 2) + pow(p.y - k.y, 2))) AS camp_dist,
                argMax(p.x, p.t_s) AS last_x, argMax(p.y, p.t_s) AS last_y
              FROM takes k JOIN pts p ON p.replay_id = k.replay_id
              WHERE p.t_s BETWEEN k.t_s - 20 AND k.t_s
              GROUP BY k.replay_id, k.t_s, p.blizz_id, p.team, p.game_map
            ),
            dead AS (
              SELECT DISTINCT k.replay_id AS replay_id, k.t_s AS t_s, d.victim_blizz_id AS blizz_id
              FROM takes k JOIN hp_deep.deaths d ON d.replay_id = k.replay_id
              WHERE d.replay_id IN (SELECT replay_id FROM b) AND toInt32(d.t) BETWEEN k.t_s - 60 AND k.t_s
            ),
            ou AS (
              SELECT replay_id, toInt32(born_t) AS born_s, ifNull(toInt32(died_t), 99999) AS died_s, toInt32(born_x) AS born_x, toInt32(born_y) AS born_y
              FROM hp_deep.objective_units WHERE replay_id IN (SELECT replay_id FROM b) AND kind = 'objective' AND born_x IS NOT NULL
            ),
            v6 AS (SELECT DISTINCT replay_id FROM ou),
            at_objective AS (
              SELECT DISTINCT w.replay_id AS replay_id, w.t_s AS t_s, w.blizz_id AS blizz_id
              FROM win w JOIN ou ON ou.replay_id = w.replay_id
              WHERE w.t_s BETWEEN ou.born_s AND ou.died_s AND sqrt(pow(w.last_x - ou.born_x, 2) + pow(w.last_y - ou.born_y, 2)) <= 25
            ),
            objective_time AS (
              SELECT DISTINCT k.replay_id AS replay_id, k.t_s AS t_s
              FROM takes k JOIN obs o ON o.replay_id = k.replay_id
              WHERE o.kind = 'objective' AND abs(o.t_s - k.t_s) <= 30
            ),
            bases AS (SELECT replay_id, team, avg(x) AS bx, avg(y) AS by_ FROM pts WHERE n = 1 GROUP BY replay_id, team),
            in_lane AS (
              SELECT DISTINCT w.replay_id AS replay_id, w.t_s AS t_s, w.blizz_id AS blizz_id
              FROM win w
              JOIN hp_deep.map_lane_cells c ON c.game_map = w.game_map AND toInt32(c.x) = w.last_x AND toInt32(c.y) = w.last_y
              JOIN bases ob ON ob.replay_id = w.replay_id AND ob.team = w.team
              JOIN bases eb ON eb.replay_id = w.replay_id AND eb.team = 1 - w.team
              WHERE sqrt(pow(w.last_x - ob.bx, 2) + pow(w.last_y - ob.by_, 2)) < sqrt(pow(w.last_x - eb.bx, 2) + pow(w.last_y - eb.by_, 2))
            )
            SELECT k.replay_id AS replay_id, pm.blizz_id AS blizz_id, pm.team AS team, pm.hero_id AS hero_id, pm.winner AS winner,
              pm.game_date AS game_date, pm.game_type AS game_type, pm.game_map AS game_map,
              k.t_s AS t_s, k.take_n AS take_n, k.taker = pm.team AS own, k.x AS x, k.y AS y, w.camp_dist AS camp_dist,
              multiIf(
                w.camp_dist <= 15, 'present',
                dd.blizz_id IS NOT NULL, 'dead',
                ao.blizz_id IS NOT NULL, 'objective',
                v6.replay_id IS NULL AND ot.replay_id IS NOT NULL AND ifNull(w.camp_dist, 999) > 40, 'objective',
                il.blizz_id IS NOT NULL, 'lane',
                'elsewhere'
              ) AS status,
              pm.source_added_at AS source_added_at
            FROM takes k
            JOIN pm ON pm.replay_id = k.replay_id
            LEFT JOIN win w ON w.replay_id = k.replay_id AND w.t_s = k.t_s AND w.blizz_id = pm.blizz_id
            LEFT JOIN dead dd ON dd.replay_id = k.replay_id AND dd.t_s = k.t_s AND dd.blizz_id = pm.blizz_id
            LEFT JOIN at_objective ao ON ao.replay_id = k.replay_id AND ao.t_s = k.t_s AND ao.blizz_id = pm.blizz_id
            LEFT JOIN objective_time ot ON ot.replay_id = k.replay_id AND ot.t_s = k.t_s
            LEFT JOIN v6 ON v6.replay_id = k.replay_id
            LEFT JOIN in_lane il ON il.replay_id = k.replay_id AND il.t_s = k.t_s AND il.blizz_id = pm.blizz_id
            SQL;
    }

    // Objective presence (v6 games, coach_objective_presence): for each map objective unit with a place to fight over,
    // whether each player was within 20 of it while it was up. side: 'attack' for objectives either team can take;
    // pushing objectives are 'escort' for their team and 'defend' for the other (within 25 of a recorded point, +-5 s).
    private static function objectivePresence(): string
    {
        return 'WITH {batch}, '.implode(', ', [self::PLAYERS, self::POINTS]).', '.<<<'SQL'
            ou AS (
              SELECT replay_id, name, CAST(team AS Nullable(Int32)) AS team, toInt32(born_t) AS born_s, ifNull(toInt32(died_t), toInt32(born_t) + 120) AS died_s,
                toInt32(born_x) AS born_x, toInt32(born_y) AS born_y, t, x, y,
                row_number() OVER (PARTITION BY replay_id ORDER BY born_t, name, born_x, born_y) AS unit_n
              FROM hp_deep.objective_units WHERE replay_id IN (SELECT replay_id FROM b) AND kind = 'objective' AND born_x IS NOT NULL
            ),
            rows_ AS (
              SELECT ou.replay_id AS replay_id, ou.unit_n AS unit_n, ou.name AS name, ou.born_s AS born_s, pm.blizz_id AS blizz_id, pm.team AS team,
                pm.hero_id AS hero_id, pm.winner AS winner, pm.game_date AS game_date, pm.game_type AS game_type, pm.game_map AS game_map,
                multiIf(ou.team IS NULL, 'attack', ou.team = pm.team, 'escort', 'defend') AS side, pm.source_added_at AS source_added_at
              FROM ou JOIN pm ON pm.replay_id = ou.replay_id
            ),
            near_static AS (
              SELECT DISTINCT ou.replay_id AS replay_id, ou.unit_n AS unit_n, p.blizz_id AS blizz_id
              FROM ou JOIN pts p ON p.replay_id = ou.replay_id
              WHERE ou.team IS NULL AND p.t_s BETWEEN ou.born_s AND ou.died_s AND sqrt(pow(p.x - ou.born_x, 2) + pow(p.y - ou.born_y, 2)) <= 20
            ),
            -- A pushing unit's path: where it was born, then each recorded point; matched to positions in 5 s buckets
            path AS (
              SELECT o.replay_id AS replay_id, o.unit_n AS unit_n, toInt32(pt.1) AS t_s, toInt32(pt.2) AS x, toInt32(pt.3) AS y
              FROM ou o ARRAY JOIN arrayConcat([(toUInt16(o.born_s), toUInt8(o.born_x), toUInt8(o.born_y))], arrayZip(o.t, o.x, o.y)) AS pt
              WHERE o.team IS NOT NULL
            ),
            near_moving AS (
              SELECT DISTINCT u.replay_id AS replay_id, u.unit_n AS unit_n, p.blizz_id AS blizz_id
              FROM (SELECT *, arrayJoin([intDiv(t_s, 5) - 1, intDiv(t_s, 5), intDiv(t_s, 5) + 1]) AS bucket FROM path) u
              JOIN (SELECT *, intDiv(t_s, 5) AS bucket FROM pts) p ON p.replay_id = u.replay_id AND p.bucket = u.bucket
              WHERE abs(p.t_s - u.t_s) <= 5 AND sqrt(pow(p.x - u.x, 2) + pow(p.y - u.y, 2)) <= 25
            )
            SELECT r.replay_id AS replay_id, r.unit_n AS unit_n, r.name AS name, r.born_s AS born_s, r.blizz_id AS blizz_id, r.team AS team,
              r.hero_id AS hero_id, r.winner AS winner, r.game_date AS game_date, r.game_type AS game_type, r.game_map AS game_map, r.side AS side,
              (s.blizz_id IS NOT NULL OR m.blizz_id IS NOT NULL) AS present, r.source_added_at AS source_added_at
            FROM rows_ r
            LEFT JOIN near_static s ON s.replay_id = r.replay_id AND s.unit_n = r.unit_n AND s.blizz_id = r.blizz_id
            LEFT JOIN near_moving m ON m.replay_id = r.replay_id AND m.unit_n = r.unit_n AND m.blizz_id = r.blizz_id
            SQL;
    }

    // Every measured thing about a player's game, one row per metric (player_game_metrics_src): counts per minute,
    // shares 0-1, timings in seconds; left out when there's nothing to measure. Custom games and games under 5 minutes
    // are left out. Reads the stored coaching and positioning rows of its games; positioning (enemy half, teammate
    // distance) is worked out here.
    private static function metrics(): string
    {
        return 'WITH {batch}, '.implode(', ', [self::PLAYERS, self::POINTS, self::MAPPED_BUILD]).', '.<<<'SQL'
            c AS (SELECT * FROM hp_deep.coaching_player_game WHERE replay_id IN (SELECT replay_id FROM b)),
            s AS (
              SELECT replay_id, blizz_id, hero_damage, teamfight_hero_damage, takedowns, kills, stunning_enemies, rooting_enemies, silencing_enemies,
                deaths AS score_deaths, time_spent_dead, escapes, siege_damage, structure_damage, experience_contribution, merc_camp_captures,
                healing, self_healing, protection_allies, clutch_heals, damage_taken
              FROM hp.games WHERE replay_id IN (SELECT replay_id FROM b)
            ),
            act AS (SELECT replay_id, blizz_id, arrayAvg(cmds_per_min) AS cmds_per_min FROM hp_deep.activity WHERE replay_id IN (SELECT replay_id FROM b)),
            -- Enemy half: share of real positions closer to the enemy base (where its heroes first appear) than to your own.
            -- Teammate distance: every point averaged per 5 s, against the mean of the teammates in the same 5 s.
            bases AS (SELECT replay_id, team, avg(x) AS base_x, avg(y) AS base_y FROM pts WHERE n = 1 GROUP BY replay_id, team),
            half AS (
              SELECT p.replay_id AS replay_id, p.blizz_id AS blizz_id,
                avg(if(sqrt(pow(p.x - eb.base_x, 2) + pow(p.y - eb.base_y, 2)) < sqrt(pow(p.x - ob.base_x, 2) + pow(p.y - ob.base_y, 2)), 1, 0)) AS enemy_half_share,
                count() AS real_points
              FROM pts p
              JOIN bases ob ON ob.replay_id = p.replay_id AND ob.team = p.team
              JOIN bases eb ON eb.replay_id = p.replay_id AND eb.team = 1 - p.team
              WHERE p.est = 0 AND p.t_s >= 60
              GROUP BY p.replay_id, p.blizz_id
            ),
            slots AS (SELECT replay_id, blizz_id, team, intDiv(t_s, 5) AS slot, avg(x) AS x, avg(y) AS y FROM pts WHERE t_s >= 60 GROUP BY replay_id, blizz_id, team, slot),
            team_slots AS (SELECT replay_id, team, slot, sum(x) AS sx, sum(y) AS sy, count() AS cnt FROM slots GROUP BY replay_id, team, slot),
            spread AS (
              SELECT s.replay_id AS replay_id, s.blizz_id AS blizz_id,
                avg(sqrt(pow(s.x - (t.sx - s.x) / (t.cnt - 1), 2) + pow(s.y - (t.sy - s.y) / (t.cnt - 1), 2))) AS team_distance
              FROM slots s JOIN team_slots t ON t.replay_id = s.replay_id AND t.team = s.team AND t.slot = s.slot
              WHERE t.cnt >= 3
              GROUP BY s.replay_id, s.blizz_id
            ),
            lan AS (SELECT * FROM hp_deep.positioning_laning WHERE phase = 'all' AND replay_id IN (SELECT replay_id FROM b)),
            fpos AS (SELECT * FROM hp_deep.positioning_fights WHERE replay_id IN (SELECT replay_id FROM b)),
            oarr AS (SELECT * FROM hp_deep.positioning_objectives WHERE replay_id IN (SELECT replay_id FROM b)),
            abil AS (
              SELECT u.replay_id AS replay_id, u.blizz_id AS blizz_id, u.abil_link AS abil_link, sum(u.casts) AS casts
              FROM hp_deep.ability_usage u
              JOIN mapped mp ON mp.replay_id = u.replay_id
              JOIN hp_deep.ability_links l ON l.build = mp.mbuild AND l.abil_link = u.abil_link
              WHERE u.replay_id IN (SELECT replay_id FROM b) AND l.slot IN ('Basic', 'Heroic', 'Trait', 'Activable')
              GROUP BY u.replay_id, u.blizz_id, u.abil_link
            ),
            g AS (
              SELECT c.replay_id AS replay_id, c.blizz_id AS blizz_id, c.hero_id AS hero_id, c.team AS team, c.game_date AS game_date,
                c.game_type AS game_type, c.game_map AS game_map, c.win AS win, c.length_s AS length_s, c.overstay AS overstay,
                c.picked_alone AS picked_alone, c.caught_first AS caught_first, c.repeat_deaths AS repeat_deaths, c.bush_map AS bush_map,
                c.bush_deaths AS bush_deaths, c.fights_present AS fights_present, c.fights AS fights, c.lost_absent AS lost_absent,
                c.fights_lost AS fights_lost, c.lost_absent_costly AS lost_absent_costly, c.tier_down_present AS tier_down_present,
                c.tier_down_fights AS tier_down_fights, c.obj_present AS obj_present, c.obj_events AS obj_events, c.camp_present AS camp_present,
                c.camp_events AS camp_events, c.heroic_delay_s AS heroic_delay_s, c.mounts_used AS mounts_used,
                c.unmounted_travel_s AS unmounted_travel_s, c.travel_s AS travel_s, s.hero_damage AS hero_damage, s.teamfight_hero_damage AS teamfight_hero_damage, s.takedowns AS takedowns, s.kills AS kills,
                s.stunning_enemies AS stunning_enemies, s.rooting_enemies AS rooting_enemies, s.silencing_enemies AS silencing_enemies,
                s.score_deaths AS score_deaths, s.time_spent_dead AS time_spent_dead, s.escapes AS escapes, s.siege_damage AS siege_damage,
                s.structure_damage AS structure_damage, s.experience_contribution AS experience_contribution, s.merc_camp_captures AS merc_camp_captures,
                s.healing AS healing, s.self_healing AS self_healing, s.protection_allies AS protection_allies, s.clutch_heals AS clutch_heals,
                s.damage_taken AS damage_taken,
                c.length_s / 60 AS mins, act.cmds_per_min AS cmds_per_min,
                h.enemy_half_share AS enemy_half_share, h.real_points AS real_points, sp.team_distance AS team_distance,
                lan.open_points AS open_points, lan.lane_share AS lane_share, lan.camp_share AS camp_share, lan.away_share AS away_share,
                lan.main_lane_share AS main_lane_share, lan.lane_switches AS lane_switches, lan.solo_lane_share AS solo_lane_share, lan.lane_push AS lane_push,
                fpos.fights_measured AS fights_measured, fpos.fight_ahead AS fight_ahead, fpos.front_share AS front_share, fpos.back_share AS back_share,
                fpos.late_share AS late_share, fpos.front_deaths AS front_deaths,
                oarr.objective_lead_s AS objective_lead_s, oarr.objectives_reached AS objectives_reached, oarr.enemy_camps AS enemy_camps,
                oarr.contest_share AS contest_share
              FROM c
              LEFT JOIN s ON s.replay_id = c.replay_id AND s.blizz_id = c.blizz_id
              LEFT JOIN act ON act.replay_id = c.replay_id AND act.blizz_id = c.blizz_id
              LEFT JOIN half h ON h.replay_id = c.replay_id AND h.blizz_id = c.blizz_id
              LEFT JOIN spread sp ON sp.replay_id = c.replay_id AND sp.blizz_id = c.blizz_id
              LEFT JOIN lan ON lan.replay_id = c.replay_id AND lan.blizz_id = c.blizz_id
              LEFT JOIN fpos ON fpos.replay_id = c.replay_id AND fpos.blizz_id = c.blizz_id
              LEFT JOIN oarr ON oarr.replay_id = c.replay_id AND oarr.blizz_id = c.blizz_id
              WHERE c.length_s >= 300 AND c.game_type != 0
            ),
            metric_rows AS (
              SELECT replay_id, blizz_id, m.1 AS area, m.2 AS metric, m.3 AS value
              FROM g ARRAY JOIN [
                ('combat', 'hero_damage', hero_damage / mins),
                ('combat', 'teamfight_hero_damage', teamfight_hero_damage / mins),
                ('combat', 'takedowns', takedowns / mins),
                ('combat', 'kills', kills / mins),
                -- time_cc_enemy_heroes is never filled in; CC is the stun, root and silence seconds
                ('combat', 'cc_time', (ifNull(stunning_enemies, 0) + ifNull(rooting_enemies, 0) + ifNull(silencing_enemies, 0)) / mins),
                ('survival', 'deaths', score_deaths / mins),
                ('survival', 'time_dead', time_spent_dead / nullIf(length_s, 0)),
                ('survival', 'overstay', overstay / mins),
                ('survival', 'picked_alone', picked_alone / mins),
                ('survival', 'caught_first', caught_first / mins),
                ('survival', 'repeat_deaths', repeat_deaths / mins),
                ('survival', 'bush_deaths', if(bush_map, bush_deaths / mins, NULL)),
                ('survival', 'escapes', escapes / mins),
                ('teamfights', 'fight_presence', fights_present / nullIf(fights, 0)),
                ('teamfights', 'lost_fights_missed', lost_absent / nullIf(fights_lost, 0)),
                ('teamfights', 'costly_fights_missed', lost_absent_costly / nullIf(fights_lost, 0)),
                ('teamfights', 'tier_down_fights_taken', tier_down_present / nullIf(tier_down_fights, 0)),
                ('objectives', 'objective_presence', obj_present / nullIf(obj_events, 0)),
                ('objectives', 'camp_presence', camp_present / nullIf(camp_events, 0)),
                ('objectives', 'siege_damage', siege_damage / mins),
                ('objectives', 'structure_damage', structure_damage / mins),
                ('objectives', 'xp_contribution', experience_contribution / mins),
                ('objectives', 'camp_captures', merc_camp_captures / mins),
                ('positioning', 'enemy_half', if(real_points >= 20, enemy_half_share, NULL)),
                ('positioning', 'teammate_distance', team_distance),
                -- Laning (whole game), with at least 20 open real positions
                ('positioning', 'lane_time', if(open_points >= 20, lane_share, NULL)),
                ('positioning', 'camp_time', if(open_points >= 20, camp_share, NULL)),
                ('positioning', 'away_time', if(open_points >= 20, away_share, NULL)),
                ('positioning', 'main_lane', if(open_points >= 20, main_lane_share, NULL)),
                ('positioning', 'lane_switches', if(open_points >= 20, lane_switches * 10 / mins, NULL)),
                ('positioning', 'solo_laning', if(open_points >= 20, solo_lane_share, NULL)),
                ('positioning', 'lane_push', if(open_points >= 20, lane_push, NULL)),
                -- Teamfights, with at least 3 fights measured
                ('positioning', 'fight_ahead', if(fights_measured >= 3, fight_ahead, NULL)),
                ('positioning', 'fight_front', if(fights_measured >= 3, front_share, NULL)),
                ('positioning', 'fight_back', if(fights_measured >= 3, back_share, NULL)),
                ('positioning', 'fight_late', if(fights_measured >= 3, late_share, NULL)),
                ('positioning', 'front_deaths', ifNull(front_deaths, 0) * 10 / mins),
                ('positioning', 'objective_lead', if(objectives_reached >= 2, objective_lead_s, NULL)),
                ('positioning', 'camp_contest', if(enemy_camps >= 2, contest_share, NULL)),
                ('abilities', 'heroic_delay', toFloat64(heroic_delay_s)),
                ('abilities', 'commands', cmds_per_min),
                ('movement', 'unmounted_travel', if(mounts_used, unmounted_travel_s / nullIf(travel_s, 0), NULL)),
                ('support', 'healing', healing / mins),
                ('support', 'self_healing', self_healing / mins),
                ('support', 'protection', protection_allies / mins),
                ('support', 'clutch_heals', clutch_heals / mins),
                ('support', 'damage_taken', damage_taken / mins)
              ] AS m
              UNION ALL
              SELECT a.replay_id, a.blizz_id, 'abilities', concat('ability:', toString(a.abil_link)), a.casts / g.mins
              FROM abil a JOIN g ON g.replay_id = a.replay_id AND g.blizz_id = a.blizz_id
            )
            SELECT g.replay_id AS replay_id, g.blizz_id AS blizz_id, g.hero_id AS hero_id, g.team AS team, g.game_date AS game_date, g.game_type AS game_type,
              g.game_map AS game_map, g.win AS win, g.length_s AS length_s, l.area AS area, l.metric AS metric, toFloat64(l.value) AS value,
              b.added_at AS source_added_at
            FROM metric_rows l
            JOIN g ON g.replay_id = l.replay_id AND g.blizz_id = l.blizz_id
            JOIN b ON b.replay_id = l.replay_id
            WHERE l.value IS NOT NULL AND isFinite(l.value)
            SQL;
    }

    /** A nightly global table's SELECT (the rest of coaching.sql) */
    public static function globalSelect(string $table): string
    {
        $sql = match ($table) {
            'coaching_hero_camps' => self::heroCamps(),
            'coaching_signal_stats' => self::signalStats(),
            'performance_baseline' => self::baseline(),
            'performance_weights' => self::weights(),
            'win_model_features' => self::winModelFeatures(),
        };

        return strtr($sql, [
            '{season}' => self::SEASON,
            '{rules_v}' => (string) self::RULES_V,
            '{q20}' => self::levels(20),
            '{q100}' => self::levels(100),
        ]).self::SETTINGS;
    }

    // quantilesExact levels for 0, 1/n ... 1: n + 1 values, as BigQuery's APPROX_QUANTILES(value, n)
    private static function levels(int $n): string
    {
        return implode(', ', array_map(fn (int $i) => rtrim(rtrim(number_format($i / $n, 4, '.', ''), '0'), '.'), range(0, $n)));
    }

    // Camp duty: how often each hero is at its team's camp captures; the top third of heroes (200+ captures) count as strong campers
    private static function heroCamps(): string
    {
        return <<<'SQL'
            WITH by_hero AS (
              SELECT hero_id, sum(camp_present) / sum(camp_events) AS camp_rate, sum(camp_events) AS n
              FROM hp_deep.coaching_player_game WHERE {season}
              GROUP BY hero_id HAVING n >= 200
            )
            SELECT hero_id, camp_rate, ntile(3) OVER (ORDER BY camp_rate) = 3 AS strong FROM by_hero
            SQL;
    }

    // How much each signal matters: early-game effect (win rate with vs without the early behaviour, within games with
    // the same early death gap), habit consistency (each player's odd vs even games, 6+ games) and, for players with
    // 10+ games, correlation with win rate holding deaths per game fixed
    private static function signalStats(): string
    {
        $signal = fn (string $name, string $value, string $early) => "('$name', CAST($value AS Nullable(Float64)), CAST($early AS Nullable(UInt8)))";

        $signals = implode(",\n                ", [
            $signal('overstay', 'overstay', 'e_overstay > 0'),
            $signal('missed_lost_fight', 'lost_absent', 'e_lost_absent > 0'),
            $signal('missed_costly_fight', 'lost_absent_costly', 'NULL'),
            $signal('caught_first', 'caught_first', 'e_caught_first > 0'),
            $signal('picked_alone', 'picked_alone', 'e_picked_alone > 0'),
            $signal('fight_presence', 'fights_present / nullIf(fights, 0)', 'NULL'),
            $signal('tier_down_fights', 'tier_down_present', 'NULL'),
            $signal('objective_presence', 'obj_present / nullIf(obj_events, 0)', 'if(e_obj_events > 0, e_obj_present / e_obj_events < 0.5, NULL)'),
            $signal('heroic_delay', 'heroic_delay_s', 'NULL'),
            $signal('repeat_nemesis', 'repeat_deaths', 'NULL'),
            $signal('matchup_unadapted', 'matchups_unadapted', 'matchups_unadapted > 0'),
            $signal('unmounted_travel', 'if(mounts_used AND travel_s >= 30, unmounted_travel_s / nullIf(travel_s, 0), NULL)', 'NULL'),
            $signal('bush_deaths', 'if(bush_map, bush_deaths, NULL)', 'if(bush_map, e_bush_deaths > 0, NULL)'),
            // Camp presence against the hero's norm, only in games on strong camp heroes
            $signal('camp_duty', 'if(ifNull(hc.strong, 0) = 1 AND camp_events > 0, camp_present / camp_events - hc.camp_rate, NULL)', 'NULL'),
        ]);

        return <<<SQL
            WITH long_rows AS (
              SELECT g.replay_id AS replay_id, g.blizz_id AS blizz_id, g.win AS win, g.deaths AS deaths,
                ifNull(g.e_team_deaths, 0) - ifNull(g.e_enemy_deaths, 0) AS team_diff, sg.1 AS signal, sg.2 AS value, sg.3 AS early_flag
              FROM hp_deep.coaching_player_game g
              LEFT JOIN hp_deep.coaching_hero_camps hc ON hc.hero_id = g.hero_id
              ARRAY JOIN [
                $signals
              ] AS sg
              WHERE {season} AND sg.2 IS NOT NULL
            ),
            strata AS (
              SELECT signal, greatest(-4, least(4, team_diff)) AS s,
                avgIf(win, early_flag = 1) AS win_yes, countIf(early_flag = 1) AS n_yes,
                avgIf(win, early_flag = 0) AS win_no, countIf(early_flag = 0) AS n_no
              FROM long_rows WHERE early_flag IS NOT NULL GROUP BY signal, s
            ),
            early AS (
              SELECT signal, sum(n_yes * (win_yes - win_no)) / nullIf(sum(n_yes), 0) * 100 AS early_effect_pts, sum(n_yes) AS early_n
              FROM strata WHERE n_yes >= 50 AND n_no >= 50 GROUP BY signal
            ),
            numbered AS (
              SELECT *, row_number() OVER (PARTITION BY signal, blizz_id ORDER BY replay_id) AS k, count() OVER (PARTITION BY signal, blizz_id) AS games
              FROM long_rows
            ),
            halves AS (
              SELECT signal, blizz_id, avgIf(value, k % 2 = 1) AS odd_v, avgIf(value, k % 2 = 0) AS even_v
              FROM numbered WHERE games >= 6 GROUP BY signal, blizz_id
            ),
            consistency AS (SELECT signal, corr(odd_v, even_v) AS consistency_r, count() AS consistency_players FROM halves GROUP BY signal),
            players AS (
              SELECT signal, blizz_id, avg(value) AS v, avg(win) AS wr, avg(deaths) AS dpg FROM numbered WHERE games >= 10 GROUP BY signal, blizz_id
            ),
            partial AS (
              SELECT signal, count() AS players_10, corr(v, wr) AS r_win, corr(v, dpg) AS r_deaths, corr(wr, dpg) AS r_wd,
                (r_win - r_deaths * r_wd) / sqrt((1 - pow(r_deaths, 2)) * (1 - pow(r_wd, 2))) AS partial_raw,
                quantilesExact({q100})(v) AS percentiles
              FROM players GROUP BY signal
            ),
            counts AS (SELECT signal, count() AS player_games FROM long_rows GROUP BY signal)
            SELECT {rules_v} AS rules_v, now() AS computed_at, p.signal AS signal, lc.player_games AS player_games,
              e.early_effect_pts AS early_effect_pts, e.early_n AS early_n,
              if(isNaN(c.consistency_r), NULL, c.consistency_r) AS consistency_r, c.consistency_players AS consistency_players,
              p.players_10 AS players_10, if(isNaN(p.r_win), NULL, p.r_win) AS r_win, if(isNaN(p.partial_raw), NULL, p.partial_raw) AS partial_r,
              p.percentiles AS percentiles,
              multiIf(
                abs(ifNull(partial_r, 0)) >= 0.15 AND abs(ifNull(early_effect_pts, 0)) >= 3 AND ifNull(consistency_r, 0) >= 0.2, 'High',
                abs(ifNull(partial_r, 0)) >= 0.15 OR abs(ifNull(early_effect_pts, 0)) >= 3, 'Medium',
                'Low'
              ) AS confidence
            FROM partial p
            LEFT JOIN early e ON e.signal = p.signal
            LEFT JOIN consistency c ON c.signal = p.signal
            LEFT JOIN counts lc ON lc.signal = p.signal
            SQL;
    }

    // Match performance baselines: each metric for a hero, split by result, per map and across all maps (game_map NULL)
    // for when a map has too few games. q holds the 5% steps (21 values, q[1] lowest, q[11] median, q[21] highest).
    private static function baseline(): string
    {
        return <<<'SQL'
            SELECT now() AS computed_at, hero_id, CAST(game_map AS Nullable(UInt8)) AS game_map, win = 1 AS won, area, metric,
              count() AS games, quantilesExact({q20})(value) AS q
            FROM hp_deep.performance_metrics WHERE {season}
            GROUP BY hero_id, game_map, won, area, metric
            UNION ALL
            SELECT now(), hero_id, CAST(NULL AS Nullable(UInt8)), win = 1 AS won, area, metric, count(), quantilesExact({q20})(value)
            FROM hp_deep.performance_metrics WHERE {season}
            GROUP BY hero_id, won, area, metric
            SQL;
    }

    // How much each metric goes with winning on each hero: the correlation of the value with the result (sign: whether
    // more is better; size: a weight). NULL when the hero never varies on it.
    private static function weights(): string
    {
        return <<<'SQL'
            SELECT now() AS computed_at, hero_id, area, metric, count() AS games, countIf(win = 1) AS wins,
              if(isNaN(corr(value, toFloat64(win))), NULL, corr(value, toFloat64(win))) AS r_win
            FROM hp_deep.performance_metrics WHERE {season}
            GROUP BY hero_id, area, metric
            SQL;
    }

    // Win model training rows: Blue's side of the game state every minute from 2:00 to 30 s before the end, in the
    // features AnalyticsReplayAnnouncer.vue computes. Dead: in no life, counted for 15 s + 1.2 s a level to 10, then
    // 2.5 s a level, at most 75 s after dying (the team's level then). is_eval: the 1 in 5 games held out for accuracy.
    private static function winModelFeatures(): string
    {
        return <<<'SQL'
            WITH sg AS (
              SELECT replay_id, any(game_length) AS length_s, anyIf(team, winner = 1) AS winning_team
              FROM hp.games WHERE {season} AND replay_id IN (SELECT replay_id FROM hp_deep.games)
              GROUP BY replay_id HAVING countIf(winner = 1) > 0
            ),
            lv AS (
              SELECT replay_id, groupArrayIf((toInt32(t), toInt32(level)), team = 0) AS l0, groupArrayIf((toInt32(t), toInt32(level)), team = 1) AS l1
              FROM hp_deep.team_levels WHERE replay_id IN (SELECT replay_id FROM sg) GROUP BY replay_id
            ),
            xp AS (
              SELECT replay_id,
                anyIf(t, team = 0) AS t0, anyIf(arrayMap((a, b, c, d, e) -> toInt64(a) + b + c + d + e, minion_xp, creep_xp, structure_xp, hero_xp, trickle_xp), team = 0) AS x0,
                anyIf(t, team = 1) AS t1, anyIf(arrayMap((a, b, c, d, e) -> toInt64(a) + b + c + d + e, minion_xp, creep_xp, structure_xp, hero_xp, trickle_xp), team = 1) AS x1
              FROM hp.experience WHERE replay_id IN (SELECT replay_id FROM sg) GROUP BY replay_id
            ),
            bld AS (
              SELECT replay_id,
                groupArrayIf(toInt32(t), team = 0 AND type = 'TownTownHallL2') AS f0, groupArrayIf(toInt32(t), team = 1 AND type = 'TownTownHallL2') AS f1,
                groupArrayIf(toInt32(t), team = 0 AND type = 'TownTownHallL3') AS k0, groupArrayIf(toInt32(t), team = 1 AND type = 'TownTownHallL3') AS k1
              FROM hp_deep.objectives WHERE kind = 'building' AND replay_id IN (SELECT replay_id FROM sg) GROUP BY replay_id
            ),
            dth AS (
              SELECT d.replay_id AS replay_id, groupArray((toInt32(d.t), toInt32(d.victim_team),
                least(75, if(lvl <= 10, 15 + 1.2 * (lvl - 1), 25.8 + 2.5 * (lvl - 10))))) AS ds
              FROM (
                SELECT d.replay_id AS replay_id, d.t AS t, d.victim_team AS victim_team,
                  arrayMax(arrayMap(x -> x.2, arrayFilter(x -> x.1 <= toInt32(d.t), if(d.victim_team = 0, lv.l0, lv.l1)))) AS lvl_raw,
                  if(lvl_raw = 0, 1, lvl_raw) AS lvl
                FROM hp_deep.deaths d LEFT JOIN lv ON lv.replay_id = d.replay_id
                WHERE d.replay_id IN (SELECT replay_id FROM sg)
              ) d
              GROUP BY d.replay_id
            ),
            snaps AS (
              SELECT g.replay_id AS replay_id, g.winning_team AS winning_team, s AS t,
                if(empty(arrayFilter(x -> x.1 <= s, lv.l0)), 1, arrayMax(arrayMap(x -> x.2, arrayFilter(x -> x.1 <= s, lv.l0)))) AS lvl0,
                if(empty(arrayFilter(x -> x.1 <= s, lv.l1)), 1, arrayMax(arrayMap(x -> x.2, arrayFilter(x -> x.1 <= s, lv.l1)))) AS lvl1,
                if(arrayLastIndex(x -> x <= s, xp.t0) = 0, 0, xp.x0[arrayLastIndex(x -> x <= s, xp.t0)]) AS xp0,
                if(arrayLastIndex(x -> x <= s, xp.t1) = 0, 0, xp.x1[arrayLastIndex(x -> x <= s, xp.t1)]) AS xp1,
                arrayCount(x -> x <= s, bld.f0) AS forts_lost0, arrayCount(x -> x <= s, bld.f1) AS forts_lost1,
                arrayCount(x -> x <= s, bld.k0) AS keeps_lost0, arrayCount(x -> x <= s, bld.k1) AS keeps_lost1,
                arrayCount(x -> x.2 = 0 AND x.1 <= s AND s < x.1 + x.3, dth.ds) AS dead0, arrayCount(x -> x.2 = 1 AND x.1 <= s AND s < x.1 + x.3, dth.ds) AS dead1,
                arrayCount(x -> x.2 = 0 AND x.1 <= s, dth.ds) AS died0, arrayCount(x -> x.2 = 1 AND x.1 <= s, dth.ds) AS died1
              FROM sg g
              LEFT JOIN lv ON lv.replay_id = g.replay_id
              LEFT JOIN xp ON xp.replay_id = g.replay_id
              LEFT JOIN bld ON bld.replay_id = g.replay_id
              LEFT JOIN dth ON dth.replay_id = g.replay_id
              ARRAY JOIN range(120, toInt32(g.length_s) - 29, 60) AS s
            )
            SELECT replay_id, t,
              toFloat64(lvl0 - lvl1) AS level_diff,
              (lvl0 - lvl1) * least(t, 1800) / 600 AS level_diff_late,
              (xp0 - xp1) / 1000 AS xp_diff_k,
              toFloat64(forts_lost1) - forts_lost0 AS forts_diff,
              toFloat64(keeps_lost1) - keeps_lost0 AS keeps_diff,
              toFloat64(dead1) - dead0 AS dead_diff,
              (toFloat64(dead1) - dead0) * least(t, 1800) / 600 AS dead_diff_late,
              toFloat64(died1) - died0 AS takedown_diff,
              toUInt8(winning_team = 0) AS blue_won,
              toUInt8(replay_id % 5 = 0) AS is_eval
            FROM snaps
            SQL;
    }
}
