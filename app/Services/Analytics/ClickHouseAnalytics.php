<?php

namespace App\Services\Analytics;

use App\Support\AnalyticalDb;
use App\Support\DataSourceDebug;
use Carbon\Carbon;
use ClickHouseDB\Exception\DatabaseException;
use Illuminate\Support\Facades\Cache;

/**
 * Analytics out of ClickHouse: hp_deep (every season game's deep rows, the per-game coaching tables refreshed every
 * minute and the nightly global tables) with hp.games and hp.experience for what they already hold. "Global" is a sample
 * of the season's games with deep rows, replay_id % 100 below {sample}: every game until the season has more than
 * analytics.global_sample_games, then a share that keeps it near that many.
 *
 * Parameters are written into the SQL as {name}: numbers and number lists as they are, the rest quoted.
 */
class ClickHouseAnalytics implements AnalyticsSource
{
    // LEFT JOINs give NULL for a missing row, as in BigQuery; CTEs marked MATERIALIZED are computed once. Counts as JSON numbers, not strings
    private const SETTINGS = ['join_use_nulls' => 1, 'enable_materialized_cte' => 1, 'output_format_json_quote_64bit_integers' => 0];

    private const DEEP = 'replay_id IN (SELECT replay_id FROM hp_deep.games)';

    public function name(): string
    {
        return 'clickhouse';
    }

    /** The player's counted games: from from_replay on, and only these replay IDs when `only` is given */
    private static function mine(string $p = ''): string
    {
        return "{$p}blizz_id = {blizz} AND {$p}region = {region} AND {$p}game_date >= {cutover} AND {$p}replay_id >= {from_replay}
            AND (empty([{only}]) OR has([{only}], {$p}replay_id))";
    }

    /** The page filters; an empty list or hero 0 is all */
    private static function filters(string $p = '', string $hero = 'hero'): string
    {
        return "(empty([{game_types}]) OR has([{game_types}], {$p}game_type)) AND (empty([{maps}]) OR has([{maps}], {$p}game_map))
            AND ({hero} = 0 OR {$p}{$hero} = {hero})";
    }

    /**
     * Shared CTEs. `games`: the player's games under the filters. `pg`: "you", "usual" and "global" player-games in one
     * shape. With {replay} set (one game), "you" is that game and "usual" is your other games on the same hero, any map
     * or mode. {layer} picks the rows: 'mine' (you, usual), 'global' or 'all'.
     */
    private static function ctes(): string
    {
        $mine = self::mine();
        $filters = self::filters();
        $deep = self::DEEP;
        $columns = 'replay_id, blizz_id AS blizz, toInt32(team) AS team, toInt32(hero) AS hero_id, toBool(winner) AS winner, game_type, game_map,
                toInt32(game_length) AS length_s, game_version_id, stack_size';

        return <<<SQL
            WITH games AS MATERIALIZED (
              SELECT replay_id, toInt32(team) AS team, toInt32(hero) AS hero_id, toBool(winner) AS winner, game_map
              FROM hp.games
              WHERE {$mine} AND is_duplicate = 0 AND {$deep} AND {$filters} AND ({replay} = 0 OR replay_id = {replay})
            ),
            pg AS MATERIALIZED (
              SELECT 'you' AS who, {$columns}
              FROM hp.games WHERE {layer} != 'global' AND blizz_id = {blizz} AND region = {region} AND replay_id IN (SELECT replay_id FROM games)
              UNION ALL
              SELECT 'usual' AS who, {$columns}
              FROM hp.games WHERE {layer} != 'global' AND {replay} != 0 AND {$mine} AND is_duplicate = 0 AND {$deep}
                AND hero = {hero} AND replay_id != {replay}
              UNION ALL
              SELECT 'global' AS who, {$columns}
              FROM hp.games WHERE {layer} != 'mine' AND game_date >= {cutover} AND is_duplicate = 0 AND replay_id % 100 < {sample}
                AND {$deep} AND {$filters}
            )
            SQL;
    }

    // The deaths of pg's games
    private const DEATHS = <<<'SQL'
        dt AS MATERIALIZED (
          SELECT replay_id, game_map, toInt32(t) AS t_s, victim_blizz_id, toInt32(victim_hero) AS victim_hero_id, toInt32(victim_team) AS victim_team,
            killer_blizz_ids, arrayMap(k -> toInt32(k), killer_heroes) AS killer_hero_ids, CAST(x AS Nullable(Int32)) AS dx, CAST(y AS Nullable(Int32)) AS dy
          FROM hp_deep.deaths WHERE replay_id IN (SELECT replay_id FROM pg)
        )
        SQL;

    // Each team's level-ups in pg's games, one row per level-up, for the level at a moment (ASOF JOIN on t_s)
    private const LEVEL_UPS = <<<'SQL'
        tl AS MATERIALIZED (
          SELECT replay_id, toInt32(team) AS team, toInt32(t) AS t_s, toInt32(level) AS level
          FROM hp_deep.team_levels WHERE replay_id IN (SELECT replay_id FROM pg)
        )
        SQL;

    /**
     * pt: pg by team (one row per side of a game, w = its players), and lm: each team's level at every minute 0-40 (NULL
     * before its first level-up). Timelines work per team, then weigh by w, so each player-game still counts once.
     */
    private const TEAM_MINUTES = <<<'SQL'
        pt AS MATERIALIZED (
          SELECT who, replay_id, team, winner, length_s, count() AS w FROM pg GROUP BY who, replay_id, team, winner, length_s
        ),
        lm AS MATERIALIZED (
          SELECT replay_id, toInt32(team) AS team, arraySort(groupArray((toInt32(t), toInt32(level)))) AS ups,
            arrayMap(m -> if(arrayExists(u -> u.1 <= m * 60, ups), arrayMax(arrayMap(u -> if(u.1 <= m * 60, u.2, 0), ups)), NULL), range(0, 41)) AS by_min
          FROM hp_deep.team_levels WHERE replay_id IN (SELECT replay_id FROM pt) GROUP BY replay_id, team
        ),
        lead AS (
          SELECT pt.who AS who, pt.winner AS winner, pt.w AS w, pt.length_s AS length_s,
            arrayMap(i -> CAST(o.by_min[i] AS Nullable(Int32)) - CAST(e.by_min[i] AS Nullable(Int32)), range(1, 42)) AS diffs
          FROM pt
          LEFT JOIN lm o ON o.replay_id = pt.replay_id AND o.team = pt.team
          LEFT JOIN lm e ON e.replay_id = pt.replay_id AND e.team = 1 - pt.team
        )
        SQL;

    /** A weighted average over rows where $value is known, NULL when none are ($where narrows the rows) */
    private static function weighted(string $value, string $where = '1'): string
    {
        return "if(sumIf(w, ({$where}) AND {$value} IS NOT NULL) = 0, NULL, sumIf({$value} * w, ({$where}) AND {$value} IS NOT NULL) / sumIf(w, ({$where}) AND {$value} IS NOT NULL))";
    }

    /** Each team's biggest party per game, and how many of its players have no party size yet ($from: the games' replay IDs) */
    private static function teamStacks(string $from): string
    {
        return <<<SQL
            team_stacks AS MATERIALIZED (
              SELECT replay_id, toInt32(team) AS team, max(if(ifNull(stack_size, 0) <= 1, 1, stack_size)) AS max_party, countIf(stack_size IS NULL) AS unknown
              FROM hp.games WHERE replay_id IN ({$from})
              GROUP BY replay_id, team
            )
            SQL;
    }

