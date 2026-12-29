<?php

namespace App\Support;

/**
 * The Drafter's ban and pick suggestions for one step of a Storm League draft: HP Draft Value scores every hero
 * from how often it's taken at this step, scaled so the best is 100. Used by the Drafter page and the uploader's
 * overlay, so both always agree.
 *
 * Bans 1-4 score estimated bans, the first two picks influence, and everything after games in the most played
 * composition that still fits the team's roles. Each is weighted by the hero's share of its picks in that phase
 * that came at this step.
 */
final class DraftSuggestions
{
    public const PICK_ORDER_TEAM1_FIRST = [
        'team1-ban1', 'team2-ban1', 'team1-ban2', 'team2-ban2',
        'team1-pick1', 'team2-pick1', 'team2-pick2', 'team1-pick2', 'team1-pick3',
        'team2-ban3', 'team1-ban3',
        'team2-pick3', 'team2-pick4', 'team1-pick4', 'team1-pick5', 'team2-pick5',
    ];

    // Pick numbers belonging to the first and second picking team
    private const FIRST_TEAM_PICKS = [4, 7, 8, 13, 14];

    private const SECOND_TEAM_PICKS = [5, 6, 11, 12, 15];

    // Pick positions each phase's draft order rate is normalised over
    private const BAN_POSITIONS = [0, 1, 2, 3];

    private const INITIAL_POSITIONS = [4, 5, 6, 7, 8, 11, 12, 13, 14, 15];

    private const COMPOSITION_POSITIONS = [4, 5, 6, 7, 8, 9, 10, 11, 12, 13, 14, 15];

    private const CHO = 11;

    private const GALL = 18;

    /** @var array<int, array{id: int, short_name: string, new_role: ?string}> in board order */
    private array $heroes;

    /** @var array<int, array> hero id => global hero stats row */
    private array $heroStats;

    private float $totalGames;

    /** @var array<int, array<int, float>> pick number => hero id => times taken there */
    private array $draftOrder;

    /** @var array<int|string, array{roles: array, games: float, heroes: array}> */
    private array $compositions;

    /** @var array<int, string> */
    private array $pickOrder;

    /** @var array<int, ?int> the draft so far, a skipped ban as null */
    private array $picks = [];

    // A later step being scored with the draft as it is; null for the step it's at
    private ?int $laterStep = null;

    /**
     * @param  iterable  $heroes  Hero models or arrays with id, short_name and new_role, in board order.
     * @param  array  $heroStatsRows  Global Hero Stats' rows (hero_id, games_played, influence, ban_rate, win_rate, confidence_interval).
     * @param  array  $draftOrder  The Drafter's draft-order data.
     * @param  array  $compositions  The Drafter's composition data.
     * @param  bool  $enemyFirst  The enemy (team2) bans and picks first.
     * @param  array<int, string>  $draft  The steps so far as short names, '-' for a skipped ban, as in the page's URL.
     */
    public function __construct(iterable $heroes, array $heroStatsRows, array $draftOrder, array $compositions, bool $enemyFirst, array $draft)
    {
        $this->heroes = [];
        foreach ($heroes as $hero) {
            $this->heroes[(int) $hero['id']] = [
                'id' => (int) $hero['id'],
                'short_name' => $hero['short_name'],
                'new_role' => $hero['new_role'] ?? null,
            ];
        }

        $this->heroStats = [];
        $games = 0;
        foreach ($heroStatsRows as $row) {
            $row = (array) $row;
            $this->heroStats[(int) $row['hero_id']] = $row;
            $games += $row['games_played'] ?? 0;
        }
        $this->totalGames = $games / 10;

        $this->draftOrder = [];
        foreach ($draftOrder as $pick => $counts) {
            foreach ((array) $counts as $heroId => $count) {
                $this->draftOrder[(int) $pick][(int) $heroId] = (float) $count;
            }
        }

        $this->compositions = array_map(fn ($composition) => (array) $composition, $compositions);

        $this->pickOrder = $enemyFirst
            ? array_map(fn ($slot) => str_starts_with($slot, 'team1') ? str_replace('team1', 'team2', $slot) : str_replace('team2', 'team1', $slot), self::PICK_ORDER_TEAM1_FIRST)
            : self::PICK_ORDER_TEAM1_FIRST;

        $this->applyDraft($draft);
    }

    /** The step: where the draft is, and every hero scored for it, best first. */
    public function toArray(): array
    {
        return $this->step() + ['suggestions' => $this->suggestions()];
    }

    /** @return array{current_pick: int, is_ban_step: bool, complete: bool} */
    public function step(): array
    {
        return [
            'current_pick' => $this->currentPick(),
            'is_ban_step' => $this->isBanStep(),
            'complete' => $this->draftComplete(),
        ];
    }

