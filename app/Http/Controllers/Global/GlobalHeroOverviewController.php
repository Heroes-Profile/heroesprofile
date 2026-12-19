<?php

namespace App\Http\Controllers\Global;

use App\Http\Controllers\Global\Concerns\HandlesAsyncGlobalQueries;
use App\Models\HeroesDataTalent;
use App\Models\Map;
use App\Models\SeasonGameVersion;
use App\Rules\GameMapInputValidation;
use App\Rules\GameTypeInputValidation;
use App\Rules\HeroInputValidation;
use App\Rules\HeroLevelInputValidation;
use App\Rules\RegionInputValidation;
use App\Rules\SlRankInputValidation;
use App\Rules\StackSizeInputValidation;
use App\Rules\TierInputByIDValidation;
use App\Services\GlobalDataService;
use App\Support\AnalyticalDb;
use App\Support\AnalyticalDbGlobalFilters;
use App\Support\AnalyticalDbSchema;
use App\Support\BuildWinChance;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Validator;

/**
 * /Global/Hero/{hero}: one hero over every patch since launch, from analyticaldb's hero_patch tables (summed by
 * materialized views on hp.games, AnalyticalDbSchema::heroPatch()), read live. Old replays have no party size, bans or
 * draft order stored, so those rates divide by the games that have them. With a filter those tables don't have (map,
 * ranks, hero level, mirror, group size, rank source) it reads hp.games instead, through the async cached path.
 */
class GlobalHeroOverviewController extends GlobalsInputValidationController
{
    use HandlesAsyncGlobalQueries;

    public const ANALYTICALDB_PAGE = true;

    // The picked timeframe's patch ids (season_game_versions.id), or null for every patch; set per request in getData
    private ?array $versionIds = null;

    // Set when a filter needs hp.games: each hero_patch table is then read as a query on hp.games
    private ?AnalyticalDbGlobalFilters $filters = null;

    // " AND stack_size IN (...)" for the picked group sizes, or ""
    private string $groupSize = '';

    private int $hero = 0;

    // The score stats summed per patch, averaged per game on the page
    private const STATS = AnalyticalDbSchema::HERO_PATCH_STATS;

    private const LEVELS = ['level_one', 'level_four', 'level_seven', 'level_ten', 'level_thirteen', 'level_sixteen', 'level_twenty'];

    // Builds sent; extra, so the page still has five after hiding ones with removed talents
    private const BUILDS = 15;

    public function show(Request $request, $hero)
    {
        $validator = Validator::make(['hero' => $hero], ['hero' => ['required', new HeroInputValidation]]);

        if ($validator->fails()) {
            return \Redirect::to('/Global/Hero');
        }

        return view('Global.Hero.globalHeroOverview')
            ->with([
                'bladeGlobals' => $this->globalDataService->getBladeGlobals(),
                'filters' => $this->globalDataService->getFilterData(true, self::MINIMUM_PATCH),
                'gametypedefault' => $this->globalDataService->getGameTypeDefault('multi'),
                'advancedfiltering' => $this->globalDataService->getAdvancedFilterShowDefault(),
                'heroes' => $this->globalDataService->getHeroes(),
                'inputhero' => $this->globalDataService->getHeroModel($hero),
                'urlparameters' => $request->all(),
            ]);
    }

    /**
     * /Global/Hero/DataVisualization: the page with made-up numbers in the endpoint's shape, for design work. Real patch
     * versions, talents, maps and heroes; ?hero= picks the hero. Seeded by hero, so a reload shows the same numbers.
     */
    public function sample(Request $request)
    {
        $heroName = $request['hero'] ?? 'Abathur';
        if (Validator::make(['hero' => $heroName], ['hero' => ['required', new HeroInputValidation]])->fails()) {
            $heroName = 'Abathur';
        }
        $hero = $this->globalDataService->getHeroModel($heroName);

        return view('Global.Hero.globalHeroOverview')
            ->with([
                'bladeGlobals' => $this->globalDataService->getBladeGlobals(),
                'filters' => $this->globalDataService->getFilterData(true, self::MINIMUM_PATCH),
                'gametypedefault' => $this->globalDataService->getGameTypeDefault('multi'),
                'advancedfiltering' => $this->globalDataService->getAdvancedFilterShowDefault(),
                'heroes' => $this->globalDataService->getHeroes(),
                'inputhero' => $hero,
                'urlparameters' => $request->all(),
                'sample' => $this->sampleOverview($hero),
            ]);
    }

