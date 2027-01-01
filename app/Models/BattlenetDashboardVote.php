<?php

namespace App\Models;

use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** An upvote of a published board, one per account */
class BattlenetDashboardVote extends Model
{
    protected $table = 'battlenet_dashboard_votes';

    protected $primaryKey = 'vote_id';

    protected $connection = 'heroesprofile';

    protected $guarded = ['vote_id'];

    /** The ones that count: a banned account's don't while it's banned */
    public static function counted(?DateTimeInterface $since = null): Builder
    {
        return self::whereNotIn('battlenet_dashboard_votes.battlenet_accounts_id', BattlenetDashboardAccount::bannedIds())
            ->when($since, fn ($query) => $query->where('battlenet_dashboard_votes.created_at', '>=', $since));
    }
}
