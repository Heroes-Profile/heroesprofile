<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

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
    ];
}