    // Coaching rows with the hero's camp duty (coaching_hero_camps): strong camp heroes are joined when read
    private const CAMP_DUTY = 'if(ifNull(hc.strong, 0) = 1 AND c.camp_events > 0, c.camp_present / c.camp_events - hc.camp_rate, NULL)';

    private const CAMP_JOIN = 'LEFT JOIN hp_deep.coaching_hero_camps hc ON hc.hero_id = c.hero_id';

    private static function ratio(string $part, string $whole): string
    {
        return "if({$whole} = 0, NULL, {$part} / {$whole})";
    }

    public function queries(string $tab): array
    {
        $ctes = self::ctes();
        $deaths = self::DEATHS;
        $levels = self::LEVEL_UPS;
        $teamMinutes = self::TEAM_MINUTES;
        $phase = 'multiIf(t_s < 300, 0, t_s < 600, 1, t_s < 900, 2, t_s < 1200, 3, 4)';
        // Your deaths with each team's level at the time and whether it was nearer the enemy's base (each team's base:
        // where its heroes first appear, the same spot every game on a map)
        $deathContext = 'dvo AS (
              SELECT d.replay_id AS replay_id, d.victim_blizz_id AS victim_blizz_id, d.victim_team AS team, d.t_s AS t_s, d.dx AS x, d.dy AS y,
                d.game_map AS game_map, length(d.killer_blizz_ids) AS killers, o.level AS own_level
              FROM dt d ASOF LEFT JOIN tl o ON o.replay_id = d.replay_id AND o.team = d.victim_team AND d.t_s >= o.t_s
            ),
            dve AS (SELECT dvo.*, e.level AS enemy_level FROM dvo ASOF LEFT JOIN tl e ON e.replay_id = dvo.replay_id AND e.team = 1 - dvo.team AND dvo.t_s >= e.t_s),
            death_ctx AS (
              SELECT pg.who AS who, d.replay_id AS replay_id, d.t_s AS t_s, d.x AS x, d.y AS y, d.game_map AS game_map, d.killers AS killers,
                d.own_level AS own_level, d.enemy_level AS enemy_level,
                sqrt(pow(d.x - eb.x, 2) + pow(d.y - eb.y, 2)) < sqrt(pow(d.x - ob.x, 2) + pow(d.y - ob.y, 2)) AS eh
              FROM dve d
              JOIN pg ON pg.replay_id = d.replay_id AND pg.blizz = d.victim_blizz_id
              LEFT JOIN hp_deep.map_bases ob ON ob.game_map = d.game_map AND ob.team = d.team
              LEFT JOIN hp_deep.map_bases eb ON eb.game_map = d.game_map AND eb.team = 1 - d.team
            )';
        $coach = self::mine('c.').' AND '.self::filters('c.', 'hero_id').' AND ({replay} = 0 OR c.replay_id = {replay})';
        $campDuty = self::CAMP_DUTY;
        $campJoin = self::CAMP_JOIN;