    public function getData(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'hero' => ['required', new HeroInputValidation],
            'game_type' => ['required', new GameTypeInputValidation],
            'region' => ['sometimes', 'nullable', new RegionInputValidation],
            // Optional: none is every patch since launch
            'timeframe_type' => ['sometimes', 'nullable', 'in:major,major_grouped,minor'],
            'timeframe' => ['sometimes', 'nullable', 'array', 'max:500'],
            'timeframe.*' => ['string', 'regex:/^\d+(\.\d+){1,3}$/'],
            // /Global/Hero's filters; any of them reads hp.games
            'game_map' => ['sometimes', 'nullable', new GameMapInputValidation],
            'hero_level' => ['sometimes', 'nullable', new HeroLevelInputValidation],
            'league_tier' => ['sometimes', 'nullable', new TierInputByIDValidation],
            'hero_league_tier' => ['sometimes', 'nullable', new TierInputByIDValidation],
            'role_league_tier' => ['sometimes', 'nullable', new TierInputByIDValidation],
            'map_league_tier' => ['sometimes', 'nullable', new TierInputByIDValidation],
            'mirror' => 'sometimes|nullable|in:null,0,1',
            'groupsize' => ['sometimes', 'nullable', new StackSizeInputValidation],
            'rank_source' => 'sometimes|nullable|in:hp,sl',
            'sl_rank' => ['sometimes', 'nullable', new SlRankInputValidation],
        ]);

        if ($validator->fails()) {
            return [
                'data' => $request->all(),
                'status' => 'failure to validate inputs',
            ];
        }

        if ($this->needsGames($request)) {
            $versionIds = $this->timeframeVersionIds($request['timeframe_type'], $request['timeframe'])
                ?? SeasonGameVersion::orderBy('id')->pluck('id')->map(fn ($id) => (int) $id)->all();
            $gameVersion = SeasonGameVersion::whereIn('id', $versionIds)->pluck('game_version')->all();
            $cacheKey = $this->globalCacheKey('GlobalHeroOverview', $versionIds, $request->all());

            return $this->asyncGlobalResponse($request, $cacheKey, $gameVersion, 'executeFilteredOverview');
        }

        [$hero, $gameTypes, $regions] = $this->baseFilters($request);
        $this->versionIds = $this->timeframeVersionIds($request['timeframe_type'], $request['timeframe']);

        return $this->overview($hero, $gameTypes, $regions);
    }

    // The overview from hp.games, for the filters the hero_patch tables don't have; run by asyncGlobalResponse
    public function executeFilteredOverview(Request $request): array
    {
        [$hero, $gameTypes, $regions] = $this->baseFilters($request);
        if ($request['rank_source'] === 'sl') {
            $gameTypes = [5];
        }
        $this->versionIds = $this->timeframeVersionIds($request['timeframe_type'], $request['timeframe']);
        $allIds = $this->versionIds ?? SeasonGameVersion::orderBy('id')->pluck('id')->map(fn ($id) => (int) $id)->all();
        $this->filters = $this->analyticalDbFilters($request, $allIds, $gameTypes);
        $this->groupSize = $this->groupSizeWhere($request['groupsize']);

        return $this->overview($hero, $gameTypes, $regions);
    }

    private function baseFilters(Request $request): array
    {
        $hero = $this->globalDataService->getHeroModel($request['hero']);
        $gameTypes = (array) $this->globalDataService->getGameTypeFilterValues($request['game_type']);
        $regions = $request['region'] ? (array) $this->globalDataService->getRegionFilterValues($request['region']) : null;
        sort($gameTypes);
        if ($regions) {
            sort($regions);
        }

        return [$hero, $gameTypes, $regions];
    }

    // A filter the hero_patch tables can't answer
    private function needsGames(Request $request): bool
    {
        $set = fn ($value) => ! is_null($value) && $value !== '' && $value !== [];

        return $set($request['game_map']) || $set($request['hero_level']) || $set($request['league_tier'])
            || $set($request['hero_league_tier']) || $set($request['role_league_tier']) || $set($request['map_league_tier'])
            || (string) $request['mirror'] === '1' || $request['rank_source'] === 'sl'
            || $this->groupSizeWhere($request['groupsize']) !== '';
    }

    private function overview($hero, array $gameTypes, ?array $regions): array
    {
        $this->hero = (int) $hero->id;
        $patches = $this->patches($hero->id, $gameTypes, $regions);
        if ($patches->isEmpty()) {
            return ['patches' => [], 'draft' => [], 'party' => [], 'builds' => ['all' => []], 'maps' => [], 'matchups' => ['ally' => [], 'enemy' => []]];
        }

        $latest = $patches->last();
        $versionIds = $patches->pluck('game_version_id')->all();

        return [
            'patches' => $patches->values(),
            'draft' => $this->draft($hero->id, $gameTypes, $regions, $patches, $latest),
            'party' => $this->party($hero->id, $gameTypes, $regions, $latest),
            'builds' => $this->builds($hero, $gameTypes, $regions, $versionIds),
            'maps' => $this->maps($hero->id, $gameTypes, $regions),
            'matchups' => $this->matchups($hero->id, $gameTypes, $regions),
        ];
    }

    // Every patch the hero was played on, oldest first, with its rates and per-game averages
    private function patches(int $hero, array $gameTypes, ?array $regions): Collection
    {
        $sums = implode(', ', array_map(fn ($column) => "sum($column) AS $column", self::STATS));

        $stats = $this->sum('hero_patch_stats', "game_version_id, sum(games) AS games, sum(wins) AS wins, sum(bans) AS bans,
            sum(game_time) AS game_time, sum(first_to_ten_games) AS first_to_ten_games, $sums", $gameTypes, $regions, "hero = $hero", 'game_version_id');
        $versions = SeasonGameVersion::whereIn('id', $stats->pluck('game_version_id'))->get()->keyBy('id');

        $rows = $stats->filter(fn ($row) => isset($versions[$row->game_version_id]))
            ->map(function ($row) use ($versions) {
                $version = $versions[$row->game_version_id];
                $row->game_version = $version->game_version;
                $row->patch_release_date = $version->patch_release_date;
                $row->parts = GlobalDataService::versionParts((int) $version->major, (int) $version->minor, (int) $version->patch, (int) $version->build);

                return $row;
            })
            ->sortBy(fn ($row) => $row->parts, SORT_REGULAR)
            ->values();

        $totals = $rows->isEmpty() ? collect() : $this->sum('hero_patch_totals', 'game_version_id, sum(replays) AS replays,
            sum(replays_with_bans) AS replays_with_bans, sum(replays_with_draft) AS replays_with_draft', $gameTypes, $regions,
            'game_version_id IN ('.AnalyticalDb::ints($rows->pluck('game_version_id')->all()).')', 'game_version_id')
            ->keyBy('game_version_id');

        // From hp.games, bans are their own query; hero_patch_stats has them already
        $bans = $this->filters && $rows->isNotEmpty()
            ? $this->sum('hero_patch_bans', 'game_version_id, sum(ban_total) AS bans', $gameTypes, $regions, "hero = $hero", 'game_version_id')->keyBy('game_version_id')
            : null;

        $patches = collect();
        foreach ($rows as $row) {
            $games = (int) $row->games;
            if ($games === 0) {
                continue;
            }

            $total = $totals[$row->game_version_id] ?? null;
            $wins = (int) $row->wins;
            $patch = [
                'game_version_id' => (int) $row->game_version_id,
                'version' => implode('.', $row->parts),
                'x_label' => implode('.', array_slice($row->parts, 0, 3)),
                'games_played' => $games,
                'wins' => $wins,
                'bans' => $bans ? (int) round($bans[$row->game_version_id]->bans ?? 0) : (int) $row->bans,
                'replays' => $total ? (int) round($total->replays) : 0,
                'replays_with_bans' => $total ? (int) round($total->replays_with_bans) : 0,
                'replays_with_draft' => $total ? (int) round($total->replays_with_draft) : 0,
                'game_time' => (int) $row->game_time,
                // first_to_ten's divisor: games before it was tracked have none
                'first_to_ten_games' => (int) $row->first_to_ten_games,
                'date' => $row->patch_release_date ? substr((string) $row->patch_release_date, 0, 10) : null,
                'sums' => [],
            ];
            foreach (self::STATS as $stat) {
                $patch['sums'][$stat] = (int) $row->{$stat};
            }

            $patches->push($patch + $this->rates($patch));
        }

        $previous = null;

        return $patches->map(function ($patch) use (&$previous) {
            $patch['change'] = $previous ? round($patch['win_rate'] - $previous['win_rate'], 2) : null;
            $previous = $patch;

            return $patch;
        });
    }

    // Made-up numbers per patch that drift from one patch to the next, around levels picked per hero
    private function sampleOverview($hero): array
    {
        mt_srand(crc32($hero->name));
        $random = fn () => mt_rand() / mt_getrandmax();

        // A typical per-game value and its spread for each score stat
        $levels = [
            'assists' => [9, 4], 'clutch_heals' => [0.3, 0.6], 'creep_damage' => [15000, 10000], 'damage_taken' => [45000, 30000],
            'deaths' => [4, 1.5], 'escapes' => [0.8, 1], 'experience_contribution' => [9000, 3000], 'first_to_ten' => [0.4, 0.3],
            'healing' => [12000, 30000], 'hero_damage' => [38000, 20000], 'highest_kill_streak' => [5, 3], 'kills' => [4, 2.5],
            'merc_camp_captures' => [2, 1.5], 'minion_damage' => [18000, 10000], 'multikill' => [1, 0.8], 'outnumbered_deaths' => [1.5, 1],
            'physical_damage' => [20000, 15000], 'protection_allies' => [8000, 15000], 'regen_globes' => [6, 4], 'rooting_enemies' => [10, 20],
            'self_healing' => [8000, 8000], 'siege_damage' => [42000, 25000], 'silencing_enemies' => [3, 10], 'spell_damage' => [20000, 15000],
            'structure_damage' => [9000, 6000], 'stunning_enemies' => [8, 15], 'summon_damage' => [3000, 8000], 'takedowns' => [12, 5],
            'teamfight_damage_taken' => [25000, 15000], 'teamfight_escapes' => [0.5, 0.6], 'teamfight_healing' => [7000, 15000],
            'teamfight_hero_damage' => [25000, 15000], 'time_cc_enemy_heroes' => [30, 40], 'time_on_fire' => [60, 90],
            'time_spent_dead' => [150, 60], 'town_kills' => [0.3, 0.3], 'vengeance' => [0.6, 0.6], 'watch_tower_captures' => [0.5, 1],
        ];
        $stats = [];
        foreach ($levels as $stat => [$base, $spread]) {
            $stats[$stat] = $base + $random() * $spread;
        }

        $versions = SeasonGameVersion::select('id', 'game_version', 'major', 'minor', 'patch', 'build', 'patch_release_date')->get()
            ->map(function ($row) {
                $row->parts = GlobalDataService::versionParts((int) $row->major, (int) $row->minor, (int) $row->patch, (int) $row->build);

                return $row;
            })
            ->sortBy(fn ($row) => $row->parts, SORT_REGULAR)
            ->values();

        // The hero arrives somewhere in the first third of the history
        $versions = $versions->slice((int) ($random() * $versions->count() / 3))->values();

        $winRate = 48 + $random() * 4;
        $pickRate = 4 + $random() * 20;
        $banRate = 1 + $random() * 10;
        $patches = collect();
        $previous = null;
        foreach ($versions as $version) {
            $winRate = min(58, max(42, $winRate + ($random() - 0.5) * 2.5));
            $pickRate = min(40, max(1, $pickRate + ($random() - 0.5) * 2));
            $banRate = min(40, max(0, $banRate + ($random() - 0.5) * 2));
            // Hotfix builds often have few games before the next patch
            $games = $version->parts[3] % 3 === 0 && $random() < 0.4 ? (int) ($random() * 800) + 20 : (int) (4000 + $random() * 50000);
            $replays = (int) ($games / max(0.01, $pickRate / 100));
            // Score data starts at 0.16, as in the real replays
            $scored = $version->parts[0] >= 2 || $version->parts[1] >= 16;

            $patch = [
                'game_version_id' => (int) $version->id,
                'version' => implode('.', $version->parts),
                'x_label' => implode('.', array_slice($version->parts, 0, 3)),
                'games_played' => $games,
                'wins' => (int) round($games * $winRate / 100),
                'bans' => (int) round($replays * $banRate / 100),
                'replays' => $replays,
                'replays_with_bans' => $replays,
                'replays_with_draft' => (int) ($replays * 0.6),
                'game_time' => (int) ($games * (1100 + $random() * 300)),
                'first_to_ten_games' => $games,
                'date' => $version->patch_release_date?->format('Y-m-d'),
                'sums' => [],
            ];
            foreach ($stats as $stat => $value) {
                $stats[$stat] = max($levels[$stat][0] * 0.3, $value + ($random() - 0.5) * $levels[$stat][1] * 0.15 + ($levels[$stat][0] + $levels[$stat][1] / 2 - $value) * 0.05);
                $patch['sums'][$stat] = $scored ? (int) round($stats[$stat] * $games) : 0;
            }
            $patch += $this->rates($patch);
            $patch['change'] = $previous ? round($patch['win_rate'] - $previous, 2) : null;
            $previous = $patch['win_rate'];
            $patches->push($patch);
        }

        $talents = HeroesDataTalent::withoutGlobalScope('playable')->where('hero_name', $hero->name)->get();
        $byLevel = $talents->groupBy('level');
        $builds = [];
        if (collect([1, 4, 7, 10, 13, 16, 20])->every(fn ($level) => isset($byLevel[$level]))) {
            foreach (range(0, 14) as $index) {
                $build = ['games_played' => (int) (400000 / ($index + 1) * (0.7 + $random() * 0.6)), 'removed' => false];
                foreach (array_combine([1, 4, 7, 10, 13, 16, 20], self::LEVELS) as $level => $field) {
                    $options = $byLevel[$level]->values();
                    $talent = $options[(int) ($random() * $options->count())]->toArray();
                    // Every third build holds a removed talent, for the Hide removed talents switch
                    if ($index % 3 === 1 && $field === 'level_ten') {
                        $talent['status'] = 'removed';
                    }
                    $build[$field] = $talent;
                    $build['removed'] = $build['removed'] || $talent['status'] !== 'playable';
                }
                $build['win_rate'] = round(48 + $random() * 8, 2);
                $builds[] = $build;
            }
        }

        $draft = [];
        foreach (range(0, 15) as $pickNumber) {
            $ban = in_array($pickNumber, [0, 1, 2, 3, 9, 10]);
            $draft[] = ['pick_number' => $pickNumber, 'all_time_rate' => round($random() * ($ban ? 12 : 6), 2), 'all_time' => round(44 + $random() * 12, 2), 'all_games' => (int) (20000 + $random() * 60000)];
        }

        $party = [];
        foreach (range(1, 5) as $size) {
            $party[] = ['party_size' => $size, 'all_games' => (int) ((300000 - $size * 50000) * (0.5 + $random())), 'all_time' => round(47 + $size * 1.2 + ($random() - 0.5) * 4, 2)];
        }

        $maps = Map::where('playable', 1)->get()->map(fn ($map) => [
            'map' => $map,
            'games_played' => (int) (20000 + $random() * 200000),
            'win_rate' => round(42 + $random() * 16, 2),
        ])->all();

        $side = fn () => collect($this->globalDataService->getHeroes())->where('id', '!=', $hero->id)->map(fn ($other) => [
            'hero_id' => (int) $other['id'],
            'games_played' => (int) (500 + $random() * 60000),
            'win_rate' => round(40 + $random() * 20, 2),
        ])->values()->all();

        return [
            'patches' => $patches->all(),
            'draft' => $draft,
            'party' => $party,
            'builds' => ['all' => $builds],
            'maps' => $maps,
            'matchups' => ['ally' => $side(), 'enemy' => $side()],
        ];
    }

    // Hero Stats' formulas; bans only divide by the games that have bans stored
    private function rates(array $patch): array
    {
        $games = $patch['games_played'];
        $winRate = $games > 0 ? $patch['wins'] / $games * 100 : 0;
        $pickRate = $patch['replays'] > 0 ? $games / $patch['replays'] * 100 : 0;
        $banRate = $patch['replays_with_bans'] > 0 ? $patch['bans'] / $patch['replays_with_bans'] * 100 : 0;
        $adjustedDenominator = 100 - $banRate;
        $adjustedPickRate = $adjustedDenominator > 0 ? $pickRate / $adjustedDenominator : 0;

        return [
            'win_rate' => round($winRate, 2),
            'pick_rate' => round($pickRate, 2),
            'ban_rate' => round($banRate, 2),
            'popularity' => round($pickRate + $banRate, 2),
            'influence' => round(($winRate / 100 - 0.5) * ($adjustedPickRate * 10000)),
            'confidence_interval' => round($this->globalDataService->calculateWinRateConfidenceInterval($patch['wins'], $games), 2),
        ];
    }

    // Each draft slot on the latest patch and over every patch, against the drafts stored in full
    private function draft(int $hero, array $gameTypes, ?array $regions, Collection $patches, array $latest): array
    {
        $rows = $this->sum('hero_patch_draft_order', 'game_version_id, pick_number, sum(games) AS games, sum(wins) AS wins',
            $gameTypes, $regions, "hero = $hero", 'game_version_id, pick_number');

        $latestDrafts = $latest['replays_with_draft'];
        $allDrafts = $patches->sum('replays_with_draft');

        return $rows->groupBy('pick_number')->map(function ($slot, $pickNumber) use ($latest, $latestDrafts, $allDrafts) {
            $now = $slot->firstWhere('game_version_id', $latest['game_version_id']);
            // From hp.games a game counts as shares of its player rows, so these can be fractions
            $nowGames = $now ? (float) $now->games : 0;
            $allGames = (int) round($slot->sum('games'));

            return [
                'pick_number' => (int) $pickNumber,
                'rate' => $latestDrafts > 0 ? round($nowGames / $latestDrafts * 100, 2) : 0,
                'win_rate' => $nowGames > 0 ? round($now->wins / $nowGames * 100, 2) : null,
                'all_time_rate' => $allDrafts > 0 ? round($allGames / $allDrafts * 100, 2) : 0,
                'all_time' => $allGames > 0 ? round($slot->sum('wins') / $allGames * 100, 2) : null,
                'all_games' => $allGames,
            ];
        })->sortBy('pick_number')->values()->all();
    }

    // Win rate by party size; old replays stored no party size, so they aren't in these counts
    private function party(int $hero, array $gameTypes, ?array $regions, array $latest): array
    {
        $latestId = (int) $latest['game_version_id'];
        $rows = $this->sum('hero_patch_party', "party_size, sumIf(games, game_version_id = $latestId) AS games,
            sumIf(wins, game_version_id = $latestId) AS wins, sum(games) AS all_games, sum(wins) AS all_wins",
            $gameTypes, $regions, "hero = $hero", 'party_size')->sortBy('party_size')->values();

        return $rows->map(fn ($row) => [
            'party_size' => (int) $row->party_size,
            'games_played' => (int) $row->games,
            'win_rate' => $row->games > 0 ? round($row->wins / $row->games * 100, 2) : null,
            'all_games' => (int) $row->all_games,
            'all_time' => $row->all_games > 0 ? round($row->all_wins / $row->all_games * 100, 2) : null,
        ])->all();
    }

    // The hero's games and win rate on each map over every patch
    private function maps(int $hero, array $gameTypes, ?array $regions): array
    {
        $rows = $this->sum('hero_patch_maps', 'game_map, sum(games) AS games, sum(wins) AS wins', $gameTypes, $regions, "hero = $hero", 'game_map');

        $maps = Map::whereIn('map_id', $rows->pluck('game_map'))->get()->keyBy('map_id');

        return $rows->filter(fn ($row) => isset($maps[$row->game_map]) && $row->games > 0)
            ->map(fn ($row) => [
                'map' => $maps[$row->game_map],
                'games_played' => (int) $row->games,
                'win_rate' => round($row->wins / $row->games * 100, 2),
            ])->values()->all();
    }

    // The hero's games and win rate with each hero on its team and against each hero on the other, over every patch
    private function matchups(int $hero, array $gameTypes, ?array $regions): array
    {
        $rows = $this->sum('hero_patch_matchups', 'other_hero, ally, sum(games) AS games, sum(wins) AS wins', $gameTypes, $regions, "hero = $hero", 'other_hero, ally');

        $side = fn ($ally) => $rows->filter(fn ($row) => (int) $row->ally === $ally)->filter(fn ($row) => $row->games > 0)
            ->map(fn ($row) => [
                'hero_id' => (int) $row->other_hero,
                'games_played' => (int) $row->games,
                'win_rate' => round($row->wins / $row->games * 100, 2),
            ])->values()->all();

        return ['ally' => $side(1), 'enemy' => $side(0)];
    }

    // The most played full builds since launch (one per level 1-4-7 start, like the Talents page's HP Algorithm builds)
    // with their Win chance; the page's Latest Talents link covers the current patch
    private function builds($hero, array $gameTypes, ?array $regions, array $versionIds): array
    {
        $talents = HeroesDataTalent::withoutGlobalScope('playable')
            ->where('hero_name', $hero->name)
            ->get()
            ->keyBy('talent_id');

        $builds = $this->topBuilds($hero->id, $gameTypes, $regions, $versionIds, self::BUILDS);
        $chance = $this->winChance($hero->id, $gameTypes, $regions, $versionIds, $builds);

        return [
            'all' => $builds->map(function ($build) use ($chance, $talents) {
                $row = ['games_played' => (int) $build->games_played, 'removed' => false];
                foreach (self::LEVELS as $level) {
                    $talent = $talents[$build->{$level}] ?? null;
                    $row[$level] = $talent?->toArray();
                    if (! $talent || $talent->status !== 'playable') {
                        $row['removed'] = true;
                    }
                }
                $row['win_rate'] = $this->chanceRate($chance[$this->buildKey($build)] ?? null);

                return $row;
            })->values()->all(),
        ];
    }

    private function topBuilds(int $hero, array $gameTypes, ?array $regions, array $versionIds, int $count): Collection
    {
        $levels = implode(', ', self::LEVELS);

        $rows = $this->sum('hero_patch_builds', "$levels, sum(games) AS games_played", $gameTypes, $regions,
            "hero = $hero AND game_version_id IN (".AnalyticalDb::ints($versionIds).') AND level_twenty != 0', $levels,
            'ORDER BY games_played DESC LIMIT 500');

        return $rows->unique(fn ($row) => $row->level_one.'-'.$row->level_four.'-'.$row->level_seven)->take($count)->values();
    }

    // Every game on each build's level 1-10 path, as win and loss rows for BuildWinChance
    private function winChance(int $hero, array $gameTypes, ?array $regions, array $versionIds, Collection $builds): array
    {
        if ($builds->isEmpty()) {
            return [];
        }

        $levels = implode(', ', self::LEVELS);
        $paths = $builds->unique(fn ($build) => $build->level_one.'-'.$build->level_four.'-'.$build->level_seven.'-'.$build->level_ten)
            ->map(fn ($build) => '('.implode(' AND ', array_map(fn ($level) => $level.' = '.(int) $build->{$level},
                ['level_one', 'level_four', 'level_seven', 'level_ten'])).')')
            ->implode(' OR ');

        $rows = $this->sum('hero_patch_builds', "$levels, sum(games) AS games, sum(wins) AS wins", $gameTypes, $regions,
            "hero = $hero AND game_version_id IN (".AnalyticalDb::ints($versionIds).") AND ($paths)", $levels)
            ->flatMap(function ($row) {
                $levels = [];
                foreach (self::LEVELS as $level) {
                    $levels[$level] = $row->{$level};
                }

                return [
                    (object) ($levels + ['win_loss' => 1, 'games_played' => (int) $row->wins]),
                    (object) ($levels + ['win_loss' => 0, 'games_played' => (int) $row->games - (int) $row->wins]),
                ];
            });

        return BuildWinChance::compute($builds, $rows);
    }

    private function chanceRate(?array $result): ?float
    {
        if (! $result) {
            return null;
        }
        $games = $result['wins'] + $result['losses'];

        return $games > 0 ? round($result['wins'] / $games * 100, 2) : null;
    }

    private function buildKey($build): string
    {
        return implode('-', array_map(fn ($level) => $build->{$level}, self::LEVELS));
    }

    /**
     * One of the hero_patch tables summed over the filters. Its rows aren't always merged yet, so always sum() and GROUP
     * BY. Sums named after their column read the column.
     */
    private function sum(string $table, string $select, array $gameTypes, ?array $regions, string $where, string $groupBy, string $tail = ''): Collection
    {
        $filters = ['game_type IN ('.AnalyticalDb::ints($gameTypes).')', $where];
        if ($regions) {
            $filters[] = 'region IN ('.AnalyticalDb::ints($regions).')';
        }
        if ($this->versionIds !== null) {
            $filters[] = 'game_version_id IN ('.AnalyticalDb::ints($this->versionIds).')';
        }

        return AnalyticalDb::rows("SELECT $select FROM {$this->source($table)} WHERE ".implode(' AND ', $filters)." GROUP BY $groupBy $tail
            SETTINGS prefer_column_name_to_alias = 1");
    }

    /**
     * The table to read: the hero_patch table, or with hp.games filters the same columns one row per player (per game,
     * per ban or per draft slot), summed by sum() as the table's rows are. As on /Global/Hero, per-game counts read
     * from player rows count 0.1 a row, and bans and draft read hp.global_bans / hp.global_draft when no filter is on
     * a player's own rank or hero level. Group size narrows players' rows only.
     */
    private function source(string $table): string
    {
        if (! $this->filters) {
            return "hp.$table";
        }

        $filters = $this->filters;
        $hero = $this->hero;
        $key = 'hero, game_version_id, game_type, region';
        $players = $filters->where().$this->groupSize." AND hero = $hero";
        $levels = implode(', ', array_map(fn ($level) => "ifNull($level, 0) AS $level", self::LEVELS));
        $stats = implode(', ', array_map(fn ($stat) => "ifNull($stat, 0) AS $stat", self::STATS));
        $slots = implode(', ', GlobalDraftController::FIRST_PICK_TEAM_SLOTS);
        $mirror = $filters->mirror != 1 ? ' AND mirror = 0' : '';

        $select = match ($table) {
            'hero_patch_stats' => "SELECT $key, 1 AS games, winner AS wins, 0 AS bans, game_length AS game_time,
                first_to_ten IS NOT NULL AS first_to_ten_games, $stats FROM hp.games WHERE $players",
            'hero_patch_bans' => ($summary = $filters->summaryWhere(bans: true)) !== null
                ? "SELECT $key, bans AS ban_total FROM hp.global_bans WHERE $summary AND hero = $hero"
                : "SELECT ban.hero AS hero, game_version_id, game_type, region, 0.1 AS ban_total FROM hp.games ARRAY JOIN bans AS ban
                    WHERE {$filters->where(mirror: false, bans: true)} AND ban.hero = $hero",
            'hero_patch_totals' => "SELECT game_version_id, game_type, region, if(1$mirror{$this->groupSize}, 0.1, 0) AS replays,
                if(length(bans) > 0 AND game_type NOT IN (1, 6), 0.1, 0) AS replays_with_bans,
                if(length(draft_order) = 16, 0.1, 0) AS replays_with_draft FROM hp.games WHERE {$filters->where(mirror: false)}",
            'hero_patch_draft_order' => match (true) {
                ($summary = $filters->summaryWhere()) !== null => "SELECT $key, pick_number, games, wins FROM hp.global_draft WHERE $summary AND hero = $hero",
                $filters->realTier === null => "SELECT d.hero AS hero, game_version_id, game_type, region, d.pick_number AS pick_number, 0.1 AS games,
                    if(if(d.pick_number IN ($slots), ifNull(first_pick_team, 0), 1 - ifNull(first_pick_team, 0)) = team, winner, 1 - winner) * 0.1 AS wins
                    FROM hp.games ARRAY JOIN draft_order AS d WHERE {$filters->where(mirror: false)} AND length(draft_order) = 16 AND d.hero = $hero",
                // By real rank: only the drafting team's ranked players, 0.2 each, as the Draft page
                default => 'SELECT d.hero AS hero, game_version_id, game_type, region, d.pick_number AS pick_number, 0.2 AS games, winner * 0.2 AS wins
                    FROM hp.games ARRAY JOIN draft_order AS d WHERE '.GlobalDraftController::draftWhere($filters)." AND d.hero = $hero",
            },
            'hero_patch_party' => "SELECT $key, if(stack_size = 0, 1, assumeNotNull(stack_size)) AS party_size, 1 AS games, winner AS wins
                FROM hp.games WHERE $players AND stack_size IS NOT NULL",
            'hero_patch_maps' => "SELECT $key, game_map, 1 AS games, winner AS wins FROM hp.games WHERE $players",
            'hero_patch_matchups' => "SELECT $key, o.1 AS other_hero, o.2 AS ally, 1 AS games, winner AS wins
                FROM hp.games ARRAY JOIN arrayConcat(arrayMap(h -> (h, toUInt8(1)), allies), arrayMap(h -> (h, toUInt8(0)), enemies)) AS o
                WHERE $players",
            'hero_patch_builds' => "SELECT $key, $levels, 1 AS games, winner AS wins FROM hp.games WHERE $players",
        };

        return "($select)";
    }

    /**
     * The picked timeframe's season_game_versions ids, sorted, or null for every patch. Majors and sub patches match by
     * prefix and builds exactly, as getTimeframeFilterValues does, but over every patch since launch: that one only
     * allows the global stats pages' floor.
     */
    private function timeframeVersionIds(?string $type, $timeframes): ?array
    {
        $timeframes = array_values(array_filter((array) $timeframes));
        if (! $timeframes) {
            return null;
        }

        $query = SeasonGameVersion::query();
        if ($type === 'minor') {
            $query->whereIn('game_version', $timeframes);
        } else {
            $query->where(function ($query) use ($timeframes) {
                foreach ($timeframes as $timeframe) {
                    $query->orWhere('game_version', 'like', $timeframe.'.%');
                }
            });
        }

        $ids = $query->pluck('id')->map(fn ($id) => (int) $id)->sort()->values()->all();

        return $ids ?: [0];
    }
}
