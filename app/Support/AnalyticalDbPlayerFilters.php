<?php

namespace App\Support;

use App\Services\GlobalDataService;
use Carbon\Carbon;

/**
 * A player page's filters as a WHERE on hp.games: the player, game types (custom left out when none is
 * chosen), seasons or a date range on game_date, and hidden duplicate replays left out. Games with a
 * banned account stay in, as on the MySQL pages.
 */
class AnalyticalDbPlayerFilters
{
    public static function where(int $blizzId, int $region, mixed $gameType, mixed $seasons = [], ?string $startDate = null, ?string $endDate = null): string
    {
        $parts = [
            'blizz_id = '.$blizzId,
            'region = '.$region,
            'is_duplicate = 0',
            is_null($gameType) ? 'game_type != 0' : 'game_type IN ('.AnalyticalDb::ints($gameType).')',
        ];

        $dates = self::dates($seasons, $startDate, $endDate);
        if ($dates !== null) {
            $parts[] = $dates;
        }

        return implode(' AND ', $parts);
    }

    /** GlobalDataService::applySeasonsOrDateRange as SQL: a date range wins over seasons */
    public static function dates(mixed $seasons, ?string $startDate, ?string $endDate, string $column = 'game_date'): ?string
    {
        if ($startDate || $endDate) {
            $range = [];
            if ($startDate) {
                $range[] = $column." >= '".Carbon::parse($startDate)->toDateTimeString()."'";
            }
            if ($endDate) {
                $range[] = $column." < '".Carbon::parse($endDate)->addDay()->startOfDay()->toDateTimeString()."'";
            }

            return implode(' AND ', $range);
        }

        $seasonIds = collect((array) $seasons)->reject(fn ($season) => is_null($season) || $season === 'All');
        if ($seasonIds->isEmpty()) {
            return null;
        }

        $seasonDates = app(GlobalDataService::class)->getSeasonsData()->whereIn('id', $seasonIds->all());
        if ($seasonDates->isEmpty()) {
            return null;
        }

        return '('.$seasonDates->map(fn ($season) => '('.$column." >= '".Carbon::parse($season->start_date)->toDateTimeString()."' AND "
            .$column." < '".Carbon::parse($season->end_date)->toDateTimeString()."')")->implode(' OR ').')';
    }

    /** GameLength::playedSql for hp.games */
    public static function playedLength(string $lengthColumn = 'game_length', string $gameTypeColumn = 'game_type'): string
    {
        return 'greatest(toInt32('.$lengthColumn.') - ('.GameLength::offsetSql($gameTypeColumn).'), 0)';
    }
}