    /**
     * Every hero scored for your team's (team1's) next ban or pick, this step or a later one, with the draft as it is
     * now; null when it has none left.
     */
    public function nextSuggestions(bool $ban): ?array
    {
        foreach (array_slice($this->pickOrder, $this->currentPick(), null, true) as $step => $slot) {
            if (str_starts_with($slot, $ban ? 'team1-ban' : 'team1-pick')) {
                $this->laterStep = $step;
                try {
                    return $this->suggestions();
                } finally {
                    $this->laterStep = null;
                }
            }
        }

        return null;
    }

    /** @return array<int, int> a team's picks so far, team1 being yours */
    public function teamPicks(string $team): array
    {
        return array_values(array_filter($this->picks,
            fn ($heroId, $step) => $heroId !== null && str_starts_with($this->pickOrder[$step] ?? '', $team.'-pick'), ARRAY_FILTER_USE_BOTH));
    }

    /** @return array<int, array> */
    public function suggestions(): array
    {
        if ($this->draftComplete()) {
            return [];
        }

        $pick = $this->currentPick();
        $list = $pick <= 3 ? $this->banSuggestions() : ($pick <= 5 ? $this->initialSuggestions() : $this->compositionSuggestions());
        usort($list, fn ($a, $b) => $b['value'] <=> $a['value']);

        return array_map(fn ($hero) => $this->isExcluded($hero['id']) ? $hero + ['unavailable' => true] : $hero, $list);
    }

    // Anything that doesn't fit (an unknown or repeated hero, a skipped pick) ends the draft there
    private function applyDraft(array $draft): void
    {
        $byShortName = array_column($this->heroes, 'id', 'short_name');
        foreach ($draft as $name) {
            if ($this->draftComplete()) {
                break;
            }
            if ($name === '-') {
                if (! $this->isBanStep()) {
                    break;
                }
                $this->picks[] = null;

                continue;
            }
            $heroId = $byShortName[$name] ?? null;
            if ($heroId === null || $this->isExcluded($heroId)) {
                break;
            }
            $this->addPick($heroId);
        }
    }

    // Picking either half of Cho'gall fills the team's next slot with the other half
    private function addPick(int $heroId): void
    {
        $pairPick = ! $this->isBanStep() && ($heroId === self::CHO || $heroId === self::GALL);
        $this->picks[] = $heroId;
        if ($pairPick) {
            $this->picks[] = $heroId === self::CHO ? self::GALL : self::CHO;
        }
    }

    private function currentPick(): int
    {
        return $this->laterStep ?? count($this->picks);
    }

    private function draftComplete(): bool
    {
        return $this->currentPick() >= count($this->pickOrder);
    }

    private function isBanStep(): bool
    {
        return str_contains($this->pickOrder[$this->currentPick()] ?? '', '-ban');
    }

    private function currentTeam(): string
    {
        return str_starts_with($this->pickOrder[$this->currentPick()] ?? '', 'team1') ? 'team1' : 'team2';
    }

    private function hasDoublePick(): bool
    {
        $nextSlot = $this->pickOrder[$this->currentPick() + 1] ?? null;

        return ! $this->isBanStep() && $nextSlot !== null && str_starts_with($nextSlot, $this->currentTeam().'-pick');
    }

    /** @return array<int, int> */
    private function pickedIds(): array
    {
        return array_values(array_filter($this->picks, fn ($heroId) => $heroId !== null));
    }

    // Picked or banned, or the other half of a Cho'gall that's gone
    public function isTaken(int $heroId): bool
    {
        $picked = $this->pickedIds();
        if (in_array($heroId, $picked, true)) {
            return true;
        }

        return ($heroId === self::CHO || $heroId === self::GALL) && (in_array(self::CHO, $picked, true) || in_array(self::GALL, $picked, true));
    }

    private function isExcluded(int $heroId): bool
    {
        return $this->isTaken($heroId) || (($heroId === self::CHO || $heroId === self::GALL) && ! $this->isBanStep() && ! $this->hasDoublePick());
    }

    // Share of a hero's picks within $positions that happened at the current pick; null when never picked there
    private function pickOrderShare(array $positions, int $heroId): ?float
    {
        $count = $this->draftOrder[$this->currentPick()][$heroId] ?? null;
        if ($count === null) {
            return null;
        }
        $total = 0;
        foreach ($positions as $position) {
            $total += $this->draftOrder[$position][$heroId] ?? 0;
        }

        return $total > 0 ? $count / $total : null;
    }

    // Global Hero Stats only returns ban rate, so the count is derived back from it
    private function estimatedBans(int $heroId): int
    {
        return (int) round((($this->heroStats[$heroId]['ban_rate'] ?? 0) / 100) * $this->totalGames);
    }

    private function buildSuggestion(array $hero, float $value, float $games, ?float $share): array
    {
        $stats = $this->heroStats[$hero['id']] ?? [];

        return [
            'id' => $hero['id'],
            'short_name' => $hero['short_name'],
            'value' => $value,
            'games' => $games,
            'influence' => $stats['influence'] ?? 0,
            'ban_rate' => $stats['ban_rate'] ?? 0,
            'win_rate' => $stats['win_rate'] ?? 0,
            'confidence' => $stats['confidence_interval'] ?? 0,
            'pick_order_percent' => $share ? $share * 100 : 0,
        ];
    }

