<?php

namespace App\Support;

/**
 * The global pages' filters as a WHERE on hp.games, one row per player per game,
 * matching what the Globals calculator wrote into the global_* tables.
 */
class AnalyticalDbGlobalFilters
{
    public function __construct(
        public array $gameVersionIDs,
        public mixed $gameType,
        public mixed $leagueTier = null,
        public mixed $heroLeagueTier = null,
        public mixed $roleLeagueTier = null,
        public mixed $gameMap = null,
        public mixed $heroLevel = null,
        public mixed $mirror = null,
        public mixed $region = null,
        // Real Storm League ranks (rank_source sl): the tiers, [] for any ranked player, null when not filtering by them
        public ?array $realTier = null,
        public mixed $mapLeagueTier = null,
    ) {}

    /** When the uploader started sending real ranks; the calculator counted nothing before it */
    public const REAL_RANKS_START = '2026-10-18 00:00:00';

    /**
     * Each Storm League game's players with a real rank at that game, as the calculator found them: a ranked period of
     * theirs in battletags_real_ranks covering game_date, or read from this very replay; periods that disagree mean
     * no rank. Tier 7 is Grandmaster.
     */
    private function realTierWhere(): string
    {
        $tiers = $this->realTier === [] ? '' : ' AND any(r.tier) IN ('.AnalyticalDb::ints($this->realTier).')';

        return "game_type = 5 AND game_date >= '".self::REAL_RANKS_START."' AND (replay_id, blizz_id) IN (
            SELECT g.replay_id, g.blizz_id FROM hp.games AS g INNER JOIN hp.real_ranks AS r ON r.blizz_id = g.blizz_id AND r.region = g.region
            WHERE g.game_type = 5 AND g.game_date >= '".self::REAL_RANKS_START."' AND g.game_version_id IN (".AnalyticalDb::ints($this->gameVersionIDs ?: [-1]).')
            AND ((r.first_game_date <= g.game_date AND r.last_game_date >= g.game_date) OR r.first_replay_id = g.replay_id OR r.last_replay_id = g.replay_id)
            GROUP BY g.replay_id, g.blizz_id HAVING uniqExact(r.tier) = 1'.$tiers.')';
    }

    /** No filter on a player's own rank or hero level: every row of a game passes or none does */
    private function perGame(): bool
    {
        $perPlayer = array_filter([$this->leagueTier, $this->heroLeagueTier, $this->roleLeagueTier, $this->mapLeagueTier, $this->heroLevel],
            fn ($values) => ! is_null($values) && $values !== [] && $values !== '');

        return $perPlayer === [] && $this->realTier === null;
    }

    /**
     * The WHERE for hp.global_bans / hp.global_draft (per game, by map), or null when a filter is on a player's own
     * rank or hero level and the query has to read hp.games.
     */
    public function summaryWhere(bool $bans = false): ?string
    {
        if (! $this->perGame()) {
            return null;
        }

        $parts = [
            'game_version_id IN ('.AnalyticalDb::ints($this->gameVersionIDs ?: [-1]).')',
            'game_type IN ('.AnalyticalDb::ints($this->gameTypes($bans)).')',
        ];
        foreach (['game_map' => $this->gameMap, 'region' => $this->region] as $column => $values) {
            if (! is_null($values) && $values !== []) {
                $values = is_string($values) ? explode(',', $values) : $values;
                $parts[] = $column.' IN ('.AnalyticalDb::ints($values).')';
            }
        }

        return implode(' AND ', $parts);
    }

    /** Custom games (0) never count, as the calculator never counted them; nor do 1 and 6 for bans, like its ban data */
    private function gameTypes(bool $bans): array
    {
        $gameTypes = array_values(array_diff(array_map('intval', (array) $this->gameType), [0])) ?: [-1];

        return $bans ? (array_values(array_diff($gameTypes, [1, 6])) ?: [-1]) : $gameTypes;
    }

    /**
     * $mirror false: no mirror condition (bans and draft never had one).
     * $bans true: game types 1 and 6 left out, like the calculator's ban data.
     */
    public function where(bool $mirror = true, bool $bans = false): string
    {
        $gameTypes = $this->gameTypes($bans);

        // The calculator counted only full games and skipped games with a banned account; hp.games keeps both for player pages
        $parts = [
            'game_version_id IN ('.AnalyticalDb::ints($this->gameVersionIDs ?: [-1]).')',
            'game_type IN ('.AnalyticalDb::ints($gameTypes).')',
            'is_complete = 1',
            'has_banned = 0',
            // A replay uploaded twice counts once
            'is_duplicate = 0',
        ];

        if ($this->realTier !== null) {
            $parts[] = $this->realTierWhere();
        }

        foreach ([
            'league_tier' => $this->leagueTier,
            'hero_league_tier' => $this->heroLeagueTier,
            'role_league_tier' => $this->roleLeagueTier,
            'map_league_tier' => $this->mapLeagueTier,
            'game_map' => $this->gameMap,
            'hero_level_bucket' => $this->heroLevel,
            'region' => $this->region,
        ] as $column => $values) {
            if (! is_null($values) && $values !== []) {
                // "1,2" from a hand-made request is two values, not intval's 1
                $values = is_string($values) ? explode(',', $values) : $values;
                $parts[] = $column.' IN ('.AnalyticalDb::ints($values).')';
            }
        }

        if ($mirror && $this->mirror != 1) {
            $parts[] = 'mirror = 0';
        }

        return implode(' AND ', $parts);
    }
}
