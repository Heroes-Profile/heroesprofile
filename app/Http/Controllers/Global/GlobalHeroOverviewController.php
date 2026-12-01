<?php

namespace App\Http\Controllers\Global;

use App\Models\HeroesDataTalent;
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

    // Builds shown per tab; all-time sends extra so the page can hide ones with removed talents
    private const LATEST_BUILDS = 5;

    private const ALL_TIME_BUILDS = 15;

    // The job adds new games hourly
    private const CACHE_SECONDS = 3600;

    // Raised when the response changes, so cached copies of the old one aren't served
    private const CACHE_VERSION = 2;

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
                // The latest patch, for the Maps and Matchups cards
                'defaulttimeframetype' => $this->globalDataService->getDefaultTimeframeType(),
                'defaulttimeframe' => [$this->globalDataService->getDefaultTimeframe()],
                'heroes' => $this->globalDataService->getHeroes(),
                'inputhero' => $this->globalDataService->getHeroModel($hero),
                'urlparameters' => $request->all(),
            ]);
    }

    public function getData(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'hero' => ['required', new HeroInputValidation],
            'game_type' => ['required', new GameTypeInputValidation],
            'region' => ['sometimes', 'nullable', new RegionInputValidation],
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

        $cacheKey = 'GlobalHeroOverview|'.self::CACHE_VERSION.'|'.$hero->id.'|'.implode(',', $gameTypes).'|'.($regions ? implode(',', $regions) : 'all');

        return Cache::remember($cacheKey, self::CACHE_SECONDS, fn () => $this->overview($hero, $gameTypes, $regions));
    }

    private function overview($hero, array $gameTypes, ?array $regions): array
    {
        $patches = $this->patches($hero->id, $gameTypes, $regions);
        if ($patches->isEmpty()) {
            return ['patches' => [], 'draft' => [], 'party' => [], 'builds' => ['latest' => [], 'all' => []]];
        }

        $latest = $patches->last();
        $versionIds = $patches->pluck('game_version_id')->all();

        return [
            'patches' => $patches->values(),
            'draft' => $this->draft($hero->id, $gameTypes, $regions, $patches, $latest),
            'party' => $this->party($hero->id, $gameTypes, $regions, $latest),
            'builds' => $this->builds($hero, $gameTypes, $regions, $latest['game_version_id'], $versionIds),
        ];
    }

    // Every patch the hero was played on, oldest first, with its rates and per-game averages
    private function patches(int $hero, array $gameTypes, ?array $regions): Collection
    {
        $sums = implode(', ', array_map(fn ($column) => "SUM(s.`{$column}`) AS `{$column}`", self::STATS));

        $rows = $this->filtered(DB::connection('heroesprofile_globals')->table('hero_patch_stats as s'), $gameTypes, $regions, 's')
            ->join('heroesprofile.season_game_versions as v', 'v.id', '=', 's.game_version')
            ->where('s.hero', $hero)
            ->groupBy('s.game_version', 'v.game_version', 'v.major', 'v.minor', 'v.patch', 'v.build')
            ->select('s.game_version as game_version_id', 'v.game_version', 'v.major', 'v.minor', 'v.patch', 'v.build')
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
            'all_time' => $row->all_games > 0 ? round($row->all_wins / $row->all_games * 100, 2) : null,
        ])->all();
    }

    // The most played full builds (one per level 1-4-7 start, like the Talents page's HP Algorithm builds) with their
    // Win chance: on the latest patch with an all-time column, and since launch
    private function builds($hero, array $gameTypes, ?array $regions, int $latestVersion, array $versionIds): array
    {
        $talents = HeroesDataTalent::withoutGlobalScope('playable')
            ->where('hero_name', $hero->name)
            ->get()
            ->keyBy('talent_id');

        $latest = $this->topBuilds($hero->id, $gameTypes, $regions, [$latestVersion], self::LATEST_BUILDS);
        $allTime = $this->topBuilds($hero->id, $gameTypes, $regions, $versionIds, self::ALL_TIME_BUILDS);

        $latestChance = $this->winChance($hero->id, $gameTypes, $regions, [$latestVersion], $latest);
        $latestAllTimeChance = $this->winChance($hero->id, $gameTypes, $regions, $versionIds, $latest);
        $allTimeChance = $this->winChance($hero->id, $gameTypes, $regions, $versionIds, $allTime);

        $present = function (Collection $builds, array $chance, ?array $allTimeChance) use ($talents) {
            return $builds->map(function ($build) use ($chance, $allTimeChance, $talents) {
                $key = $this->buildKey($build);
                $row = ['games_played' => (int) $build->games_played, 'removed' => false];
                foreach (self::LEVELS as $level) {
                    $talent = $talents[$build->{$level}] ?? null;
                    $row[$level] = $talent?->toArray();
                    if (! $talent || $talent->status !== 'playable') {
                        $row['removed'] = true;
                    }
                }
                $row['win_rate'] = $this->chanceRate($chance[$key] ?? null);
                if ($allTimeChance !== null) {
                    $row['all_time'] = $this->chanceRate($allTimeChance[$key] ?? null);
                }

                return $row;
            })->values()->all();
        };

        return [
            'latest' => $present($latest, $latestChance, $latestAllTimeChance),
            'all' => $present($allTime, $allTimeChance, null),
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
            ->when($regions, fn ($query) => $query->whereIn($alias.'.region', $regions));
    }
}
