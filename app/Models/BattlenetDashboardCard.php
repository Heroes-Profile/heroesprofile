<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BattlenetDashboardCard extends Model
{
    protected $table = 'battlenet_dashboard_cards';

    protected $primaryKey = 'dashboard_card_id';

    protected $connection = 'heroesprofile';

    protected $fillable = [
        'card_type',
        'position',
        'x',
        'y',
        'width',
        'height',
        'opacity',
        'scale',
        'load_mode',
        'filters',
        'content',
    ];

    protected $casts = [
        'position' => 'integer',
        'x' => 'integer',
        'y' => 'integer',
        'width' => 'integer',
        'opacity' => 'integer',
        'scale' => 'integer',
        'height' => 'integer',
        'filters' => 'array',
        'content' => 'array',
    ];

    public function battlenetAccount()
    {
        return $this->belongsTo(BattlenetAccount::class, 'battlenet_accounts_id', 'battlenet_accounts_id');
    }
}
