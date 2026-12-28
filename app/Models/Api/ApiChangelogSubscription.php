<?php

namespace App\Models\Api;

use Illuminate\Database\Eloquent\Model;

/**
 * An account opted in to the API change emails. Opted out is no row.
 * Whole-API changes go to every row, whatever `endpoints` holds.
 */
class ApiChangelogSubscription extends Model
{
    protected $connection = 'heroesprofile_api';

    protected $table = 'api_changelog_subscriptions';

    protected $fillable = [
        'api_account_id',
        'all_endpoints',
        'filter',
        'endpoints',
    ];

    protected $casts = [
        'all_endpoints' => 'boolean',
        'filter' => 'array',
        'endpoints' => 'array',
    ];

    public function account()
    {
        return $this->belongsTo(ApiAccount::class, 'api_account_id');
    }
}
