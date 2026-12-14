<?php

namespace App\Services;

use App\Models\AbilityLink;
use App\Models\Battletag;
use App\Services\Analytics\AnalyticsSource;
use App\Services\Analytics\BigQueryAnalytics;
use App\Services\Analytics\ClickHouseAnalytics;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Reads analytics for one player from the source config analytics.source names (ClickHouse, or BigQuery until it's
 * retired). Every view compares "you" (the player's games under the page filters) with "global" (each player-game in the
 * global sample under the same filters), so global stats are never skewed toward the people who use the tool.
 *
 * A tab's queries run twice: once for the player ("you", "usual"), cached per player, tab and filter set and keyed on
 * the source's player version, so it refreshes exactly when new games land; and once for "global", cached per tab and
 * filter set for every player, refreshed daily.
 */
class AnalyticsQueryService
{
    // Emote wheel commands: they say nothing about how a game was played
    private const COSMETIC_ABILITIES = ['LootSpray', 'LootYellVoiceLine', 'Taunt'];

    // Queries with no global rows, skipped in the global run
    private const MINE_ONLY = [
        'death_points', 'nemesis_heroes', 'nemesis_players', 'victim_heroes', 'victim_players',
        'heatmap', 'map_games',
        'not_yet', 'mine', 'recent', 'events', 'last_events',
        'mine_vs_stacks', 'games', 'disconnects',
    ];

    // Queries with only global rows, skipped in the player's run
    public const GLOBAL_ONLY = ['signals', 'compare', 'beat_stacks', 'weights'];

    public const TABS = ['deaths', 'map', 'positioning', 'objectives', 'timelines', 'activity', 'sessions', 'coaching', 'stacks'];

    private ?AnalyticsSource $source = null;

    /** The source config analytics.source names */
    public function source(): AnalyticsSource
    {
        return $this->source ??= app(config('analytics.source') === 'bigquery' ? BigQueryAnalytics::class : ClickHouseAnalytics::class);
    }

    /** This service on another source (analytics:parity) */
    public function usingSource(AnalyticsSource $source): static
    {
        $copy = clone $this;
        $copy->source = $source;

        return $copy;
    }

    /**
     * @param  array{game_types: array<int>, maps: array<int>, hero: int, replay?: int}  $filters
     * @param  int  $fromReplay  The oldest of the player's games counted (the free cap), 0 for all
     * @return array<string, mixed>
     */
    public function tab(string $tab, int $blizzId, int $region, array $filters, int $fromReplay = 0): array
    {
        $source = $this->source();
        $sample = $source->sample();
        // Coaching tables are rebuilt nightly; refresh whenever they change
        $nightly = in_array($tab, ['coaching', 'sessions', 'positioning', 'objectives'], true) ? ':'.$this->coachingVersion() : '';
        // A tab's own version, raised when its data gains a field (map: map_games), so its old caches rebuild
        $shape = ['map' => '.2'][$tab] ?? '';
        $version = $source->name().':v'.config('analytics.latest_extract_v').'.15:'.$tab.$shape;
        $queries = $source->queries($tab);

        $global = $this->globalRows($version, $queries, $filters, $sample, $nightly);

        $key = 'analytics:tab:'.$version.':'.$region.':'.$blizzId.':'.$source->playerVersion($blizzId, $region).':'.$fromReplay.':'.$sample.$nightly.':'.md5(json_encode($filters));
        $mine = Cache::remember($key, now()->addDays(7), function () use ($tab, $queries, $blizzId, $region, $filters, $sample, $fromReplay) {
            $rows = $this->run(array_diff_key($queries, array_flip(self::GLOBAL_ONLY)), $this->playerParams($blizzId, $region, $filters, $sample, $fromReplay) + ['layer' => 'mine']);

            if ($tab === 'deaths') {
                $rows['nemesis_players'] = $this->withBattletags($rows['nemesis_players'], $region);
                $rows['victim_players'] = $this->withBattletags($rows['victim_players'], $region);
            }

            return $rows;
        });

        // Global rows first, so queries ordered by who keep their order
        $data = [];
        foreach (array_keys($queries) as $name) {
            $data[$name] = array_merge($global[$name] ?? [], $mine[$name] ?? []);
        }

        if ($tab === 'deaths' || $tab === 'map') {
            $data['layout'] = $this->layout();
        }

        if ($tab === 'activity') {
            // The global run covers every hero; keep the ones the player played
            $heroes = array_flip(array_map(fn ($row) => (int) $row['hero_id'], array_filter($mine['hero_games'], fn ($row) => $row['who'] === 'you')));
            $played = fn ($row) => $row['who'] !== 'global' || isset($heroes[(int) $row['hero_id']]);
            $data['hero_games'] = array_values(array_filter($data['hero_games'], $played));
            $data['ability_usage'] = $this->namedAbilities(array_values(array_filter($data['ability_usage'], $played)), $data['hero_games']);
        }

        return $data;
    }

