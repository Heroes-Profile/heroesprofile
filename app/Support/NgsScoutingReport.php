<?php

namespace App\Support;

use App\Models\Map;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * What one NGS team picks, bans and plays over a season, for a team about to face them. Rates pulled toward an average
 * (settled) keep a hero or map with one lucky game from the top of a list; the rates shown are the plain ones.
 */
class NgsScoutingReport
{
    private const SCHEMA = 'heroesprofile_ngs';

    /** Games a rate is pulled toward its average by */
    private const SETTLE_GAMES = 4;

    /** A map suggestion needs this much between the two teams' settled win rates */
    private const MAP_EDGE = 0.1;

    /** and this many games on it between them */
    private const MAP_GAMES = 3;

    /** A player who relies on one or two heroes plays them in this share of at least this many games */
    private const RELIES_SHARE = 0.6;

    private const RELIES_GAMES = 5;

    /** @var Collection<int, array> their games, newest first */
    private Collection $games;

    private Collection $heroes;

    private Collection $maps;

    private array $teams;

    public function __construct(private string $team, private int $season, private ?string $division, Collection $heroes)
    {
        $this->heroes = $heroes->keyBy('id');
        $this->maps = Map::all()->keyBy('map_id');
        $this->teams = DB::table(self::SCHEMA.'.teams')->where('team_name', $team)->where('season', $season)
            ->when($division, fn ($query) => $query->where('division', $division))->get()->all();
        $this->games = $this->loadGames();
    }

    /** Their accounts, for what they've been playing elsewhere: [[blizz_id, region], ...] */
    public function accounts(): array
    {
        return $this->games->flatMap(fn ($game) => $game['players']->map(fn ($player) => [(int) $player->blizz_id, $game['region']]))->unique(fn ($account) => implode('|', $account))->values()->all();
    }

    public function toArray(?self $mine): array
    {
        $image = $this->teams[0]->image ?? null;

        return [
            'team' => $this->team,
            'image' => $image && str_starts_with($image, 'https://s3.amazonaws.com/ngs-image-storage/') && ! str_contains($image, 'undefined')
                ? 'https://s3.amazonaws.com/ngs-image-storage/'.urlencode(substr($image, strlen('https://s3.amazonaws.com/ngs-image-storage/'))) : null,
            'season' => $this->season,
            'division' => $this->division ?? ($this->teams[0]->division ?? null),
            'mine' => $mine?->team,
            'games' => $this->games->count(),
            'overview' => $this->overview(),
            'targets' => $this->targets(),
            'bans' => ['by' => $this->bans('bans'), 'against' => $this->bans('enemy_bans')],
            'draft' => $this->draft(),
            'players' => $this->players(),
            'maps' => $this->mapRows($mine),
            'beat' => $this->beat(),
        ];
    }

