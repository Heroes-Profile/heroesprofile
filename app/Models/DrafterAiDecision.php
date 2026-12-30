<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

// Bans and picks made on the Drafter with the suggestions shown at the time
class DrafterAiDecision extends Model
{
    protected $table = 'drafter_ai_decisions';

    protected $primaryKey = 'drafter_ai_decision_id';

    protected $connection = 'heroesprofile_logs';

    public $timestamps = false;

    protected $guarded = ['drafter_ai_decision_id', 'date_time'];

    protected $casts = [
        'draft' => 'array',
        'ai_suggestions' => 'array',
        'players_entered' => 'boolean',
        'ai_value' => 'float',
        'date_time' => 'datetime',
    ];
}
