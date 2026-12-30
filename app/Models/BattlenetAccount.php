<?php

namespace App\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class BattlenetAccount extends Authenticatable
{
    use Notifiable;

    protected $with = ['patreonAccount', 'userSettings'];

    protected $table = 'battlenet_accounts';

    protected $primaryKey = 'battlenet_accounts_id';

    protected $connection = 'heroesprofile';

    /**
     * Pages pass json_encode(Auth::user()) to Vue, which writes every attribute into
     * the HTML. Credentials and the raw OAuth response never go there.
     */
    protected $hidden = [
        'battlenet_access_token',
        'remember_token',
        'response',
    ];

    protected $casts = [
        'analytics_trial_started_at' => 'datetime',
    ];

    protected $fillable = [
        'battlenet_accounts_id',
        'battlenet_id',
        'battletag',
        'blizz_id',
        'region',
        'battlenet_access_token',
        'remember_token',
        'updated_at',
        'created_at',
        'private',
        'private_changed_at',
        'flair_adfree_override',
    ];

    // Battle.net accounts have no password; Laravel only accepts the remember cookie when this is a string (#1607)
    public function getAuthPassword()
    {
        return '';
    }

    public function patreonAccount()
    {
        return $this->hasOne(PatreonAccount::class, 'battlenet_accounts_id', 'battlenet_accounts_id');
    }

    public function userSettings()
    {
        return $this->hasMany(BattlenetUserSetting::class, 'battlenet_accounts_id', 'battlenet_accounts_id');
    }

    public function dashboardCards()
    {
        return $this->hasMany(BattlenetDashboardCard::class, 'battlenet_accounts_id', 'battlenet_accounts_id')->orderBy('position');
    }

    public function flairs()
    {
        return $this->hasMany(BattlenetAccountFlair::class, 'battlenet_accounts_id', 'battlenet_accounts_id');
    }
}
