<?php

namespace App\Support;

/**
 * What the uploader's Draft tab says beside the Drafter's suggestions: each hero's win rate, why it suits this draft,
 * what the teams are made of, and the map's best heroes still free. The order stays the Drafter's (DraftSuggestions).
 */
final class DraftAdvice
{
    private const SUGGESTIONS = 3;

    // Reasons shown under a suggestion
    private const REASONS = 2;

    // A pair of heroes is worth naming from this many points on
    private const PAIR_POINTS = 1.0;

    // A team is judged from this many picks on
    private const TEAM_PICKS = 2;

    // This many divers make a dive team
    private const DIVERS = 2;

    // "31% banned" from this ban rate on
    private const BAN_RATE = 10;

    // The map's best heroes are picked in at least this many percent of its games, over this many games
    private const BEST_HEROES = 5;

    private const BEST_PICK_RATE = 2;

    private const BEST_GAMES = 100;

    /** @var array<int, array{short_name: string, new_role: ?string}> */
    private array $heroes = [];

    /** @var array<int, array> hero id => global hero stats row on the map */
    private array $stats = [];

    /**
     * @param  iterable  $heroes  Hero models or arrays with id, short_name and new_role.
     * @param  array  $statsRows  Global Hero Stats' rows for the map.
     * @param  array<int, float>  $strength  The Drafter's adjusted win rates for the map (DraftHeroStrength).
     * @param  array  $matchups  DraftMatchups' effects.
     * @param  array<int, array<int, string>>  $playstyles  hero id => tags (HeroPlaystyles).
     */
    public function __construct(
        private DraftSuggestions $draft,
        iterable $heroes,
        array $statsRows,
        private array $strength,
        private array $matchups,
        private array $playstyles,
    ) {
        foreach ($heroes as $hero) {
            $this->heroes[(int) $hero['id']] = ['short_name' => $hero['short_name'], 'new_role' => $hero['new_role'] ?? null];
        }
        foreach ($statsRows as $row) {
            $this->stats[(int) $row['hero_id']] = $row;
        }
    }

    public function toArray(): array
    {
        return $this->draft->step() + [
            // Null when your team has none of them left
            'picks' => $this->suggested(ban: false),
            'bans' => $this->suggested(ban: true),
            'composition' => $this->composition(),
            'best_on_map' => $this->bestOnMap(),
        ];
    }

    private function suggested(bool $ban): ?array
    {
        $suggestions = $this->draft->nextSuggestions($ban);
        if ($suggestions === null) {
            return null;
        }

        $top = array_slice(array_values(array_filter($suggestions, fn ($hero) => $hero['value'] > 0 && empty($hero['unavailable']))), 0, self::SUGGESTIONS);

        return $this->withRates(array_column($top, 'id'), fn ($heroId, $index) => [
            'draft_value' => (int) round($top[$index]['value']),
            'reasons' => $ban ? $this->banReasons($heroId) : $this->pickReasons($heroId),
        ]);
    }

    /**
     * Like is compared with like, as on the Drafter: adjusted win rates only when every hero shown has one.
     *
     * @param  array<int, int>  $heroIds
     */
    private function withRates(array $heroIds, ?callable $more = null): array
    {
        $adjusted = $heroIds !== [] && array_diff($heroIds, array_keys($this->strength)) === [];
        $rows = [];
        foreach ($heroIds as $index => $heroId) {
            $rows[] = [
                'short_name' => $this->heroes[$heroId]['short_name'],
                'win_rate' => $adjusted ? (float) $this->strength[$heroId] : $this->winRate($heroId),
            ] + ($more ? $more($heroId, $index) : []);
        }

        return ['adjusted' => $adjusted, 'heroes' => $rows];
    }

    private function winRate(int $heroId): ?float
    {
        return ($this->stats[$heroId]['games_played'] ?? 0) > 0 ? (float) $this->stats[$heroId]['win_rate'] : null;
    }

    private function pickReasons(int $heroId): array
    {
        $yours = $this->draft->teamPicks('team1');
        $reasons = [
            $this->pairReason('counters', 'enemy', $heroId, $this->draft->teamPicks('team2')),
            $this->pairReason('with', 'ally', $heroId, $yours),
        ];

        if (count($yours) >= self::TEAM_PICKS) {
            $role = $this->heroes[$heroId]['new_role'];
            $reasons[] = in_array($role, ['Tank', 'Bruiser'], true) && ! $this->hasRole($yours, ['Tank', 'Bruiser']) ? ['type' => 'fills_frontline'] : null;
            $reasons[] = $role === 'Healer' && ! $this->hasRole($yours, ['Healer']) ? ['type' => 'fills_healer'] : null;
            $reasons[] = $this->is('WaveClearer', $heroId) && ! $this->anyIs('WaveClearer', $yours) ? ['type' => 'adds_waveclear'] : null;
        }

        return $this->firstReasons($reasons);
    }

