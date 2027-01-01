<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** A viewer's report of a shared or published board, one of each per account */
class BattlenetDashboardReport extends Model
{
    protected $table = 'battlenet_dashboard_reports';

    protected $primaryKey = 'report_id';

    protected $connection = 'heroesprofile';

    protected $guarded = ['report_id'];

    protected $casts = ['published' => 'boolean', 'resolved_at' => 'datetime'];

    /** An admin has yet to look at these */
    public static function open(bool $published): Builder
    {
        return self::where('published', $published)->whereNull('resolved_at');
    }

    /** Whether that's now enough of them to turn the board off */
    public static function add(int $boardId, bool $published, int $accountId, string $reason): bool
    {
        self::firstOrCreate(['board_id' => $boardId, 'published' => $published, 'battlenet_accounts_id' => $accountId], ['reason' => $reason]);

        return self::open($published)->where('board_id', $boardId)->count() >= config('dashboard.reports_to_hide');
    }

    public static function resolve(int $boardId, bool $published): void
    {
        self::open($published)->where('board_id', $boardId)->update(['resolved_at' => now()]);
    }
}
