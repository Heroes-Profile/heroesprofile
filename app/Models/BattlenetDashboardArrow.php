<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BattlenetDashboardArrow extends Model
{
    protected $table = 'battlenet_dashboard_arrows';

    protected $primaryKey = 'arrow_id';

    protected $connection = 'heroesprofile';

    protected $fillable = [
        'source_card_id',
        'source_side',
        'source_x',
        'source_y',
        'target_card_id',
        'target_side',
        'target_x',
        'target_y',
        'label',
        'pass',
        'style',
    ];

    protected $casts = [
        'source_card_id' => 'integer',
        'source_x' => 'integer',
        'source_y' => 'integer',
        'target_card_id' => 'integer',
        'target_x' => 'integer',
        'target_y' => 'integer',
        'style' => 'array',
    ];
}