    // A ban takes the hero from the enemy
    private function banReasons(int $heroId): array
    {
        $yours = $this->draft->teamPicks('team1');
        $enemies = $this->draft->teamPicks('team2');
        $against = array_sum(array_map(fn ($other) => $this->matchups['enemy'][$heroId][$other] ?? 0, $yours));

        $counters = $this->pairReason('counters', 'enemy', $heroId, $yours);
        $banRate = $this->stats[$heroId]['ban_rate'] ?? 0;

        return $this->firstReasons([
            count($yours) >= self::TEAM_PICKS && $counters === null && $against >= self::PAIR_POINTS ? ['type' => 'strong_vs_team'] : null,
            $counters,
            $this->isDive($enemies) && $this->is('Diver', $heroId) ? ['type' => 'fits_dive'] : null,
            $this->pairReason('with', 'ally', $heroId, $enemies),
            $banRate >= self::BAN_RATE ? ['type' => 'banned', 'percent' => (int) round($banRate)] : null,
        ]);
    }

    private function firstReasons(array $reasons): array
    {
        return array_slice(array_values(array_filter($reasons)), 0, self::REASONS);
    }

    // The one of $others this hero does best with or against
    private function pairReason(string $type, string $side, int $heroId, array $others): ?array
    {
        $effects = array_intersect_key($this->matchups[$side][$heroId] ?? [], array_flip($others));
        if ($effects === [] || max($effects) < self::PAIR_POINTS) {
            return null;
        }
        $points = max($effects);

        return ['type' => $type, 'hero' => $this->heroes[array_search($points, $effects)]['short_name'], 'points' => (float) $points];
    }

    /** Your team's roles so far with the first hero in each, what it still lacks, and what the enemy is up to. */
    private function composition(): array
    {
        $yours = $this->draft->teamPicks('team1');
        $roles = [];
        foreach ($yours as $heroId) {
            $role = $this->heroes[$heroId]['new_role'] ?? null;
            if ($role !== null && ! isset($roles[$role])) {
                $roles[$role] = ['role' => $role, 'short_name' => $this->heroes[$heroId]['short_name']];
            }
        }

        $missing = [];
        if (count($yours) >= self::TEAM_PICKS) {
            $missing = array_keys(array_filter([
                'tank' => ! isset($roles['Tank']),
                'healer' => ! isset($roles['Healer']),
                'waveclear' => ! $this->anyIs('WaveClearer', $yours),
            ]));
        }

        return [
            'roles' => array_values($roles),
            'missing' => $missing,
            'enemy_dive' => $this->isDive($this->draft->teamPicks('team2')),
        ];
    }

    private function bestOnMap(): array
    {
        // Ten heroes a game
        $games = array_sum(array_column($this->stats, 'games_played')) / 10;
        $free = array_filter($this->stats, fn ($row, $heroId) => isset($this->heroes[$heroId]) && ! $this->draft->isTaken($heroId)
            && $row['games_played'] >= max(self::BEST_GAMES, $games * self::BEST_PICK_RATE / 100), ARRAY_FILTER_USE_BOTH);

        $rated = array_intersect_key($this->strength, $free);
        $rates = count($rated) >= self::BEST_HEROES ? $rated : array_map(fn ($row) => (float) $row['win_rate'], $free);
        arsort($rates);

        return $this->withRates(array_slice(array_keys($rates), 0, self::BEST_HEROES));
    }

    private function hasRole(array $heroIds, array $roles): bool
    {
        return array_filter($heroIds, fn ($heroId) => in_array($this->heroes[$heroId]['new_role'] ?? null, $roles, true)) !== [];
    }

    private function isDive(array $heroIds): bool
    {
        return count(array_filter($heroIds, fn ($heroId) => $this->is('Diver', $heroId))) >= self::DIVERS;
    }

    private function anyIs(string $tag, array $heroIds): bool
    {
        return array_filter($heroIds, fn ($heroId) => $this->is($tag, $heroId)) !== [];
    }

    private function is(string $tag, int $heroId): bool
    {
        return in_array($tag, $this->playstyles[$heroId] ?? [], true);
    }
}