    private function loadGames(): Collection
    {
        if (! $this->teams) {
            return collect();
        }
        $ids = array_map(fn ($team) => (string) $team->team_id, $this->teams);
        $sides = DB::table(self::SCHEMA.'.player')->whereIn('team_name', $ids)->pluck('team', 'replayID');
        $replays = $sides->keys();
        $players = DB::table(self::SCHEMA.'.player')->join(self::SCHEMA.'.battletags', 'battletags.player_id', '=', 'player.battletag')
            ->whereIn('player.replayID', $replays)
            ->get(['player.replayID', 'player.blizz_id', 'player.hero', 'player.team', 'player.winner', 'battletags.battletag'])->groupBy('replayID');
        $bans = DB::table(self::SCHEMA.'.replay_bans')->whereIn('replayID', $replays)->where('hero', '>', 0)->get(['replayID', 'team', 'hero'])->groupBy('replayID');
        $draft = DB::table(self::SCHEMA.'.replay_draft_order')->whereIn('replayID', $replays)->where('hero', '>', 0)->orderBy('pick_number')
            ->get(['replayID', 'type', 'hero'])->groupBy('replayID');

        return DB::table(self::SCHEMA.'.replay')->whereIn('replayID', $replays)->orderByDesc('game_date')->get()
            ->filter(fn ($replay) => isset($players[$replay->replayID]))
            ->map(function ($replay) use ($sides, $players, $bans, $draft) {
                $side = (int) $sides[$replay->replayID];
                [$own, $enemies] = $players[$replay->replayID]->partition(fn ($player) => (int) $player->team === $side);
                $banned = $bans[$replay->replayID] ?? collect();
                // Older games don't have the names on the sides the players were on, and the map bans go with the names
                $named = array_search($this->team, [$replay->team_0_name, $replay->team_1_name], true);
                $named = $named === false ? $side : $named;

                return [
                    'replayID' => $replay->replayID,
                    'date' => $replay->game_date,
                    'length' => GameLength::played($replay->game_length, null),
                    'region' => (int) $replay->region,
                    'round' => $replay->round,
                    'opponent' => $named === 0 ? $replay->team_1_name : $replay->team_0_name,
                    'opponent_division' => $named === 0 ? $replay->division_1 : $replay->division_0,
                    'map' => (int) $replay->game_map,
                    'won' => (int) $own->first()->winner === 1,
                    // -1 when it isn't known
                    'first_pick' => in_array((int) ($replay->first_pick ?? -1), [0, 1], true) ? (int) $replay->first_pick === $side : null,
                    'players' => $own->values(),
                    'heroes' => $own->pluck('hero')->map(fn ($hero) => (int) $hero)->all(),
                    'enemies' => $enemies->pluck('hero')->map(fn ($hero) => (int) $hero)->all(),
                    'bans' => $banned->where('team', $side)->pluck('hero')->map(fn ($hero) => (int) $hero)->unique()->all(),
                    'enemy_bans' => $banned->where('team', 1 - $side)->pluck('hero')->map(fn ($hero) => (int) $hero)->unique()->all(),
                    'map_bans' => array_filter(array_map('intval', [$replay->{"team_{$named}_map_ban"}, $replay->{"team_{$named}_map_ban_2"}])),
                    'draft' => ($draft[$replay->replayID] ?? collect())->all(),
                ];
            })->values();
    }

    private function record(Collection $games): array
    {
        $wins = $games->where('won', true)->count();

        return ['games' => $games->count(), 'wins' => $wins, 'win_rate' => $games->count() ? round($wins / $games->count() * 100, 2) : null];
    }

    private function settled(int $wins, int $games, float $average = 0.5): float
    {
        return ($wins + self::SETTLE_GAMES * $average) / ($games + self::SETTLE_GAMES);
    }

    private function average(): float
    {
        return $this->games->count() ? $this->games->where('won', true)->count() / $this->games->count() : 0.5;
    }

    private function overview(): array
    {
        $matches = collect($this->matches());

        return [
            ...$this->record($this->games),
            'matches_won' => $matches->filter(fn ($match) => $match['wins'] > $match['losses'])->count(),
            'matches_lost' => $matches->filter(fn ($match) => $match['wins'] < $match['losses'])->count(),
            'last' => $this->games->take(10)->map(fn ($game) => ['replayID' => $game['replayID'], 'won' => $game['won'], 'opponent' => $game['opponent'], 'map' => $this->map($game['map'])])->all(),
            'length' => (int) round($this->games->avg('length') ?? 0),
            'length_won' => (int) round($this->games->where('won', true)->avg('length') ?? 0),
            'length_lost' => (int) round($this->games->where('won', false)->avg('length') ?? 0),
            'first_pick' => $this->record($this->games->where('first_pick', '===', true)),
            'second_pick' => $this->record($this->games->where('first_pick', '===', false)),
        ];
    }

