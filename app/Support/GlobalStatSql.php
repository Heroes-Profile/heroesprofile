<?php

namespace App\Support;

/** The global pages' stat sums over hp.games, by stat code (StatFilterInputValidation::VALID_STAT_CODES) */
class GlobalStatSql
{
    /** The calculator's stat sums: NULL scores counted as 0, game time less the pre-game period */
    public static function sum(string $statFilter, ?string $only = null): string
    {
        // $only: a condition, for some of the games
        $sum = fn (string $value) => $only === null ? "sum($value)" : "sumIf($value, $only)";
        if ($statFilter === 'game_time') {
            return $sum('game_length').' - '.$sum(GameLength::offsetSql('game_type'));
        }

        // ClickHouse names are case sensitive (protection_Allies)
        $column = strtolower($statFilter);

        return preg_match('/^[a-z_]+$/', $column) ? $sum("ifNull($column, 0)") : '0';
    }
}
