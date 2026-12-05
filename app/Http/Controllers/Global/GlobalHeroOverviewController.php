<?php

namespace App\Http\Controllers\Global;

use App\Models\HeroesDataTalent;
use App\Models\Map;
use App\Models\SeasonGameVersion;
use App\Rules\GameTypeInputValidation;
use App\Rules\HeroInputValidation;
use App\Rules\RegionInputValidation;
use App\Support\BuildWinChance;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/**
 * /Global/Hero/{hero}: one hero over every patch since launch, from the hero_patch tables the HeroPatchStats VM job
 * fills from the raw replay tables. Old replays have no party size, bans or draft order stored, so those rates
 * divide by the games that have them.
 */
class GlobalHeroOverviewController extends GlobalsInputValidationController
{
    // The picked timeframe's patch ids (season_game_versions.id), or null for every patch; set per request in getData
    private ?array $versionIds = null;

    // The score stats summed per patch, averaged per game on the page
    private const STATS = [
        'assists', 'clutch_heals', 'creep_damage', 'damage_taken', 'deaths', 'escapes', 'experience_contribution',
        'first_to_ten', 'healing', 'hero_damage', 'highest_kill_streak', 'kills', 'merc_camp_captures', 'minion_damage',
        'multikill', 'outnumbered_deaths', 'physical_damage', 'protection_allies', 'regen_globes', 'rooting_enemies',
        'self_healing', 'siege_damage', 'silencing_enemies', 'spell_damage', 'structure_damage', 'stunning_enemies',
        'summon_damage', 'takedowns', 'teamfight_damage_taken', 'teamfight_escapes', 'teamfight_healing',
        'teamfight_hero_damage', 'time_cc_enemy_heroes', 'time_on_fire', 'time_spent_dead', 'town_kills', 'vengeance',
        'watch_tower_captures',
    ];

    private const LEVELS = ['level_one', 'level_four', 'level_seven', 'level_ten', 'level_thirteen', 'level_sixteen', 'level_twenty'];

    // Builds sent; extra, so the page still has five after hiding ones with removed talents
    private const BUILDS = 15;

    // The job adds new games hourly
    private const CACHE_SECONDS = 3600;

    // Raised when the response changes, so cached copies of the old one aren't served
    private const CACHE_VERSION = 5;

