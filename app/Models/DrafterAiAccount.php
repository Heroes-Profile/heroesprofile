<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

// A player's skill estimates for the Drafter (php artisan drafter:import-accounts)
class DrafterAiAccount extends Model
{
    protected $table = 'drafter_ai_accounts';

    protected $connection = 'heroesprofile_logs';

    public $timestamps = false;

    public $incrementing = false;

    protected $guarded = [];
}