    private function scale(array $entries, ?float $max = null): array
    {
        $max ??= max([0, ...array_column($entries, 'score')]);

        return array_map(
            fn ($entry) => $this->buildSuggestion($entry['hero'], $max > 0 ? ($entry['score'] / $max) * 100 : 0, $entry['games'], $entry['share']),
            $entries
        );
    }

    private function availableHeroes(): array
    {
        return array_values(array_filter($this->heroes, fn ($hero) => ! $this->isTaken($hero['id'])));
    }

    private function banSuggestions(): array
    {
        $entries = array_map(function ($hero) {
            $bans = $this->estimatedBans($hero['id']);
            $share = $this->pickOrderShare(self::BAN_POSITIONS, $hero['id']);

            return ['hero' => $hero, 'score' => $share ? $bans * $share : 0, 'games' => $bans, 'share' => $share];
        }, $this->availableHeroes());

        return $this->scale($entries);
    }

    private function initialSuggestions(): array
    {
        $heroes = array_filter($this->availableHeroes(), fn ($hero) => isset($this->heroStats[$hero['id']]));
        $entries = array_map(function ($hero) {
            $stats = $this->heroStats[$hero['id']];
            $share = $this->pickOrderShare(self::INITIAL_POSITIONS, $hero['id']);

            return ['hero' => $hero, 'score' => $share ? $stats['influence'] * $share : 0, 'games' => $stats['games_played'], 'share' => $share];
        }, array_values($heroes));

        return $this->scale($entries);
    }

    private function compositionSuggestions(): array
    {
        $compositionGames = [];
        foreach ($this->compositionData() as $row) {
            $compositionGames[$row['hero_id']] = $row['games_played'];
        }
        $score = function (int $heroId) use ($compositionGames) {
            $share = $this->pickOrderShare(self::COMPOSITION_POSITIONS, $heroId);

            return $share ? ($compositionGames[$heroId] ?? 0) * $share : 0;
        };
        // Scaled against the whole composition, picked heroes included
        $max = max([0, ...array_map($score, array_keys($compositionGames))]);

        $entries = array_map(fn ($hero) => [
            'hero' => $hero,
            'score' => $score($hero['id']),
            'games' => $this->isBanStep() ? $this->estimatedBans($hero['id']) : ($this->heroStats[$hero['id']]['games_played'] ?? 0),
            'share' => $this->pickOrderShare(self::COMPOSITION_POSITIONS, $hero['id']),
        ], $this->availableHeroes());

        return $this->scale($entries, $max);
    }

    /** @return array<int, int> the current team's picks so far */
    private function compositionTeamPicks(): array
    {
        $pick = $this->currentPick();
        $firstTeam = in_array($pick, self::FIRST_TEAM_PICKS, true) || $pick === 9;
        $teamPicks = $firstTeam ? self::FIRST_TEAM_PICKS : self::SECOND_TEAM_PICKS;
        $heroIds = [];
        foreach ($this->picks as $index => $heroId) {
            if (in_array($index, $teamPicks, true)) {
                $heroIds[] = $heroId;
            }
        }

        return $heroIds;
    }

    /**
     * Heroes from the most played composition containing the team's current roles, with games played zeroed for
     * roles the team has already filled. Only used from pick 6 on.
     *
     * @return array<int, array{hero_id: int, games_played: float}>
     */
    private function compositionData(): array
    {
        if ($this->currentPick() < 6 || $this->draftComplete()) {
            return [];
        }

        $knownRoles = [];
        foreach ($this->compositions as $composition) {
            foreach ($composition['roles'] as $role) {
                $knownRoles[$role] = true;
            }
        }
        $teamRoles = [];
        foreach ($this->compositionTeamPicks() as $heroId) {
            $role = $this->heroes[$heroId]['new_role'] ?? null;
            if ($role !== null && isset($knownRoles[$role])) {
                $teamRoles[] = $role;
            }
        }

        $remaining = function (array $roles) use ($teamRoles) {
            $counts = [];
            foreach ($roles as $role) {
                $counts[$role] = ($counts[$role] ?? 0) + 1;
            }
            foreach ($teamRoles as $role) {
                $counts[$role] = ($counts[$role] ?? 0) - 1;
            }

            return $counts;
        };

        $best = null;
        foreach ($this->compositions as $composition) {
            if ($best && $composition['games'] <= $best['games']) {
                continue;
            }
            if (min([0, ...array_values($remaining($composition['roles']))]) >= 0) {
                $best = $composition;
            }
        }
        if (! $best) {
            return [];
        }

        $remainingRoles = $remaining($best['roles']);
        $rows = [];
        foreach ((array) $best['heroes'] as $heroId => $games) {
            $hero = $this->heroes[(int) $heroId] ?? null;
            if (! $hero) {
                continue;
            }
            $rows[] = [
                'hero_id' => (int) $heroId,
                'games_played' => ! empty($remainingRoles[$hero['new_role']]) ? $games : 0,
            ];
        }

        return $rows;
    }
}