    // The job runs hourly, so it always trails the newest replays a little
    private const BACKFILL_DONE_PERCENT = 99;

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
        ]);

        if ($validator->fails()) {
            return [
                'data' => $request->all(),
                'status' => 'failure to validate inputs',
            ];
        }

        $hero = $this->globalDataService->getHeroModel($request['hero']);
        $gameTypes = (array) $this->globalDataService->getGameTypeFilterValues($request['game_type']);
        $regions = $request['region'] ? (array) $this->globalDataService->getRegionFilterValues($request['region']) : null;
        sort($gameTypes);
        if ($regions) {
            sort($regions);
        }

        $this->versionIds = $this->timeframeVersionIds($request['timeframe_type'], $request['timeframe']);

        $cacheKey = 'GlobalHeroOverview|'.self::CACHE_VERSION.'|'.$hero->id.'|'.implode(',', $gameTypes).'|'.($regions ? implode(',', $regions) : 'all')
            .'|'.($this->versionIds === null ? 'all' : md5(implode(',', $this->versionIds)));

        $data = Cache::remember($cacheKey, self::CACHE_SECONDS, fn () => $this->overview($hero, $gameTypes, $regions));

        return $data + ['backfill' => $this->backfill()];
    }

    /**
     * How far HeroPatchStats has counted through the replays, while it's still catching up; null once it has.
     * Checked every 10 minutes, apart from each filter set's cache.
     */
    private function backfill(): ?array
    {
        return Cache::remember('GlobalHeroOverview|backfill', 600, function () {
            $progress = DB::connection('heroesprofile_globals')->table('hero_patch_progress')->where('id', 1)->first();
            $max = (int) DB::connection('heroesprofile')->table('replay')->max('replayID');
            if (! $progress || $max === 0) {
                return null;
            }

            $percent = round($progress->last_replay_id / $max * 100, 2);

            return $percent < self::BACKFILL_DONE_PERCENT ? [
                'percent' => $percent,
                'updated_at' => $progress->updated_at,
            ] : null;
        });
    }

    private function overview($hero, array $gameTypes, ?array $regions): array
    {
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
        $sums = implode(', ', array_map(fn ($column) => "SUM(s.`{$column}`) AS `{$column}`", self::STATS));

        $rows = $this->filtered(DB::connection('heroesprofile_globals')->table('hero_patch_stats as s'), $gameTypes, $regions, 's')
            ->join('heroesprofile.season_game_versions as v', 'v.id', '=', 's.game_version')
            ->where('s.hero', $hero)
            ->groupBy('s.game_version', 'v.game_version', 'v.major', 'v.minor', 'v.patch', 'v.build', 'v.patch_release_date')
            ->select('s.game_version as game_version_id', 'v.game_version', 'v.major', 'v.minor', 'v.patch', 'v.build', 'v.patch_release_date')
            ->selectRaw('SUM(s.games) AS games, SUM(s.wins) AS wins, SUM(s.bans) AS bans, SUM(s.game_time) AS game_time, '.$sums)
            ->get()
            ->map(function ($row) {
                $row->parts = $this->versionParts((int) $row->major, (int) $row->minor, (int) $row->patch, (int) $row->build);

                return $row;
            })
            ->sortBy(fn ($row) => $row->parts, SORT_REGULAR)
            ->values();

        $totals = $this->filtered(DB::connection('heroesprofile_globals')->table('hero_patch_totals as t'), $gameTypes, $regions, 't')
            ->whereIn('t.game_version', $rows->pluck('game_version_id'))
            ->groupBy('t.game_version')
            ->select('t.game_version')
            ->selectRaw('SUM(t.replays) AS replays, SUM(t.replays_with_bans) AS replays_with_bans, SUM(t.replays_with_draft) AS replays_with_draft')
            ->get()
            ->keyBy('game_version');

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
                'bans' => (int) $row->bans,
                'replays' => $total ? (int) $total->replays : 0,
                'replays_with_bans' => $total ? (int) $total->replays_with_bans : 0,
                'replays_with_draft' => $total ? (int) $total->replays_with_draft : 0,
                'game_time' => (int) $row->game_time,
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
                $row->parts = $this->versionParts((int) $row->major, (int) $row->minor, (int) $row->patch, (int) $row->build);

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
            $draft[] = ['pick_number' => $pickNumber, 'all_time_rate' => round($random() * ($ban ? 12 : 6), 2), 'all_time' => round(44 + $random() * 12, 2)];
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

    // A version as [major, minor, patch, build], the way it sorts and is shown. Pre-2.0 versions are stored as
    // 0.minor.patch.build, but a few lost the leading 0 (13.1.0.37274 is 0.13.1.37274), and two season 11 rows are
    // shifted one place with no build (1.2.41.2 reads as 2.41.2)
    private function versionParts(int $major, int $minor, int $patch, int $build): array
    {
        if ($major >= 3) {
            return [0, $major, $minor, $build];
        }
        if ($major === 1) {
            return [$minor, $patch, $build, 0];
        }

        return [$major, $minor, $patch, $build];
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
        $rows = $this->filtered(DB::connection('heroesprofile_globals')->table('hero_patch_draft_order as d'), $gameTypes, $regions, 'd')
            ->where('d.hero', $hero)
            ->groupBy('d.game_version', 'd.pick_number')
            ->select('d.game_version', 'd.pick_number')
            ->selectRaw('SUM(d.games) AS games, SUM(d.wins) AS wins')
            ->get();

        $latestDrafts = $latest['replays_with_draft'];
        $allDrafts = $patches->sum('replays_with_draft');

        return $rows->groupBy('pick_number')->map(function ($slot, $pickNumber) use ($latest, $latestDrafts, $allDrafts) {
            $now = $slot->firstWhere('game_version', $latest['game_version_id']);
            $nowGames = $now ? (int) $now->games : 0;
            $allGames = (int) $slot->sum('games');

            return [
                'pick_number' => (int) $pickNumber,
                'rate' => $latestDrafts > 0 ? round($nowGames / $latestDrafts * 100, 2) : 0,
                'win_rate' => $nowGames > 0 ? round($now->wins / $nowGames * 100, 2) : null,
                'all_time_rate' => $allDrafts > 0 ? round($allGames / $allDrafts * 100, 2) : 0,
                'all_time' => $allGames > 0 ? round($slot->sum('wins') / $allGames * 100, 2) : null,
            ];
        })->sortBy('pick_number')->values()->all();
    }

    // Win rate by party size; old replays stored no party size, so they aren't in these counts
    private function party(int $hero, array $gameTypes, ?array $regions, array $latest): array
    {
        $rows = $this->filtered(DB::connection('heroesprofile_globals')->table('hero_patch_party as p'), $gameTypes, $regions, 'p')
            ->where('p.hero', $hero)
            ->groupBy('p.party_size')
            ->select('p.party_size')
            ->selectRaw('SUM(CASE WHEN p.game_version = ? THEN p.games ELSE 0 END) AS games', [$latest['game_version_id']])
            ->selectRaw('SUM(CASE WHEN p.game_version = ? THEN p.wins ELSE 0 END) AS wins', [$latest['game_version_id']])
            ->selectRaw('SUM(p.games) AS all_games, SUM(p.wins) AS all_wins')
            ->orderBy('p.party_size')
            ->get();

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
        $rows = $this->filtered(DB::connection('heroesprofile_globals')->table('hero_patch_maps as m'), $gameTypes, $regions, 'm')
            ->where('m.hero', $hero)
            ->groupBy('m.game_map')
            ->select('m.game_map')
            ->selectRaw('SUM(m.games) AS games, SUM(m.wins) AS wins')
            ->get();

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
        $rows = $this->filtered(DB::connection('heroesprofile_globals')->table('hero_patch_matchups as h'), $gameTypes, $regions, 'h')
            ->where('h.hero', $hero)
            ->groupBy('h.other_hero', 'h.ally')
            ->select('h.other_hero', 'h.ally')
            ->selectRaw('SUM(h.games) AS games, SUM(h.wins) AS wins')
            ->get();

        $side = fn ($ally) => $rows->where('ally', $ally)->filter(fn ($row) => $row->games > 0)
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
        $levels = array_map(fn ($level) => 'b.'.$level, self::LEVELS);

        $rows = $this->filtered(DB::connection('heroesprofile_globals')->table('hero_patch_builds as b'), $gameTypes, $regions, 'b')
            ->where('b.hero', $hero)
            ->whereIn('b.game_version', $versionIds)
            ->where('b.level_twenty', '!=', 0)
            ->groupBy($levels)
            ->select($levels)
            ->selectRaw('SUM(b.games) AS games_played')
            ->orderByDesc('games_played')
            ->limit(500)
            ->get();

        return $rows->unique(fn ($row) => $row->level_one.'-'.$row->level_four.'-'.$row->level_seven)->take($count)->values();
    }

    // Every game on each build's level 1-10 path, as win and loss rows for BuildWinChance
    private function winChance(int $hero, array $gameTypes, ?array $regions, array $versionIds, Collection $builds): array
    {
        if ($builds->isEmpty()) {
            return [];
        }

        $levels = array_map(fn ($level) => 'b.'.$level, self::LEVELS);

        $rows = $this->filtered(DB::connection('heroesprofile_globals')->table('hero_patch_builds as b'), $gameTypes, $regions, 'b')
            ->where('b.hero', $hero)
            ->whereIn('b.game_version', $versionIds)
            ->where(function ($query) use ($builds) {
                foreach ($builds->unique(fn ($build) => $build->level_one.'-'.$build->level_four.'-'.$build->level_seven.'-'.$build->level_ten) as $build) {
                    $query->orWhere(fn ($path) => $path->where('b.level_one', $build->level_one)
                        ->where('b.level_four', $build->level_four)
                        ->where('b.level_seven', $build->level_seven)
                        ->where('b.level_ten', $build->level_ten));
                }
            })
            ->groupBy($levels)
            ->select($levels)
            ->selectRaw('SUM(b.games) AS games, SUM(b.wins) AS wins')
            ->get()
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

    private function filtered($query, array $gameTypes, ?array $regions, string $alias)
    {
        return $query
            ->whereIn($alias.'.game_type', $gameTypes)
            ->when($regions, fn ($query) => $query->whereIn($alias.'.region', $regions))
            ->when($this->versionIds !== null, fn ($query) => $query->whereIn($alias.'.game_version', $this->versionIds));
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