    /**
     * The player's run's parameters
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    private function playerParams(int $blizzId, int $region, array $filters, int $sample, int $fromReplay): array
    {
        return [
            'blizz' => $blizzId,
            'region' => $region,
            'game_types' => array_values($filters['game_types']),
            'maps' => array_values($filters['maps']),
            'hero' => $filters['hero'],
            'cutover' => config('analytics.cutover'),
            'sample' => $sample,
            'replay' => $filters['replay'] ?? 0,
            'from_replay' => $fromReplay,
            'only' => array_values($filters['only'] ?? []),
        ];
    }

    /**
     * A tab's global rows under the filters, the same for every player. Refreshed daily as the sample grows, and with
     * the nightly tables for the tabs that read them.
     *
     * @param  array<string, string>  $queries
     * @param  array<string, mixed>  $filters
     * @return array<string, array<int, array<string, mixed>>>
     */
    private function globalRows(string $version, array $queries, array $filters, int $sample, string $nightly): array
    {
        $queries = array_diff_key($queries, array_flip(self::MINE_ONLY));
        if ($queries === []) {
            return [];
        }

        $shared = [
            'game_types' => array_values($filters['game_types']),
            'maps' => array_values($filters['maps']),
            'hero' => $filters['hero'],
        ];
        $key = 'analytics:tab-global:'.$version.':'.$sample.$nightly.':'.md5(json_encode($shared));

        return Cache::remember($key, now()->addDay(), fn () => $this->run($queries, $shared + [
            'blizz' => 0,
            'region' => 0,
            'cutover' => config('analytics.cutover'),
            'sample' => $sample,
            'replay' => 0,
            'layer' => 'global',
        ]));
    }

    /**
     * The tab's player rows alone, uncached (analytics:parity). The player's run reads no global rows, so no sample
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, array<int, array<string, mixed>>>
     */
    public function playerRows(string $tab, int $blizzId, int $region, array $filters): array
    {
        $queries = array_diff_key($this->source()->queries($tab), array_flip(self::GLOBAL_ONLY));

        return $this->run($queries, $this->playerParams($blizzId, $region, $filters, 0, 0) + ['layer' => 'mine']);
    }

    /** @return array<string, array<int, array<string, mixed>>> */
    public function run(array $queries, array $params): array
    {
        return $this->source()->run($queries, $params);
    }

    /** When the coaching tables were last rebuilt, checked every 10 minutes. */
    private function coachingVersion(): string
    {
        return Cache::remember('analytics:coaching_version:'.$this->source()->name(), now()->addMinutes(10), function () {
            $rows = $this->run(['v' => $this->source()->coachingVersion()], []);

            return (string) ($rows['v'][0]['computed_at'] ?? 'none');
        });
    }

    /**
     * The player's games the coaching tables have, by replay ID. On ClickHouse a game joins them within a minute or two of
     * its deep rows; on BigQuery, after the nightly run. Cached until the player's games or the tables change.
     *
     * @return array<int, true>
     */
    public function coachingReplays(int $blizzId, int $region): array
    {
        $source = $this->source();
        $key = 'analytics:coaching_replays:'.$source->name().':'.$region.':'.$blizzId.':'.$source->playerVersion($blizzId, $region).':'.$this->coachingVersion();

        return Cache::remember($key, now()->addDays(2), function () use ($blizzId, $region) {
            $rows = $this->run(['ids' => $this->source()->coachingReplays()], [
                'blizz' => $blizzId,
                'region' => $region,
                'cutover' => config('analytics.cutover'),
            ]);

            return array_fill_keys(array_map(fn ($row) => (int) $row['replay_id'], $rows['ids'] ?? []), true);
        });
    }