    /** What to ban: how often they pick a hero when nobody banned it, times how often they win with it */
    private function targets(): array
    {
        return $this->games->flatMap(fn ($game) => $game['heroes'])->countBy()->filter(fn ($picked) => $picked > 1)->map(function ($picked, $hero) {
            $with = $this->games->filter(fn ($game) => in_array($hero, $game['heroes'], true));
            $banned = $this->games->filter(fn ($game) => in_array($hero, $game['enemy_bans'], true))->count();
            $open = $this->games->reject(fn ($game) => in_array($hero, [...$game['bans'], ...$game['enemy_bans']], true) || in_array($hero, $game['enemies'], true))->count();

            return [
                'hero' => $this->heroes[$hero],
                ...$this->record($with),
                'open' => $open,
                'banned_against' => $banned,
                'players' => $with->map(fn ($game) => $this->name($game['players']->firstWhere('hero', $hero)->battletag))->countBy()->sortDesc()->all(),
                'score' => $picked / max($open, 1) * $this->settled($with->where('won', true)->count(), $picked, $this->average()),
            ];
        })->sortByDesc('score')->take(10)->values()->all();
    }

    private function bans(string $whose): array
    {
        return $this->games->flatMap(fn ($game) => $game[$whose])->countBy()->sortDesc()->take(10)
            ->map(fn ($count, $hero) => ['hero' => $this->heroes[$hero], 'games' => $count, 'of' => $this->games->count(), 'rate' => round($count / $this->games->count() * 100, 2)])->values()->all();
    }

    /**
     * Their own bans and picks in order, by the hero's team in the game's bans or players: a ban's row says no more than
     * the hero. Empty for games whose replay had no draft.
     */
    private function draft(): array
    {
        $drafted = $this->games->filter(fn ($game) => $game['draft']);
        $slots = [];
        foreach ($drafted as $game) {
            $turn = ['ban' => 0, 'pick' => 0];
            foreach ($game['draft'] as $row) {
                $kind = (int) $row->type === 0 ? 'ban' : 'pick';
                if (in_array((int) $row->hero, $game[$kind === 'ban' ? 'bans' : 'heroes'], true)) {
                    $slots[$kind][++$turn[$kind]][] = ['hero' => (int) $row->hero, 'won' => $game['won']];
                }
            }
        }
        $rows = [];
        foreach (['ban', 'pick'] as $kind) {
            foreach ($slots[$kind] ?? [] as $number => $taken) {
                $rows[] = ['kind' => $kind, 'number' => $number, 'games' => count($taken),
                    'heroes' => collect($taken)->groupBy('hero')->sortByDesc(fn ($rows) => $rows->count())->take(5)
                        ->map(fn ($rows, $hero) => ['hero' => $this->heroes[$hero], ...$this->record($rows)])->values()->all()];
            }
        }

        return ['games' => $drafted->count(), 'rows' => $rows];
    }

    private function players(): array
    {
        return $this->games->flatMap(fn ($game) => $game['players']->map(fn ($player) => ['won' => $game['won'], 'date' => $game['date'], 'region' => $game['region'], 'player' => $player]))
            ->groupBy(fn ($row) => $row['player']->blizz_id)->map(function ($rows) {
                $heroes = $rows->groupBy(fn ($row) => $row['player']->hero)->map(fn ($games, $hero) => ['hero' => $this->heroes[$hero], ...$this->record($games)])
                    ->sortBy([['games', 'desc'], ['wins', 'desc']])->values();
                $few = $rows->count() < self::RELIES_GAMES ? null : collect([1, 2])->first(fn ($count) => $heroes->take($count)->sum('games') >= self::RELIES_SHARE * $rows->count());

                return [
                    'battletag' => $this->name($rows->first()['player']->battletag),
                    'blizz_id' => (int) $rows->first()['player']->blizz_id,
                    'region' => $rows->first()['region'],
                    ...$this->record($rows),
                    'last_played' => $rows->max('date'),
                    'role' => $rows->countBy(fn ($row) => $this->heroes[$row['player']->hero]->new_role)->sortDesc()->keys()->first(),
                    'different_heroes' => $heroes->count(),
                    'relies_on' => $few ? $heroes->take($few)->pluck('hero')->all() : [],
                    'heroes' => $heroes->take(5)->all(),
                ];
            })->sortByDesc('games')->values()->all();
    }