        return match ($tab) {
            'deaths' => [
                'death_points' => "{$ctes}, {$deaths}, {$levels}, {$deathContext}
                    SELECT game_map, x, y, t_s, killers, CAST(eh AS Nullable(Bool)) AS enemy_half FROM death_ctx WHERE who = 'you' AND x IS NOT NULL LIMIT 20000",

                'death_timing' => "{$ctes}, {$deaths},
                    per_game AS (
                      SELECT pg.who AS who, pg.replay_id AS rid, pg.blizz AS b,
                        countIf(d.t_s < 300) AS n0, countIf(d.t_s >= 300 AND d.t_s < 600) AS n1, countIf(d.t_s >= 600 AND d.t_s < 900) AS n2,
                        countIf(d.t_s >= 900 AND d.t_s < 1200) AS n3, countIf(d.t_s >= 1200) AS n4, min(d.t_s) AS first_death
                      FROM pg LEFT JOIN dt d ON d.replay_id = pg.replay_id AND d.victim_blizz_id = pg.blizz
                      GROUP BY who, rid, b
                    )
                    SELECT who, count() AS games, avg(n0) AS p0, avg(n1) AS p1, avg(n2) AS p2, avg(n3) AS p3, avg(n4) AS p4,
                      avg(first_death) AS avg_first_death, countIf(first_death IS NULL) / count() AS deathless_share
                    FROM per_game GROUP BY who",

                'death_context' => "{$ctes}, {$deaths}, {$levels}, {$deathContext}
                    SELECT who, count() AS deaths,
                      countIf(killers = 0) AS no_hero_killer, countIf(killers BETWEEN 1 AND 2) AS ganked, countIf(killers >= 3) AS teamfight,
                      countIf(own_level < enemy_level) AS level_behind, countIf(own_level = enemy_level) AS level_even, countIf(own_level > enemy_level) AS level_ahead,
                      countIf(eh) AS enemy_half
                    FROM death_ctx GROUP BY who",

                'overextension' => "{$ctes}, {$deaths}, {$levels}, {$deathContext}
                    SELECT who, {$phase} AS phase, count() AS deaths, countIf(eh) AS enemy_half
                    FROM death_ctx GROUP BY who, phase ORDER BY who, phase",

                'nemesis_heroes' => "{$ctes}, {$deaths}
                    SELECT k AS hero_id, count() AS n
                    FROM dt d ARRAY JOIN d.killer_hero_ids AS k
                    WHERE d.replay_id IN (SELECT replay_id FROM games) AND d.victim_blizz_id = {blizz}
                    GROUP BY k ORDER BY n DESC LIMIT 15",

                'nemesis_players' => "{$ctes}, {$deaths}
                    SELECT k AS blizz_id, count() AS n
                    FROM dt d ARRAY JOIN d.killer_blizz_ids AS k
                    WHERE d.replay_id IN (SELECT replay_id FROM games) AND d.victim_blizz_id = {blizz}
                    GROUP BY k ORDER BY n DESC LIMIT 10",

                'victim_heroes' => "{$ctes}, {$deaths}
                    SELECT d.victim_hero_id AS hero_id, count() AS n
                    FROM dt d
                    WHERE d.replay_id IN (SELECT replay_id FROM games) AND has(d.killer_blizz_ids, {blizz})
                    GROUP BY hero_id ORDER BY n DESC LIMIT 15",

                'victim_players' => "{$ctes}, {$deaths}
                    SELECT d.victim_blizz_id AS blizz_id, count() AS n
                    FROM dt d
                    WHERE d.replay_id IN (SELECT replay_id FROM games) AND has(d.killer_blizz_ids, {blizz})
                    GROUP BY blizz_id ORDER BY n DESC LIMIT 10",
            ],

            'map' => [
                'heatmap' => "{$ctes}
                    SELECT game_map, team, est, cx AS x, cy AS y, n FROM (
                      SELECT h.game_map AS game_map, toInt32(h.team) AS team, toBool(pe = 1) AS est, intDiv(px, 4) * 4 AS cx, intDiv(py, 4) * 4 AS cy, count() AS n
                      FROM hp_deep.hero_positions h ARRAY JOIN h.x AS px, h.y AS py, h.est AS pe
                      WHERE h.replay_id IN (SELECT replay_id FROM games) AND h.blizz_id = {blizz} AND pe != 2
                      GROUP BY 1, 2, 3, 4, 5
                    )",

                // Your games on each map, for the tab's stats when one map is picked
                'map_games' => "{$ctes}
                    SELECT game_map, count() AS games FROM games GROUP BY game_map",
            ],

            'timelines' => [
                'level_lead' => "{$ctes}, {$teamMinutes}
                    SELECT who, m AS minute, ".self::weighted('d').' AS lead, '.self::weighted('d', 'winner').' AS lead_won,
                      '.self::weighted('d', 'NOT winner').' AS lead_lost, sum(w) AS games
                    FROM lead ARRAY JOIN diffs AS d, range(0, 41) AS m
                    WHERE m * 60 <= length_s
                    GROUP BY who, m ORDER BY who, m',

                'comebacks' => "{$ctes}, {$teamMinutes}
                    SELECT who, c AS minute, multiIf(d < 0, 'behind', d > 0, 'ahead', 'even') AS state, sum(w) AS games, sum(if(winner, w, 0)) / sum(w) AS win_rate
                    FROM (SELECT who, winner, w, c, diffs[c + 1] AS d FROM lead ARRAY JOIN [10, 15, 20] AS c WHERE c * 60 <= length_s)
                    GROUP BY who, minute, state ORDER BY who, minute, state",

                'tier_windows' => "{$ctes},
                    reach AS (
                      SELECT replay_id, toInt32(team) AS team, min(if(level >= 10, toInt32(t), NULL)) AS l10, min(if(level >= 20, toInt32(t), NULL)) AS l20
                      FROM hp_deep.team_levels WHERE replay_id IN (SELECT replay_id FROM pg) GROUP BY replay_id, team
                    ),
                    per_game AS (
                      SELECT pg.who AS who, pg.winner AS winner, o.l10 AS own10, e.l10 AS enemy10, o.l20 AS own20, e.l20 AS enemy20, pg.length_s AS length_s
                      FROM pg
                      LEFT JOIN reach o ON o.replay_id = pg.replay_id AND o.team = pg.team
                      LEFT JOIN reach e ON e.replay_id = pg.replay_id AND e.team = 1 - pg.team
                    )
                    SELECT who, count() AS games,
                      countIf(own10 < ifNull(enemy10, length_s + 1)) AS first_to_10, avg(if(own10 < ifNull(enemy10, length_s + 1), if(winner, 1, 0), NULL)) AS win_rate_first_to_10,
                      countIf(own20 < ifNull(enemy20, length_s + 1)) AS first_to_20, avg(if(own20 < ifNull(enemy20, length_s + 1), if(winner, 1, 0), NULL)) AS win_rate_first_to_20,
                      avg(if(own10 IS NOT NULL, least(ifNull(enemy10, length_s), length_s) - own10, NULL)) AS avg_seconds_ahead_10,
                      avg(if(own20 IS NOT NULL, least(ifNull(enemy20, length_s), length_s) - own20, NULL)) AS avg_seconds_ahead_20
                    FROM per_game GROUP BY who",

                'objective_timing' => "{$ctes},
                    ob AS (
                      SELECT replay_id, kind, CAST(team AS Nullable(Int32)) AS oteam, toInt32(t) AS t_s
                      FROM hp_deep.objectives WHERE replay_id IN (SELECT replay_id FROM pg) AND kind IN ('objective', 'camp', 'town')
                    ),
                    per_game AS (
                      SELECT pg.who AS who, pg.winner AS winner,
                        min(if(o.kind = 'objective' AND o.oteam = pg.team, o.t_s, NULL)) AS own_objective,
                        min(if(o.kind = 'objective' AND o.oteam != pg.team, o.t_s, NULL)) AS enemy_objective,
                        min(if(o.kind = 'camp' AND o.oteam = pg.team, o.t_s, NULL)) AS own_camp,
                        min(if(o.kind = 'camp' AND o.oteam != pg.team, o.t_s, NULL)) AS enemy_camp,
                        min(if(o.kind = 'town' AND o.oteam != pg.team, o.t_s, NULL)) AS own_first_fort,
                        min(if(o.kind = 'town' AND o.oteam = pg.team, o.t_s, NULL)) AS enemy_first_fort
                      FROM pg LEFT JOIN ob o ON o.replay_id = pg.replay_id
                      GROUP BY who, pg.replay_id, pg.blizz, pg.team, winner
                    )
                    SELECT who, count() AS games,
                      avg(own_objective) AS avg_first_objective, avg(own_camp) AS avg_first_camp, avg(own_first_fort) AS avg_first_fort,
                      avg(if(own_objective < ifNull(enemy_objective, 99999), if(winner, 1, 0), NULL)) AS win_rate_first_objective,
                      avg(if(own_camp < ifNull(enemy_camp, 99999), if(winner, 1, 0), NULL)) AS win_rate_first_camp,
                      avg(if(own_first_fort < ifNull(enemy_first_fort, 99999), if(winner, 1, 0), NULL)) AS win_rate_first_fort
                    FROM per_game GROUP BY who",

                // Each team's XP at the end of the game, by source (hp.experience)
                'xp_sources' => "{$ctes},
                    xp AS (
                      SELECT replay_id, toInt32(team) AS team, minion_xp[-1] AS xm, creep_xp[-1] AS xc, structure_xp[-1] AS xs, hero_xp[-1] AS xh, trickle_xp[-1] AS xt
                      FROM hp.experience WHERE replay_id IN (SELECT replay_id FROM pg) AND length(t) > 0
                    )
                    SELECT pg.who AS who, pg.winner AS winner, count() AS games,
                      avg(f.xm) AS minion, avg(f.xc) AS creep, avg(f.xs) AS structure, avg(f.xh) AS hero, avg(f.xt) AS trickle
                    FROM pg JOIN xp f ON f.replay_id = pg.replay_id AND f.team = pg.team
                    GROUP BY who, winner",

                'takedowns' => "{$ctes}, {$deaths},
                    per_game AS (
                      SELECT pg.who AS who, count(d.replay_id) AS ed,
                        countIf(has(d.killer_blizz_ids, pg.blizz)) AS participated,
                        countIf(length(d.killer_blizz_ids) = 1 AND d.killer_blizz_ids[1] = pg.blizz) AS solo
                      FROM pg LEFT JOIN dt d ON d.replay_id = pg.replay_id AND d.victim_team = 1 - pg.team
                      GROUP BY who, pg.replay_id, pg.blizz
                    )
                    SELECT who, count() AS games, avg(ed) AS enemy_deaths, avg(participated) AS takedowns,
                      ".self::ratio('sum(participated)', 'sum(ed)').' AS participation, avg(solo) AS solo_kills
                    FROM per_game GROUP BY who',

                'takedown_phases' => "{$ctes}, {$deaths},
                    td AS (
                      SELECT pg.who AS who, d.t_s AS t_s, has(d.killer_blizz_ids, pg.blizz) AS participated
                      FROM pg JOIN dt d ON d.replay_id = pg.replay_id AND d.victim_team = 1 - pg.team
                    )
                    SELECT who, {$phase} AS phase, count() AS enemy_deaths, countIf(participated) AS takedowns
                    FROM td GROUP BY who, phase ORDER BY who, phase",
            ],

            'activity' => [
                'apm' => "{$ctes},
                    per_minute AS (
                      SELECT replay_id, blizz_id, c, n - 1 AS minute
                      FROM hp_deep.activity ARRAY JOIN cmds_per_min AS c, arrayEnumerate(cmds_per_min) AS n
                      WHERE replay_id IN (SELECT replay_id FROM pg) AND n <= 40
                    )
                    SELECT pg.who AS who, a.minute AS minute, avg(a.c) AS commands, count() AS games
                    FROM pg JOIN per_minute a ON a.replay_id = pg.replay_id AND a.blizz_id = pg.blizz
                    GROUP BY who, minute ORDER BY who, minute",

                'talent_timing' => "{$ctes},
                    tt AS (
                      SELECT replay_id, blizz_id, talent_times AS times
                      FROM hp.games
                      WHERE replay_id IN (SELECT replay_id FROM pg)
                    )
                    SELECT who, n - 1 AS tier, avg(sec) AS avg_seconds, count() AS picks
                    FROM (SELECT pg.who AS who, tt.times AS times FROM pg JOIN tt ON tt.replay_id = pg.replay_id AND tt.blizz_id = pg.blizz)
                    ARRAY JOIN times AS sec, arrayEnumerate(times) AS n
                    GROUP BY who, tier ORDER BY who, tier",

                // The player's run: their heroes only. The global run covers every hero, and the service keeps the player's
                'hero_games' => "{$ctes}
                    SELECT who, hero_id, count() AS games
                    FROM pg WHERE {layer} = 'global' OR hero_id IN (SELECT hero_id FROM games)
                    GROUP BY who, hero_id",

                'ability_usage' => "{$ctes},
                    used AS (
                      -- Some abilities send two command indexes per press; the busiest one stands for the ability
                      SELECT pg.who AS who, pg.hero_id AS hero_id, pg.replay_id AS rid, pg.blizz AS b, u.abil_link AS abil_link, pg.game_version_id AS gv,
                        argMax(u.uses, u.uses) AS top_uses, argMax(u.casts, u.uses) AS top_casts, min(toInt32(u.first_use)) AS first_use
                      FROM pg
                      JOIN (SELECT replay_id, blizz_id, abil_link, uses, casts, first_use FROM hp_deep.ability_usage WHERE replay_id IN (SELECT replay_id FROM pg)) u
                        ON u.replay_id = pg.replay_id AND u.blizz_id = pg.blizz
                      WHERE {layer} = 'global' OR pg.hero_id IN (SELECT hero_id FROM games)
                      GROUP BY who, hero_id, rid, b, abil_link, gv
                    )
                    SELECT who, hero_id, CAST(v.build AS Nullable(Int64)) AS build, abil_link, sum(games_used) AS games_used, sum(uses) AS uses,
                      sum(casts) AS casts, sum(casts_games) AS casts_games, sum(first_use_total) / sum(games_used) AS avg_first_use
                    FROM (
                      SELECT who, hero_id, gv, abil_link, count() AS games_used, sum(top_uses) AS uses, sum(top_casts) AS casts,
                        count() AS casts_games, sum(first_use) AS first_use_total
                      FROM used GROUP BY who, hero_id, gv, abil_link
                    ) a
                    LEFT JOIN hp_deep.game_versions v ON v.id = a.gv
                    GROUP BY who, hero_id, build, abil_link",
            ],

            // Per-game coaching tables (refreshed every minute) and the nightly coaching_signal_stats
            'coaching' => [
                'signals' => 'SELECT signal, rules_v, toString(computed_at) AS computed_at, player_games, early_effect_pts, early_n, consistency_r, players_10,
                    r_win, partial_r, percentiles, confidence FROM hp_deep.coaching_signal_stats',

                // Games coaching hasn't picked up yet: the per-game tables take each game within a minute or two
                'not_yet' => 'SELECT count() AS games FROM hp.games p
                    WHERE '.self::mine('p.').' AND p.is_duplicate = 0 AND p.'.self::DEEP.' AND '.self::filters('p.').'
                      AND ({replay} = 0 OR p.replay_id = {replay})
                      AND p.replay_id NOT IN (SELECT replay_id FROM hp_deep.coaching_player_game WHERE blizz_id = {blizz} AND region = {region})',

                'mine' => "SELECT count() AS games, sum(c.win) AS wins,
                    sum(c.fights) AS fights, sum(c.fights_present) AS fights_present, sum(c.lost_absent) AS lost_absent,
                    sum(c.lost_absent_costly) AS lost_absent_costly, sum(c.deaths) AS deaths, sum(c.picked_alone) AS picked_alone,
                    sum(c.caught_first) AS caught_first, sum(c.overstay) AS overstay, sum(c.tier_down_present) AS tier_down_present,
                    sum(c.tier_down_lost) AS tier_down_lost, sum(c.obj_events) AS obj_events, sum(c.obj_present) AS obj_present,
                    avg(c.heroic_delay_s) AS heroic_delay, countIf(c.heroic_pick_s IS NOT NULL) AS heroic_games,
                    sum(c.repeat_deaths) AS repeat_deaths, sum(c.matchups_unadapted) AS matchups_unadapted,
                    avg({$campDuty}) AS camp_duty,
                    countIf(ifNull(hc.strong, 0) = 1 AND c.camp_events > 0) AS camp_games,
                    sum(if(c.bush_map, c.bush_deaths, 0)) AS bush_deaths, countIf(c.bush_map) AS bush_games,
                    ".self::ratio('sum(if(c.mounts_used AND c.travel_s >= 30, c.unmounted_travel_s, 0))', 'sum(if(c.mounts_used AND c.travel_s >= 30, c.travel_s, 0))')." AS unmounted_share,
                    countIf(c.mounts_used AND c.travel_s >= 30) AS travel_games
                    FROM hp_deep.coaching_player_game c {$campJoin}
                    WHERE {$coach}",

                // Your games one by one, newest first, for \"Are you improving?\" (last few vs earlier games).
                // One game: that game first, then your other games on the hero (any map or mode) as your usual
                'recent' => "SELECT c.replay_id AS replay_id, formatDateTime(c.game_date, '%Y-%m-%dT%H:%i:%S') AS game_date, c.win AS win, c.hero_id AS hero_id,
                      c.game_map AS game_map, c.overstay AS overstay, c.lost_absent AS lost_absent, c.lost_absent_costly AS lost_absent_costly,
                      ".self::ratio('c.obj_present', 'c.obj_events').' AS objective_presence,
                      c.tier_down_present AS tier_down_present, c.caught_first AS caught_first, c.picked_alone AS picked_alone,
                      '.self::ratio('c.fights_present', 'c.fights').' AS fight_presence,
                      c.heroic_delay_s AS heroic_delay_s, if(c.mounts_used AND c.travel_s >= 30, '.self::ratio('c.unmounted_travel_s', 'c.travel_s')." , NULL) AS unmounted_travel,
                      {$campDuty} AS camp_duty,
                      c.repeat_deaths AS repeat_deaths, c.matchups_unadapted AS matchups_unadapted, if(c.bush_map, c.bush_deaths, NULL) AS bush_deaths
                    FROM hp_deep.coaching_player_game c {$campJoin}
                    WHERE ".self::mine('c.').'
                      AND ({replay} != 0 AND c.hero_id = {hero} OR {replay} = 0 AND '.self::filters('c.', 'hero_id').')
                    ORDER BY c.replay_id = {replay} DESC, c.game_date DESC LIMIT 200',

                // Every game under the same filters as "You": per-game values, and players with 5+ games
                'compare' => "WITH g AS (
                      SELECT c.blizz_id AS blizz_id, c.overstay AS overstay, c.lost_absent AS lost_absent, c.lost_absent_costly AS lost_absent_costly,
                        c.obj_present AS obj_present, c.obj_events AS obj_events, c.tier_down_present AS tier_down_present, c.caught_first AS caught_first,
                        c.picked_alone AS picked_alone, c.fights_present AS fights_present, c.fights AS fights, c.heroic_delay_s AS heroic_delay_s,
                        c.mounts_used AS mounts_used, c.travel_s AS travel_s, c.unmounted_travel_s AS unmounted_travel_s, {$campDuty} AS duty,
                        c.repeat_deaths AS repeat_deaths, c.matchups_unadapted AS matchups_unadapted, c.bush_map AS bush_map, c.bush_deaths AS bush_deaths
                      FROM hp_deep.coaching_player_game c {$campJoin}
                      WHERE c.game_date >= {cutover} AND c.replay_id % 100 < {sample} AND ".self::filters('c.', 'hero_id').'
                    ),
                    long AS (
                      SELECT blizz_id, s.1 AS signal, s.2 AS value FROM g ARRAY JOIN [
                        tuple(\'overstay\', CAST(overstay AS Nullable(Float64))),
                        tuple(\'missed_lost_fight\', CAST(lost_absent AS Nullable(Float64))),
                        tuple(\'missed_costly_fight\', CAST(lost_absent_costly AS Nullable(Float64))),
                        tuple(\'objective_presence\', CAST('.self::ratio('obj_present', 'obj_events').' AS Nullable(Float64))),
                        tuple(\'tier_down_fights\', CAST(tier_down_present AS Nullable(Float64))),
                        tuple(\'caught_first\', CAST(caught_first AS Nullable(Float64))),
                        tuple(\'picked_alone\', CAST(picked_alone AS Nullable(Float64))),
                        tuple(\'fight_presence\', CAST('.self::ratio('fights_present', 'fights').' AS Nullable(Float64))),
                        tuple(\'heroic_delay\', CAST(heroic_delay_s AS Nullable(Float64))),
                        tuple(\'unmounted_travel\', CAST(if(mounts_used AND travel_s >= 30, '.self::ratio('unmounted_travel_s', 'travel_s').', NULL) AS Nullable(Float64))),
                        tuple(\'camp_duty\', CAST(duty AS Nullable(Float64))),
                        tuple(\'repeat_nemesis\', CAST(repeat_deaths AS Nullable(Float64))),
                        tuple(\'matchup_unadapted\', CAST(matchups_unadapted AS Nullable(Float64))),
                        tuple(\'bush_deaths\', CAST(if(bush_map, bush_deaths, NULL) AS Nullable(Float64)))
                      ] AS s
                      WHERE s.2 IS NOT NULL
                    ),
                    per_game AS (SELECT signal, quantilesExact('.self::levels().')(assumeNotNull(value)) AS game_percentiles, count() AS game_n FROM long GROUP BY signal),
                    per_player AS (
                      SELECT signal, quantilesExact('.self::levels().')(v) AS player_percentiles, count() AS players
                      FROM (SELECT signal, blizz_id, avg(assumeNotNull(value)) AS v FROM long GROUP BY signal, blizz_id HAVING count() >= 5)
                      GROUP BY signal
                    )
                    SELECT signal, game_percentiles, game_n, player_percentiles, ifNull(players, 0) AS players
                    FROM per_game LEFT JOIN per_player USING (signal)',

                'events' => 'WITH '.self::events('e.blizz_id = {blizz} AND e.region = {region}').'
                    SELECT e.kind AS kind, e.replay_id AS replay_id, e.t_s AS t_s, e.detail AS detail, e.hero_id AS hero_id, e.ref_hero_id AS ref_hero_id,
                      e.game_map AS game_map, formatDateTime(e.game_date, \'%Y-%m-%dT%H:%i:%S\') AS game_date
                    FROM ev e
                    JOIN (SELECT replay_id, game_type FROM hp_deep.coaching_player_game WHERE blizz_id = {blizz} AND region = {region}) g ON g.replay_id = e.replay_id
                    WHERE '.self::mine('e.').'
                      AND (empty([{game_types}]) OR has([{game_types}], g.game_type))
                      AND (empty([{maps}]) OR has([{maps}], e.game_map))
                      AND ({hero} = 0 OR e.hero_id = {hero})
                      AND ({replay} = 0 OR e.replay_id = {replay})
                    ORDER BY e.kind, e.game_date DESC, e.t_s
                    LIMIT 10 BY e.kind',

                // Every flagged moment in your most recent game under the filters, for the last-game breakdown
                'last_events' => 'WITH last AS (
                      SELECT c.replay_id AS replay_id FROM hp_deep.coaching_player_game c
                      WHERE '.$coach.'
                      ORDER BY c.game_date DESC LIMIT 1
                    ),
                    '.self::events('e.replay_id IN (SELECT replay_id FROM last)').'
                    SELECT e.kind AS kind, e.replay_id AS replay_id, e.t_s AS t_s, e.detail AS detail, e.hero_id AS hero_id, e.ref_hero_id AS ref_hero_id
                    FROM ev e
                    WHERE e.blizz_id = {blizz} AND e.region = {region}
                    ORDER BY e.t_s',
            ],

            // Party size from hp.games (stack_size: 0 or 1 = solo, else 2-5). A team's stack is its biggest party; games
            // with any player still unknown are left out.
            'stacks' => [
                'party_size' => "{$ctes}, ".self::teamStacks('SELECT replay_id FROM pg').'
                    SELECT pg.who AS who, if(ifNull(pg.stack_size, 0) <= 1, 1, pg.stack_size) AS party, count() AS games, avg(if(pg.winner, 1, 0)) AS win_rate
                    FROM pg
                    JOIN team_stacks own ON own.replay_id = pg.replay_id AND own.team = pg.team AND own.unknown = 0
                    GROUP BY 1, 2 ORDER BY 1, 2',

                'enemy_stack' => "{$ctes}, ".self::teamStacks('SELECT replay_id FROM pg').'
                    SELECT pg.who AS who, en.max_party AS enemy_party, count() AS games, avg(if(pg.winner, 1, 0)) AS win_rate
                    FROM pg
                    JOIN team_stacks own ON own.replay_id = pg.replay_id AND own.team = pg.team AND own.unknown = 0
                    JOIN team_stacks en ON en.replay_id = pg.replay_id AND en.team = 1 - pg.team AND en.unknown = 0
                    GROUP BY 1, 2 ORDER BY 1, 2',

                'advantage' => "{$ctes}, ".self::teamStacks('SELECT replay_id FROM pg').'
                    SELECT pg.who AS who, greatest(-3, least(3, toInt32(en.max_party) - toInt32(own.max_party))) AS diff, count() AS games, avg(if(pg.winner, 1, 0)) AS win_rate
                    FROM pg
                    JOIN team_stacks own ON own.replay_id = pg.replay_id AND own.team = pg.team AND own.unknown = 0
                    JOIN team_stacks en ON en.replay_id = pg.replay_id AND en.team = 1 - pg.team AND en.unknown = 0
                    GROUP BY 1, 2 ORDER BY 1, 2',

                // Teams that faced a bigger enemy stack of 3+: how the teams that won played compared with the teams that
                // lost, from the coaching rows (team averages per player)
                'beat_stacks' => 'WITH '.self::teamStacks('SELECT replay_id FROM hp_deep.coaching_player_game WHERE game_date >= {cutover} AND replay_id % 100 < {sample}').',
                    teams AS (
                      SELECT c.replay_id AS rid, c.team AS t, any(c.win) AS won,
                        avg(c.overstay) AS a_overstay, avg(c.picked_alone) AS a_picked_alone, avg(c.caught_first) AS a_caught_first,
                        avg(c.lost_absent) AS a_lost_absent, avg('.self::ratio('c.fights_present', 'c.fights').') AS a_fight_presence,
                        avg('.self::ratio('c.obj_present', 'c.obj_events').') AS a_objective_presence, avg(c.camp_present) AS a_camps,
                        avg(c.tier_down_present) AS a_tier_down_fights, avg(c.deaths) AS a_deaths, avg(c.bush_deaths) AS a_bush_deaths,
                        avg(if(c.mounts_used AND c.travel_s >= 30, '.self::ratio('c.unmounted_travel_s', 'c.travel_s').', NULL)) AS a_unmounted_travel
                      FROM hp_deep.coaching_player_game c
                      JOIN team_stacks own ON own.replay_id = c.replay_id AND own.team = c.team AND own.unknown = 0
                      JOIN team_stacks en ON en.replay_id = c.replay_id AND en.team = 1 - c.team AND en.unknown = 0
                      WHERE c.game_date >= {cutover} AND c.replay_id % 100 < {sample} AND en.max_party >= 3 AND en.max_party > own.max_party
                        AND (empty([{game_types}]) OR has([{game_types}], c.game_type))
                        AND (empty([{maps}]) OR has([{maps}], c.game_map))
                      GROUP BY rid, t
                    )
                    SELECT won AS win, count() AS teams, avg(a_overstay) AS overstay, avg(a_picked_alone) AS picked_alone, avg(a_caught_first) AS caught_first,
                      avg(a_lost_absent) AS lost_absent, avg(a_fight_presence) AS fight_presence, avg(a_objective_presence) AS objective_presence,
                      avg(a_camps) AS camps, avg(a_tier_down_fights) AS tier_down_fights, avg(a_deaths) AS deaths, avg(a_bush_deaths) AS bush_deaths,
                      avg(a_unmounted_travel) AS unmounted_travel
                    FROM teams GROUP BY won',

                // Your own play in games against a bigger enemy stack of 3+, compared with your other games
                'mine_vs_stacks' => 'WITH '.self::teamStacks('SELECT replay_id FROM hp_deep.coaching_player_game WHERE blizz_id = {blizz} AND region = {region}').'
                    SELECT toBool(en.max_party >= 3 AND en.max_party > own.max_party) AS facing_stack, count() AS games, avg(c.win) AS win_rate,
                      avg(c.overstay) AS overstay, avg(c.picked_alone) AS picked_alone, avg(c.caught_first) AS caught_first,
                      avg(c.lost_absent) AS lost_absent, avg('.self::ratio('c.fights_present', 'c.fights').') AS fight_presence,
                      avg('.self::ratio('c.obj_present', 'c.obj_events').') AS objective_presence, avg(c.camp_present) AS camps,
                      avg(c.tier_down_present) AS tier_down_fights, avg(c.deaths) AS deaths, avg(c.bush_deaths) AS bush_deaths,
                      avg(if(c.mounts_used AND c.travel_s >= 30, '.self::ratio('c.unmounted_travel_s', 'c.travel_s').', NULL)) AS unmounted_travel
                    FROM hp_deep.coaching_player_game c
                    JOIN team_stacks own ON own.replay_id = c.replay_id AND own.team = c.team AND own.unknown = 0
                    JOIN team_stacks en ON en.replay_id = c.replay_id AND en.team = 1 - c.team AND en.unknown = 0
                    WHERE '.self::mine('c.').'
                      AND (empty([{game_types}]) OR has([{game_types}], c.game_type))
                      AND (empty([{maps}]) OR has([{maps}], c.game_map))
                      AND ({hero} = 0 OR c.hero_id = {hero})
                    GROUP BY 1',
            ],

            // Per-game positioning tables, refreshed every minute
            'positioning' => [
                // Lane use per phase ('early', 'mid', 'late', 'all'), over each game's open time (not in a fight or at base)
                'laning' => "{$ctes}
                    SELECT pg.who AS who, l.phase AS phase, count() AS games,
                      avg(l.lane_share) AS lane_share, avg(l.camp_share) AS camp_share, avg(l.away_share) AS away_share,
                      avg(l.main_lane_share) AS main_lane_share, avg(l.solo_lane_share) AS solo_lane_share,
                      avg(l.lane_push) AS lane_push, avg(l.enemy_side_share) AS enemy_side_share,
                      avg(".self::ratio('l.lane_switches * 600', 'pg.length_s').') AS switches_10
                    FROM pg
                    JOIN (SELECT * FROM hp_deep.positioning_laning WHERE replay_id IN (SELECT replay_id FROM pg)) l
                      ON l.replay_id = pg.replay_id AND l.blizz_id = pg.blizz
                    WHERE l.open_points >= 10
                    GROUP BY 1, 2',

                // Which lane each game was mostly spent in
                'main_lanes' => "{$ctes}
                    SELECT pg.who AS who, ml.lane_name AS lane_name, count() AS games
                    FROM pg
                    JOIN (SELECT replay_id, blizz_id, main_lane, open_points FROM hp_deep.positioning_laning
                      WHERE replay_id IN (SELECT replay_id FROM pg) AND phase = 'all') l
                      ON l.replay_id = pg.replay_id AND l.blizz_id = pg.blizz
                    JOIN (SELECT DISTINCT game_map, lane, lane_name FROM hp_deep.map_lanes) ml ON ml.game_map = pg.game_map AND ml.lane = l.main_lane
                    WHERE l.open_points >= 20
                    GROUP BY 1, 2",

                'fights' => "{$ctes}
                    SELECT pg.who AS who, count() AS games, sum(f.fights_measured) AS fights,
                      avg(f.fight_ahead) AS fight_ahead, avg(f.front_share) AS front_share, avg(f.back_share) AS back_share,
                      avg(f.late_share) AS late_share, ".self::ratio('sum(ifNull(f.front_deaths, 0)) * 600', 'sum(pg.length_s)').' AS front_deaths_10
                    FROM pg
                    JOIN (SELECT * FROM hp_deep.positioning_fights WHERE replay_id IN (SELECT replay_id FROM pg)) f
                      ON f.replay_id = pg.replay_id AND f.blizz_id = pg.blizz
                    WHERE f.fights_measured >= 3
                    GROUP BY 1',

                // Arrival and contesting, with coaching's presence at your team's camps and structure kills
                'objectives' => "{$ctes}
                    SELECT pg.who AS who, count() AS games,
                      avg(if(o.objectives_reached >= 2, o.objective_lead_s, NULL)) AS objective_lead,
                      avg(if(o.enemy_camps >= 2, o.contest_share, NULL)) AS contest_share,
                      avg(".self::ratio('c.obj_present', 'c.obj_events').') AS objective_presence,
                      avg('.self::ratio('c.camp_present', 'c.camp_events').') AS camp_presence
                    FROM pg
                    JOIN (SELECT replay_id, blizz_id, obj_present, obj_events, camp_present, camp_events FROM hp_deep.coaching_player_game
                      WHERE replay_id IN (SELECT replay_id FROM pg)) c ON c.replay_id = pg.replay_id AND c.blizz_id = pg.blizz
                    LEFT JOIN (SELECT * FROM hp_deep.positioning_objectives WHERE replay_id IN (SELECT replay_id FROM pg)) o
                      ON o.replay_id = pg.replay_id AND o.blizz_id = pg.blizz
                    GROUP BY 1',

                // With one hero picked: which way each measure goes with winning on that hero (nightly)
                'weights' => "SELECT metric, games, r_win FROM hp_deep.performance_weights
                    WHERE {hero} != 0 AND hero_id = {hero} AND area = 'positioning'",
            ],

            // Per-game boss_takes and objective_presence, refreshed every minute
            'objectives' => [
                // Where you were at each boss take, yours and theirs, and how those games went
                'takes' => "{$ctes}
                    SELECT pg.who AS who, CAST(b.own AS Nullable(Bool)) AS own, b.status AS status, count() AS takes, uniqExact(pg.replay_id) AS games,
                      avg(if(pg.winner, 1, 0)) AS win_rate
                    FROM pg JOIN (SELECT replay_id, blizz_id, own, status FROM hp_deep.boss_takes WHERE replay_id IN (SELECT replay_id FROM pg)) b
                      ON b.replay_id = pg.replay_id AND b.blizz_id = pg.blizz
                    GROUP BY 1, 2, 3",

                // Games by who took the first boss and when (3-minute steps), and how they went
                'first_boss' => "{$ctes}
                    SELECT pg.who AS who, CAST(b.own AS Nullable(Bool)) AS own, intDiv(b.t_s, 180) * 3 AS minute, count() AS games, avg(if(pg.winner, 1, 0)) AS win_rate
                    FROM pg JOIN (SELECT replay_id, blizz_id, own, t_s FROM hp_deep.boss_takes WHERE replay_id IN (SELECT replay_id FROM pg) AND take_n = 1) b
                      ON b.replay_id = pg.replay_id AND b.blizz_id = pg.blizz
                    GROUP BY 1, 2, 3",

                // Bosses per game, yours and theirs
                'per_game' => "{$ctes},
                    counted AS (
                      SELECT pg.who AS who, pg.replay_id AS rid, pg.winner AS winner, countIf(b.own = 1) AS ot, countIf(b.own = 0) AS et
                      FROM pg LEFT JOIN (SELECT replay_id, blizz_id, own FROM hp_deep.boss_takes WHERE replay_id IN (SELECT replay_id FROM pg)) b
                        ON b.replay_id = pg.replay_id AND b.blizz_id = pg.blizz
                      WHERE pg.game_map IN (SELECT game_map FROM hp_deep.map_camps)
                      GROUP BY who, rid, winner
                    )
                    SELECT who, count() AS games, avg(ot) AS own_takes, avg(et) AS enemy_takes,
                      avg(if(ot > et, if(winner, 1, 0), NULL)) AS win_more_bosses,
                      avg(if(ot < et, if(winner, 1, 0), NULL)) AS win_fewer_bosses
                    FROM counted GROUP BY who",

                // Map objectives: attack = either team can take it, defend = the enemy's pushing objective, escort = your team's
                'presence' => "{$ctes}
                    SELECT pg.who AS who, o.side AS side, o.name AS name, count() AS objectives, avg(o.present) AS present_share,
                      avg(if(o.present = 1, if(pg.winner, 1, 0), NULL)) AS win_present, avg(if(o.present = 0, if(pg.winner, 1, 0), NULL)) AS win_absent
                    FROM pg JOIN (SELECT replay_id, blizz_id, side, name, present FROM hp_deep.objective_presence WHERE replay_id IN (SELECT replay_id FROM pg)) o
                      ON o.replay_id = pg.replay_id AND o.blizz_id = pg.blizz
                    GROUP BY 1, 2, 3",
            ],

            'sessions' => [
                // Every game, so sessions aren't split by games the filters hide; in_filter marks the ones the stats use.
                // How you played in each comes from the coaching rows (null until the game is in them)
                'games' => "SELECT p.replay_id AS replay_id, formatDateTime(p.game_date, '%Y-%m-%dT%H:%i:%S') AS game_date, toInt32(p.game_length) AS length_s,
                      p.game_map AS game_map, toInt32(p.hero) AS hero_id, toBool(p.winner) AS winner,
                      toBool(".self::filters('p.').') AS in_filter,
                      c.deaths AS deaths, c.overstay AS overstay, c.caught_first AS caught_first, '.self::ratio('c.fights_present', 'c.fights').' AS fight_presence,
                      '.self::ratio('c.obj_present', 'c.obj_events').' AS objective_presence, '.self::ratio('p.time_spent_dead', 'p.game_length').' AS time_dead
                    FROM hp.games p
                    LEFT JOIN (SELECT replay_id, deaths, overstay, caught_first, fights_present, fights, obj_present, obj_events
                      FROM hp_deep.coaching_player_game WHERE blizz_id = {blizz} AND region = {region}) c ON c.replay_id = p.replay_id
                    WHERE '.self::mine('p.').' AND p.is_duplicate = 0 AND p.'.self::DEEP.'
                    ORDER BY p.game_date',

                'disconnects' => "{$ctes},
                    leaves AS (
                      -- A leave in the last 30 s is the end of the game, not a disconnect
                      SELECT DISTINCT dc.replay_id AS replay_id, toInt32(p.team) AS team, dc.blizz_id AS blizz_id
                      FROM hp_deep.disconnects dc
                      JOIN (SELECT replay_id, blizz_id, team, game_length FROM hp.games WHERE replay_id IN (SELECT replay_id FROM games)) p
                        ON p.replay_id = dc.replay_id AND p.blizz_id = dc.blizz_id
                      WHERE dc.replay_id IN (SELECT replay_id FROM games) AND dc.kind = 'leave' AND toInt32(dc.t) < toInt32(p.game_length) - 30
                    ),
                    per_game AS (
                      SELECT g.winner AS winner,
                        (g.replay_id, toUInt32({blizz})) IN (SELECT replay_id, blizz_id FROM leaves) AS you_dc,
                        (g.replay_id, g.team) IN (SELECT replay_id, team FROM leaves WHERE blizz_id != {blizz}) AS mate_dc,
                        (g.replay_id, 1 - g.team) IN (SELECT replay_id, team FROM leaves) AS enemy_dc
                      FROM games g
                    )
                    SELECT count() AS games,
                      countIf(you_dc) AS you_dc_games, avg(if(you_dc, if(winner, 1, 0), NULL)) AS win_rate_you_dc,
                      countIf(mate_dc) AS mate_dc_games, avg(if(mate_dc, if(winner, 1, 0), NULL)) AS win_rate_mate_dc,
                      countIf(enemy_dc) AS enemy_dc_games, avg(if(enemy_dc, if(winner, 1, 0), NULL)) AS win_rate_enemy_dc,
                      avg(if(NOT you_dc AND NOT mate_dc AND NOT enemy_dc, if(winner, 1, 0), NULL)) AS win_rate_no_dc
                    FROM per_game",
            ],
        };
    }

    /**
     * ev: coaching_events matching $where, plus skipped_camp: a missed camp on a hero coaching_hero_camps marks strong
     * (worked out when read, so it follows the nightly list of strong campers)
     */
    private static function events(string $where): string
    {
        return "ev AS (
              SELECT replay_id, blizz_id, region, hero_id, game_date, game_map, kind, t_s, detail, ref_hero_id FROM hp_deep.coaching_events e WHERE {$where}
              UNION ALL
              SELECT e.replay_id, e.blizz_id, e.region, e.hero_id, e.game_date, e.game_map, 'skipped_camp', e.t_s,
                'On a strong camp hero, not there when your team took a camp', CAST(NULL AS Nullable(Int32))
              FROM hp_deep.coaching_events e JOIN hp_deep.coaching_hero_camps hc ON hc.hero_id = e.hero_id AND hc.strong = 1
              WHERE {$where} AND e.kind = 'missed_objective' AND e.detail = 'Not there when your team took a camp'
            )";
    }

    /** 0, 0.01 ... 1: 101 percentiles, as BigQuery's APPROX_QUANTILES(x, 100) */
    private static function levels(): string
    {
        return implode(', ', array_map(fn ($i) => $i === 100 ? '1' : sprintf('%.2f', $i / 100), range(0, 100)));
    }

    public function abilityTimeline(): string
    {
        return self::ctes().', '.self::DEATHS.",
            hero_pg AS (
              SELECT pg.who AS who, pg.replay_id AS replay_id, pg.blizz AS blizz, pg.length_s AS length_s, toInt64(ifNull(gv.build, 0)) AS build
              FROM pg LEFT JOIN hp_deep.game_versions gv ON gv.id = pg.game_version_id
              WHERE pg.hero_id = {ability_hero}
            ),
            mapped AS (
              -- Only games on a mapped build: links move between patches
              SELECT * FROM hero_pg WHERE build IN ({builds})
            ),
            per_game AS (
              -- Some abilities send two command indexes per press; the busiest one stands for the ability
              SELECT h.who AS who, h.replay_id AS rid, argMax(u.presses_per_min, u.uses) AS presses, argMax(u.casts_per_min, u.uses) AS casts
              FROM mapped h
              JOIN (SELECT replay_id, blizz_id, abil_link, uses, presses_per_min, casts_per_min FROM hp_deep.ability_usage
                WHERE replay_id IN (SELECT replay_id FROM mapped)) u ON u.replay_id = h.replay_id AND u.blizz_id = h.blizz
              WHERE has([{keys}], concat(toString(h.build), ':', toString(u.abil_link)))
              GROUP BY who, rid
            ),
            ability_minutes AS (
              SELECT who, i - 1 AS minute, sum(presses[i]) AS presses, sum(casts[i]) AS casts
              FROM per_game ARRAY JOIN arrayEnumerate(presses) AS i
              GROUP BY who, minute
            ),
            alive AS (
              SELECT who, minute, count() AS games
              FROM mapped ARRAY JOIN range(0, 40) AS minute
              WHERE minute * 60 < length_s
              GROUP BY who, minute
            ),
            death_minutes AS (
              SELECT h.who AS who, intDiv(d.t_s, 60) AS minute, count() AS n
              FROM mapped h JOIN dt d ON d.replay_id = h.replay_id AND d.victim_blizz_id = h.blizz
              GROUP BY who, minute
            ),
            takedown_minutes AS (
              SELECT h.who AS who, intDiv(d.t_s, 60) AS minute, count() AS n
              FROM mapped h JOIN dt d ON d.replay_id = h.replay_id
              WHERE has(d.killer_blizz_ids, h.blizz)
              GROUP BY who, minute
            )
            SELECT a.who AS who, a.minute AS minute, a.games AS games,
              ifNull(u.presses, 0) / a.games AS presses, u.casts / a.games AS casts,
              ifNull(dd.n, 0) / a.games AS deaths, ifNull(td.n, 0) / a.games AS takedowns
            FROM alive a
            LEFT JOIN ability_minutes u ON u.who = a.who AND u.minute = a.minute
            LEFT JOIN death_minutes dd ON dd.who = a.who AND dd.minute = a.minute
            LEFT JOIN takedown_minutes td ON td.who = a.who AND td.minute = a.minute
            ORDER BY a.who, a.minute";
    }

    public function layout(): string
    {
        return <<<'SQL'
            SELECT game_map, kind, type, team, ax AS x, ay AS y, seen FROM (
              SELECT game_map, kind, type, team, toInt64(round(avg(x))) AS ax, toInt64(round(avg(y))) AS ay, count() AS seen
              FROM hp_deep.objectives
              WHERE game_date >= {cutover} AND kind IN ('town', 'building', 'camp') AND x IS NOT NULL
              GROUP BY game_map, kind, type, team, intDiv(x, 3), intDiv(y, 3)
              HAVING seen >= 3
            )
            SQL;
    }

    public function coachingVersion(): string
    {
        return 'SELECT toString(max(computed_at)) AS computed_at FROM hp_deep.coaching_signal_stats';
    }

    public function coachingReplays(): string
    {
        return 'SELECT DISTINCT replay_id FROM hp_deep.coaching_player_game WHERE blizz_id = {blizz} AND region = {region} AND game_date >= {cutover}';
    }

    public function winModel(): string
    {
        return 'SELECT games, accuracy, weights FROM hp_deep.win_model_info ORDER BY trained_at DESC LIMIT 1';
    }

    public function performance(): array
    {
        return [
            'metrics' => 'SELECT blizz_id, hero_id, win, area, metric, value FROM hp_deep.performance_metrics WHERE replay_id = {replay}',
            'baseline' => 'SELECT hero_id, game_map, won, metric, games, q, toString(computed_at) AS computed_at
                FROM hp_deep.performance_baseline
                WHERE hero_id IN ({heroes}) AND (game_map = {map} OR game_map IS NULL)',
            'weights' => 'SELECT hero_id, metric, games, r_win FROM hp_deep.performance_weights WHERE hero_id IN ({heroes})',
        ];
    }

    public function baselineVersion(): string
    {
        return 'SELECT toString(max(computed_at)) AS computed_at FROM hp_deep.performance_baseline';
    }

    /** The player's games with deep rows and how many of them coaching has, so the cache follows both */
    public function playerVersion(int $blizzId, int $region): string
    {
        $cutover = Carbon::parse(config('analytics.cutover'))->toDateTimeString();
        $row = AnalyticalDb::rows("SELECT
                (SELECT count() FROM hp.games WHERE blizz_id = $blizzId AND region = $region AND game_date >= '$cutover' AND is_duplicate = 0
                  AND ".self::DEEP.") AS deep,
                (SELECT count() FROM hp_deep.coaching_player_game WHERE blizz_id = $blizzId AND region = $region) AS coached")->first();

        return $row->deep.'-'.$row->coached;
    }

    /**
     * The global sample as a percent of the season's games (replay_id % 100 below it): every game up to
     * analytics.global_sample_games, then the share that keeps the sample near that many. Rechecked hourly.
     */
    public function sample(): int
    {
        return Cache::remember('analytics:clickhouse_sample', now()->addHour(), function () {
            $cutover = Carbon::parse(config('analytics.cutover'))->toDateTimeString();
            $games = (int) AnalyticalDb::rows("SELECT count() AS n FROM hp_deep.games FINAL WHERE game_date >= '$cutover'")->first()?->n;

            return max(1, min(100, (int) ceil(100 * (int) config('analytics.global_sample_games') / max(1, $games))));
        });
    }

    public function run(array $queries, array $params): array
    {
        $values = [];
        foreach ($params as $name => $value) {
            $values['{'.$name.'}'] = self::literal($name, $value);
        }
        $values += [
            '{from_replay}' => '0', '{only}' => '', '{replay}' => '0', '{hero}' => '0', '{game_types}' => '', '{maps}' => '',
            '{blizz}' => '0', '{region}' => '0', '{layer}' => "'all'", '{sample}' => '100',
        ];

        DataSourceDebug::analyticalDbQueried();
        $client = AnalyticalDb::client();
        $results = [];
        $left = $queries;
        for ($try = 1; $left !== []; $try++) {
            if ($try > 1) {
                AnalyticalDb::waitForSlot();
            }

            $statements = [];
            foreach ($left as $name => $sql) {
                $statements[$name] = $client->selectAsync(strtr($sql, $values), [], null, null, self::SETTINGS);
            }
            $client->executeAsync();

            foreach ($statements as $name => $statement) {
                try {
                    $results[$name] = $statement->rows();
                    unset($left[$name]);
                } catch (DatabaseException $e) {
                    // Refused ones stay in $left for the next try
                    if (! AnalyticalDb::shouldRetry($e, $try)) {
                        throw $e;
                    }
                }
            }
        }

        // In the order asked for, whichever try answered
        return array_replace(array_intersect_key($queries, $results), $results);
    }

    /** A parameter as SQL: numbers and lists of numbers as they are, the cutover and dates as DateTime, strings quoted */
    private static function literal(string $name, mixed $value): string
    {
        if (in_array($name, ['cutover', 'game_date'], true)) {
            return "toDateTime('".Carbon::parse((string) $value)->toDateTimeString()."')";
        }
        if (is_array($value)) {
            return implode(', ', array_map(fn ($v) => is_int($v) ? (string) $v : "'".addslashes((string) $v)."'", $value));
        }
        if (is_int($value) || is_float($value)) {
            return (string) $value;
        }
        if (is_bool($value)) {
            return $value ? '1' : '0';
        }

        return "'".addslashes((string) $value)."'";
    }
}