    /**
     * The replay viewer's win model, retrained nightly: intercept, weights by feature, games trained on and held-out
     * accuracy. Null if it can't be read, and the viewer falls back to its built-in weights.
     *
     * @return array{intercept: float, weights: array<string, float>, games: int, accuracy: float}|null
     */
    public function winModel(): ?array
    {
        return Cache::remember('analytics:win_model:'.$this->source()->name(), now()->addMinutes(10), function () {
            try {
                $rows = $this->run(['m' => $this->source()->winModel()], []);
            } catch (\Throwable $e) {
                Log::warning('Analytics: could not read the win model', ['error' => $e->getMessage()]);

                return null;
            }
            $row = $rows['m'][0] ?? null;
            if (! $row) {
                return null;
            }

            $weights = [];
            foreach ($row['weights'] as $w) {
                $weights[$w['feature']] = (float) $w['weight'];
            }
            $intercept = $weights['__INTERCEPT__'] ?? null;
            unset($weights['__INTERCEPT__']);
            if ($intercept === null) {
                return null;
            }

            return ['intercept' => $intercept, 'weights' => $weights, 'games' => (int) $row['games'], 'accuracy' => (float) $row['accuracy']];
        });
    }

    /**
     * One ability's presses and casts per game minute (you vs global, same hero), with your deaths and takedowns per
     * minute to lay over it. Averages divide by the games still running at that minute.
     *
     * @param  array{game_types: array<int>, maps: array<int>, hero: int}  $filters
     * @return array<int, array<string, mixed>>
     */
    public function abilityTimeline(int $blizzId, int $region, array $filters, int $heroId, string $abilityId, int $fromReplay = 0): array
    {
        $links = AbilityLink::where('ability_id', $abilityId)
            ->where(fn ($q) => $q->where('hero_id', $heroId)->orWhereNull('hero_id'))
            ->get(['build', 'abil_link']);
        if ($links->isEmpty()) {
            return [];
        }

        $source = $this->source();
        $sample = $source->sample();
        $key = 'analytics:ability:'.$source->name().':v'.config('analytics.latest_extract_v').'.4:'.$region.':'.$blizzId.':'.$source->playerVersion($blizzId, $region).':'.$fromReplay.':'.$sample.':'.$heroId.':'.$abilityId.':'.md5(json_encode($filters));

        return Cache::remember($key, now()->addDays(7), function () use ($blizzId, $region, $filters, $heroId, $links, $sample, $fromReplay, $source) {
            return $this->run(['timeline' => $source->abilityTimeline()], $this->playerParams($blizzId, $region, $filters, $sample, $fromReplay) + [
                'layer' => 'all',
                'ability_hero' => $heroId,
                'builds' => $links->pluck('build')->unique()->map(fn ($b) => (int) $b)->values()->all(),
                'keys' => $links->map(fn ($link) => $link->build.':'.$link->abil_link)->values()->all(),
            ])['timeline'];
        });
    }

    /**
     * Each map's structures and camps at their in-game coordinates, for drawing a schematic under the map views. The
     * same for everyone, so cached on its own.
     *
     * @return array<int, array<string, mixed>>
     */
    public function layout(): array
    {
        return Cache::remember('analytics:layout:'.$this->source()->name(), now()->addDay(), function () {
            return $this->run(['layout' => $this->source()->layout()], ['cutover' => config('analytics.cutover')])['layout'];
        });
    }

