<?php

namespace App\Services\Analytics;

/**
 * Where the Analytics pages read from (config analytics.source): BigQuery's deep_analytics dataset or ClickHouse's hp_deep.
 * Each gives the same queries by name with the same columns; AnalyticsQueryService runs and caches them.
 *
 * Parameters every query may use: blizz, region, game_types, maps, hero, replay, cutover, layer ('mine', 'global' or
 * 'all'), sample (see sample()), from_replay (the oldest of the player's games counted; 0 = all)
 * and only (replay IDs the player's games are limited to; empty = all). ClickHouse reads the last two; BigQuery has
 * only the games someone processed, so it doesn't need them.
 */
interface AnalyticsSource
{
    public function name(): string;

    /** @return array<string, string> a tab's queries by name */
    public function queries(string $tab): array;

    public function abilityTimeline(): string;

    public function layout(): string;

    /** One row, computed_at: when the nightly coaching tables were last rebuilt */
    public function coachingVersion(): string;

    /** replay_id of the player's games in the coaching tables */
    public function coachingReplays(): string;

    /** One row: games, accuracy, weights [{feature, weight}] */
    public function winModel(): string;

    /** @return array{metrics: string, baseline: string, weights: string} one game's metrics and the baselines and weights for its heroes */
    public function performance(): array;

    /** One row, computed_at: when the performance baselines were last rebuilt */
    public function baselineVersion(): string;

    /** Changes whenever the player's rows change, for the cache keys */
    public function playerVersion(int $blizzId, int $region): string;

    /** The global sample's size, the `sample` parameter: per mille of games on BigQuery, percent on ClickHouse */
    public function sample(): int;

    /**
     * Runs the queries at once and returns each one's rows.
     *
     * @param  array<string, string>  $queries
     * @param  array<string, mixed>  $params
     * @return array<string, array<int, array<string, mixed>>>
     */
    public function run(array $queries, array $params): array;
}
