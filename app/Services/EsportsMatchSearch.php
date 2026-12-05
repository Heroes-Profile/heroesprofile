<?php

namespace App\Services;

use App\Models\Esports\Other\Series;
use App\Models\Map;
use App\Support\GameLength;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Replay Search's esports games from the leagues picked in its Esports filter: every league
 * but Nut Cup (and Heroes Lounge, which the Other pages leave out too), in the site's row shape.
 */
class EsportsMatchSearch
{
    /**
     * player_team: the player column teams.team_id joins on, as on the esports match pages.
     * url: the league's root for match and player links. versions: the replay table has game_version.
     */
    private const LEAGUES = [
        'NGS' => ['schema' => 'heroesprofile_ngs', 'name' => 'NGS', 'player_team' => 'team_name', 'url' => '/Esports/NGS', 'logo' => '/images/NGS/600-600-ngs_large.png', 'versions' => true],
        'CCL' => ['schema' => 'heroesprofile_ccl', 'name' => 'CCL', 'player_team' => 'team_id', 'url' => '/Esports/CCL', 'logo' => '/images/CCL/600-600-HHE_CCL_Logo_rectangle.png', 'versions' => true],
        'MastersClash' => ['schema' => 'heroesprofile_mcl', 'name' => 'Masters Clash', 'player_team' => 'team_name', 'url' => '/Esports/MastersClash', 'logo' => '/images/MCL/600-600-MCC_logo_2021.png', 'versions' => true],
        'hi' => ['schema' => 'heroesprofile_hi', 'name' => 'Heroes International', 'player_team' => 'team_id', 'url' => '/Esports/HeroesInternational', 'query' => '?tournament=main', 'logo' => '/images/HI/heroes_international.png', 'versions' => true],
        'hi_nc' => ['schema' => 'heroesprofile_hi_nc', 'name' => 'Nations Cup', 'player_team' => 'team_id', 'url' => '/Esports/HeroesInternational', 'query' => '?tournament=nationscup', 'logo' => '/images/HI/heroes_international.png', 'versions' => true],
        'Other' => ['schema' => 'heroesprofile_ml', 'name' => null, 'player_team' => 'team_id', 'url' => '/Esports/Other', 'logo' => null, 'versions' => false],
    ];

    private const EXCLUDED_SERIES = ['Nut Cup', 'Heroes Lounge'];

    public function __construct(private GlobalDataService $globalDataService) {}

    /** The Esports filter's options: each league, and each Other series by its own name ("Other:HGC") */
    public function options(): array
    {
        $leagues = collect(self::LEAGUES)->except('Other')->map(fn ($league, $key) => ['code' => $key, 'name' => $league['name']])->values();
        $series = Series::whereNotIn('name', self::EXCLUDED_SERIES)->orderBy('name')->pluck('name')
            ->map(fn ($name) => ['code' => 'Other:'.$name, 'name' => $name]);

        return $leagues->concat($series)->all();
    }

    /**
     * Up to $limit games from the picked leagues played before $before (null: from the newest), newest first.
     */
    public function search(Request $request, array $picked, ?string $before, int $limit): array
    {
        $found = collect();
        $series = collect($picked)->filter(fn ($code) => str_starts_with($code, 'Other:'))->map(fn ($code) => substr($code, 6))->values()->all();

        foreach (self::LEAGUES as $key => $league) {
            if ($key === 'Other' ? ! $series : ! in_array($key, $picked, true)) {
                continue;
            }

            $found = $found->concat($this->matchingReplays($key, $league, $request, $series, $before, $limit));
        }

        $found = $found->sortByDesc('game_date')->take($limit)->values();

        return $this->describe($found);
    }