    /**
     * Turns per-build ability link counts into named abilities via ability_links. A game
     * uses the mapping of its own build, or the newest mapped build before it (links rarely
     * move between patches). Links with no name (move orders, internal helpers) are dropped.
     *
     * @param  array<int, array<string, mixed>>  $rows
     * @param  array<int, array<string, mixed>>  $heroGames
     * @return array<int, array<string, mixed>>
     */
    private function namedAbilities(array $rows, array $heroGames): array
    {
        $builds = AbilityLink::query()->distinct()->orderBy('build')->pluck('build')->all();
        if ($builds === [] || $rows === []) {
            return [];
        }

        $mappedBuild = fn (?int $build) => $this->mappedBuild($builds, $build);

        $needed = array_unique(array_map(fn ($row) => $mappedBuild($row['build'] === null ? null : (int) $row['build']), $rows));
        $links = AbilityLink::whereIn('build', $needed)
            ->whereNotNull('name')
            ->get(['build', 'abil_link', 'ability_id', 'hero_id', 'slot', 'name', 'icon', 'confidence', 'hdp_link_id'])
            ->keyBy(fn ($link) => $link->build.':'.$link->abil_link);

        $games = [];
        foreach ($heroGames as $row) {
            $games[$row['who'].':'.$row['hero_id']] = (int) $row['games'];
        }

        $named = [];
        foreach ($rows as $row) {
            $link = $links[$mappedBuild($row['build'] === null ? null : (int) $row['build']).':'.$row['abil_link']] ?? null;
            if (! $link || in_array($link->ability_id, self::COSMETIC_ABILITIES, true)) {
                continue;
            }

            $key = $row['who'].':'.$row['hero_id'].':'.$link->ability_id;
            $entry = $named[$key] ?? [
                'who' => $row['who'],
                'hero_id' => (int) $row['hero_id'],
                'ability_id' => $link->ability_id,
                'name' => $link->name,
                // The hero data ability it is, for its name in other languages (LocalizedGameStrings)
                'hdp_link_id' => $link->hdp_link_id,
                'slot' => $link->slot,
                'icon' => $link->icon,
                'confidence' => $link->confidence,
                'generic' => $link->hero_id === null,
                'games' => $games[$row['who'].':'.$row['hero_id']] ?? 0,
                'games_used' => 0,
                'uses' => 0,
                'casts' => 0,
                'casts_games' => 0,
                'first_use_total' => 0,
            ];
            $entry['games_used'] += (int) $row['games_used'];
            $entry['uses'] += (int) $row['uses'];
            $entry['casts'] += (int) ($row['casts'] ?? 0);
            $entry['casts_games'] += (int) $row['casts_games'];
            $entry['first_use_total'] += (float) $row['avg_first_use'] * (int) $row['games_used'];
            $named[$key] = $entry;
        }

        return array_values(array_map(function ($entry) {
            $entry['avg_first_use'] = $entry['games_used'] ? $entry['first_use_total'] / $entry['games_used'] : null;
            unset($entry['first_use_total']);

            return $entry;
        }, $named));
    }

    /**
     * The ability_links mapping a game uses: its own build's, or the newest mapped build before it.
     *
     * @param  array<int, int>  $builds  mapped builds, ascending
     */
    private function mappedBuild(array $builds, ?int $build): int
    {
        $match = $builds[0];
        foreach ($builds as $candidate) {
            if ($build !== null && $candidate <= $build) {
                $match = $candidate;
            }
        }

        return $match;
    }

    /**
     * Names for one game's ability links, by link, from its build's mapping. Links with no name
     * are left out.
     *
     * @param  array<int, int>  $links
     * @return array<int, array{ability_id: string, name: string, slot: ?string, icon: ?string}>
     */
    public function abilityNames(?int $build, array $links): array
    {
        $builds = AbilityLink::query()->distinct()->orderBy('build')->pluck('build')->all();
        if ($builds === [] || $links === []) {
            return [];
        }

        return AbilityLink::where('build', $this->mappedBuild($builds, $build))
            ->whereIn('abil_link', $links)
            ->whereNotNull('name')
            ->get(['abil_link', 'ability_id', 'name', 'slot', 'icon'])
            ->mapWithKeys(fn ($link) => [(int) $link->abil_link => [
                'ability_id' => $link->ability_id,
                'name' => $link->name,
                'slot' => $link->slot,
                'icon' => $link->icon,
            ]])
            ->all();
    }

    /**
     * Adds each player's current battletag without the #number, unless they have opted out.
     *
     * @param  array<int, array<string, mixed>>  $rows
     * @return array<int, array<string, mixed>>
     */
    private function withBattletags(array $rows, int $region): array
    {
        $ids = array_map(fn ($row) => (int) $row['blizz_id'], $rows);
        if ($ids === []) {
            return $rows;
        }

        $tags = Battletag::whereIn('blizz_id', $ids)
            ->where('region', $region)
            ->where(fn ($q) => $q->whereNull('opt_out')->orWhere('opt_out', 0))
            ->orderBy('latest_game')
            ->get(['blizz_id', 'battletag'])
            ->pluck('battletag', 'blizz_id');

        return array_map(fn ($row) => $row + ['battletag' => isset($tags[(int) $row['blizz_id']]) ? explode('#', $tags[(int) $row['blizz_id']])[0] : null], $rows);
    }
}
