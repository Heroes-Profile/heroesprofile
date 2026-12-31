<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BattlenetDashboardRecipe extends Model
{
    protected $table = 'battlenet_dashboard_recipes';

    protected $primaryKey = 'recipe_id';

    protected $connection = 'heroesprofile';

    protected $fillable = [
        'name',
        'for_player',
        'recipe',
    ];

    protected $casts = [
        'for_player' => 'boolean',
        'recipe' => 'array',
    ];
}