    private function matchingReplays(string $key, array $league, Request $request, array $series, ?string $before, int $limit)
    {
        $s = $league['schema'];
        $gameMaps = $request['game_map'] ? Map::whereIn('name', (array) $request['game_map'])->pluck('map_id')->toArray() : null;
        $regionIds = $request['region'] ? $this->globalDataService->getRegionFilterValues((array) $request['region']) : null;
        $heroes = $request['heroes'];
        $players = collect($request['players'] ?? []);

        return DB::table($s.'.replay')
            ->select($s.'.replay.replayID', $s.'.replay.game_date')
            ->when($key === 'Other', fn ($query) => $query->addSelect($s.'.replay.series')->whereIn($s.'.replay.series', array_diff($series, self::EXCLUDED_SERIES)))
            ->when($before, fn ($query) => $query->where($s.'.replay.game_date', '<', $before))
            ->when($request['start_date'], fn ($query) => $query->where($s.'.replay.game_date', '>=', $request['start_date']))
            ->when($request['end_date'], fn ($query) => $query->where($s.'.replay.game_date', '<', Carbon::parse($request['end_date'])->addDay()->toDateString()))
            ->when($gameMaps, fn ($query) => $query->whereIn($s.'.replay.game_map', $gameMaps))
            // Other keeps its own region list, matched by name
            ->when($regionIds && $key !== 'Other', fn ($query) => $query->whereIn($s.'.replay.region', $regionIds))
            ->when($regionIds && $key === 'Other', function ($query) use ($s, $regionIds) {
                $names = collect($this->globalDataService->getRegionIDtoString())->only($regionIds)->values();

                return $query->whereIn($s.'.replay.region', DB::table($s.'.regions')->whereIn('name', $names)->select('region_id'));
            })
            ->when($heroes && count($heroes) > 1 && $request['heroes_match'] === 'all', function ($query) use ($s, $heroes) {
                foreach ($heroes as $hero) {
                    $query->whereExists(fn ($sub) => $sub->select(DB::raw(1))->from($s.'.player')
                        ->whereColumn($s.'.player.replayID', $s.'.replay.replayID')
                        ->where($s.'.player.hero', $hero));
                }
            }, function ($query) use ($s, $heroes) {
                $query->when($heroes, fn ($query) => $query->whereExists(fn ($sub) => $sub->select(DB::raw(1))->from($s.'.player')
                    ->whereColumn($s.'.player.replayID', $s.'.replay.replayID')
                    ->whereIn($s.'.player.hero', $heroes)));
            })
            ->when($players->isNotEmpty(), function ($query) use ($s, $key, $players, $request) {
                $matchesPlayer = fn ($q, $player) => $q->where($s.'.player.blizz_id', $player['blizz_id'])
                    ->when($key !== 'Other', fn ($q) => $q->where($s.'.replay.region', $player['region']));

                if ($request['players_match'] === 'all') {
                    foreach ($players as $player) {
                        $query->whereExists(fn ($sub) => $sub->select(DB::raw(1))->from($s.'.player')
                            ->whereColumn($s.'.player.replayID', $s.'.replay.replayID')
                            ->where(fn ($q) => $matchesPlayer($q, $player)));
                    }
                } else {
                    $query->whereExists(fn ($sub) => $sub->select(DB::raw(1))->from($s.'.player')
                        ->whereColumn($s.'.player.replayID', $s.'.replay.replayID')
                        ->where(function ($q) use ($players, $matchesPlayer) {
                            foreach ($players as $player) {
                                $q->orWhere(fn ($inner) => $matchesPlayer($inner, $player));
                            }
                        }));
                }
            })
            ->orderByDesc($s.'.replay.game_date')
            ->limit($limit)
            ->get()
            ->map(fn ($replay) => (object) ['league' => $key, 'replayID' => $replay->replayID, 'game_date' => $replay->game_date, 'series' => $replay->series ?? null]);
    }

