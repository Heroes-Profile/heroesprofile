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
    ) {}

    /**
     * $mirror false: no mirror condition (bans and draft never had one).
     * $bans true: game types 1 and 6 left out, like the calculator's ban data.
     */
    public function where(bool $mirror = true, bool $bans = false): string
    {
        // Custom games (0) never count, as the calculator never counted them
        $gameTypes = array_values(array_diff(array_map('intval', (array) $this->gameType), [0])) ?: [-1];
        if ($bans) {
            $gameTypes = array_values(array_diff($gameTypes, [1, 6])) ?: [-1];
        }

        // The calculator counted only full games and skipped games with a banned account; hp.games keeps both for player pages
        $parts = [
            'game_version_id IN ('.AnalyticalDb::ints($this->gameVersionIDs ?: [-1]).')',
            'game_type IN ('.AnalyticalDb::ints($gameTypes).')',
            'is_complete = 1',
            'has_banned = 0',
            // A replay uploaded twice counts once
            'is_duplicate = 0',
        ];

        foreach ([
            'league_tier' => $this->leagueTier,
            'hero_league_tier' => $this->heroLeagueTier,
            'role_league_tier' => $this->roleLeagueTier,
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