    /** Their games on each map, how many matches they banned it in, and with your team's: ban it or aim for it */
    private function mapRows(?self $mine): array
    {
        $matches = $this->games->groupBy(fn ($game) => $this->match($game));
        $bans = $matches->flatMap(fn ($games) => $games->flatMap(fn ($game) => $game['map_bans'])->unique()->values())->countBy();
        $played = fn (?self $report, int $map) => $this->record($report ? $report->games->where('map', $map) : collect());

        return collect([...$this->games->pluck('map'), ...$bans->keys(), ...($mine?->games->pluck('map') ?? [])])->unique()->filter(fn ($map) => isset($this->maps[$map]))->map(function ($map) use ($bans, $matches, $mine, $played) {
            [$theirs, $ours] = [$played($this, $map), $played($mine, $map)];
            $edge = $this->settled($ours['wins'], $ours['games']) - $this->settled($theirs['wins'], $theirs['games']);

            return [
                'map' => $this->map($map),
                ...$theirs,
                'bans' => $bans[$map] ?? 0,
                'matches' => $matches->count(),
                'mine' => $mine ? $ours : null,
                'edge' => round($edge, 4),
                'advice' => ! $mine || abs($edge) < self::MAP_EDGE || $theirs['games'] + $ours['games'] < self::MAP_GAMES ? null : ($edge > 0 ? 'aim' : 'ban'),
            ];
        })->sortBy([[fn ($a, $b) => $mine ? $b['edge'] <=> $a['edge'] : $b['games'] <=> $a['games']], fn ($a, $b) => $a['map']['name'] <=> $b['map']['name']])->values()->all();
    }

    /** The enemy heroes they win least against, and the games they lost last */
    private function beat(): array
    {
        $faced = $this->games->flatMap(fn ($game) => array_map(fn ($hero) => ['hero' => $hero, 'won' => ! $game['won']], $game['enemies']))->groupBy('hero');

        return [
            // Only those that beat them more than the average enemy hero does
            'heroes' => $faced->filter(fn ($rows) => $rows->count() > 1)->map(fn ($rows, $hero) => ['hero' => $this->heroes[$hero], ...$this->record($rows)])
                ->filter(fn ($row) => 1 - $this->average() < $row['wins'] / $row['games'])
                ->sortByDesc(fn ($row) => $this->settled($row['wins'], $row['games'], 1 - $this->average()))->take(10)->values()->all(),
            'losses' => $this->games->where('won', false)->take(6)->map(fn ($game) => [
                'replayID' => $game['replayID'], 'date' => $game['date'], 'length' => $game['length'], 'map' => $this->map($game['map']), 'opponent' => $game['opponent'],
                'enemies' => array_map(fn ($hero) => $this->heroes[$hero], $game['enemies']), 'heroes' => array_map(fn ($hero) => $this->heroes[$hero], $game['heroes']),
            ])->values()->all(),
        ];
    }

    /** One series against one team */
    private function match(array $game): string
    {
        return $game['round'].'|'.$game['opponent'];
    }

    private function matches(): array
    {
        return $this->games->groupBy(fn ($game) => $this->match($game))->map(fn ($games) => [
            'opponent' => $games->first()['opponent'], 'division' => $games->first()['opponent_division'], 'round' => $games->first()['round'], 'date' => $games->first()['date'],
            'wins' => $games->where('won', true)->count(), 'losses' => $games->where('won', false)->count(),
        ])->values()->all();
    }

    /** A map as its picture and name need it */
    private function map(int $id): ?array
    {
        $map = $this->maps[$id] ?? null;

        return $map ? ['name' => $map->name, 'sanitized_map_name' => $map->sanitized_map_name] : null;
    }

    private function name(string $battletag): string
    {
        return explode('#', $battletag)[0];
    }
}
