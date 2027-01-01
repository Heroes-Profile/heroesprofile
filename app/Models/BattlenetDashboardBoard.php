<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

class BattlenetDashboardBoard extends Model
{
    protected $table = 'battlenet_dashboard_boards';

    protected $primaryKey = 'board_id';

    protected $connection = 'heroesprofile';

    protected $fillable = [
        'name',
        'position',
        'home',
        'spots',
        'instructions',
        'share_token',
    ];

    protected $casts = [
        'position' => 'integer',
        'home' => 'array',
        'spots' => 'array',
        'instructions' => 'array',
        'share_check' => 'array',
        'share_checked_at' => 'datetime',
    ];

    /** Shared boards an admin has yet to look at: flagged, or with new reports */
    public static function toReview(): Builder
    {
        return self::whereNotNull('share_token')
            ->where(fn ($query) => $query->whereIn('share_state', ['flagged', 'reported'])
                ->orWhereIn('board_id', BattlenetDashboardReport::whereNull('resolved_at')->pluck('board_id')->unique()))
            ->whereNotIn('battlenet_accounts_id', BattlenetDashboardAccount::bannedIds());
    }

    /** The board a share link opens: not while it's turned off or its owner is banned, except for an admin */
    public static function findShared(string $token): self
    {
        $board = self::where('share_token', $token)->firstOrFail();
        $open = in_array($board->share_state, [null, 'clean'], true) && ! BattlenetDashboardAccount::forAccount($board->battlenet_accounts_id)->banned_at;
        abort_unless($open || Auth::guard('api_web')->user()?->isAdmin(), 404);

        return $board;
    }
}