    /** The search's row shape, plus the league's name, logo and links */
    private function describe($found): array
    {
        if ($found->isEmpty()) {
            return [];
        }

        $maps = Map::all()->keyBy('map_id');
        $heroes = $this->globalDataService->getHeroes()->keyBy('id');
        $regions = $this->globalDataService->getRegionIDtoString();
        $seriesIcons = Series::pluck('icon', 'name');
        $rows = [];

        foreach ($found->groupBy('league') as $key => $games) {
            $league = self::LEAGUES[$key];
            $s = $league['schema'];
            $ids = $games->pluck('replayID')->all();

            $replays = DB::table($s.'.replay')
                ->whereIn($s.'.replay.replayID', $ids)
                ->when($key === 'Other', fn ($query) => $query->leftJoin($s.'.regions', $s.'.regions.region_id', '=', $s.'.replay.region')->addSelect($s.'.regions.name AS region_name'))
                ->addSelect($s.'.replay.replayID', $s.'.replay.game_date', $s.'.replay.game_map', $s.'.replay.game_length', $s.'.replay.region')
                ->when($league['versions'], fn ($query) => $query->addSelect($s.'.replay.game_version'))
                ->get()
                ->keyBy('replayID');

            $players = DB::table($s.'.player')
                ->leftJoin($s.'.battletags', $s.'.battletags.player_id', '=', $s.'.player.battletag')
                ->leftJoin($s.'.teams', $s.'.teams.team_id', '=', $s.'.player.'.$league['player_team'])
                ->leftJoin($s.'.scores', function ($join) use ($s) {
                    $join->on($s.'.scores.replayID', '=', $s.'.player.replayID')
                        ->on($s.'.scores.battletag', '=', $s.'.player.battletag');
                })
                ->whereIn($s.'.player.replayID', $ids)
                ->get([
                    $s.'.player.replayID',
                    $s.'.player.blizz_id',
                    $s.'.player.hero',
                    $s.'.player.team',
                    $s.'.player.winner',
                    $s.'.player.hero_level',
                    $s.'.battletags.battletag',
                    $s.'.teams.team_name',
                    $s.'.scores.kills',
                    $s.'.scores.deaths',
                    $s.'.scores.assists',
                ])
                // One row per player, should a team have several rows in teams
                ->unique(fn ($player) => $player->replayID.'|'.$player->blizz_id)
                ->groupBy('replayID');

            foreach ($games as $game) {
                $replay = $replays[$game->replayID] ?? null;
                if (! $replay) {
                    continue;
                }

                $replayPlayers = $players[$game->replayID] ?? collect();
                $root = $key === 'Other' ? $league['url'].'/'.rawurlencode($game->series) : $league['url'];
                $query = $league['query'] ?? '';

                $rows[] = [
                    'key' => $key.'-'.$game->replayID,
                    'replayID' => $game->replayID,
                    'game_date' => $replay->game_date,
                    'game_type' => null,
                    'league' => [
                        'name' => $league['name'] ?? $game->series,
                        'logo' => $league['logo'] ?? '/images/EsportOther/'.($seriesIcons[$game->series] ?? 'heroesprofilelogo.png'),
                        'url' => $root.'/Match/Single/'.$game->replayID.$query,
                    ],
                    'game_map' => $maps[$replay->game_map] ?? null,
                    'game_length' => GameLength::played($replay->game_length, null),
                    'region' => $key === 'Other' ? $replay->region_name : ($regions[$replay->region] ?? null),
                    'game_version' => $replay->game_version ?? null,
                    'winner' => $replayPlayers->firstWhere('winner', 1)?->team,
                    'downloadable' => false,
                    'heroes' => [
                        $replayPlayers->where('team', 0)->map(fn ($player) => $heroes[$player->hero] ?? null)->filter()->values(),
                        $replayPlayers->where('team', 1)->map(fn ($player) => $heroes[$player->hero] ?? null)->filter()->values(),
                    ],
                    'team_names' => [
                        $replayPlayers->firstWhere('team', 0)?->team_name,
                        $replayPlayers->firstWhere('team', 1)?->team_name,
                    ],
                    // The same fields as the site's players, linking to the league's player pages
                    'players' => $replayPlayers->groupBy('team')->map(fn ($team) => $team->map(function ($player) use ($heroes, $root, $query) {
                        $battletag = explode('#', (string) $player->battletag)[0];

                        return [
                            'battletag' => $battletag,
                            'blizz_id' => $player->blizz_id,
                            'hero' => $heroes[$player->hero] ?? null,
                            'team' => $player->team,
                            'hero_level' => $player->hero_level,
                            'party' => null,
                            'check' => false,
                            'url' => $root.'/Player/'.rawurlencode($battletag).'/'.$player->blizz_id.$query,
                        ];
                    })->values())->all(),
                    'totals' => collect([0, 1])->mapWithKeys(fn ($team) => [$team => [
                        'kills' => (int) $replayPlayers->where('team', $team)->sum('kills'),
                        'deaths' => (int) $replayPlayers->where('team', $team)->sum('deaths'),
                        'assists' => (int) $replayPlayers->where('team', $team)->sum('assists'),
                    ]])->all(),
                ];
            }
        }

        return collect($rows)->sortByDesc('game_date')->values()->all();
    }
}
