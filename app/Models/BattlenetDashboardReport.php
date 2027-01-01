<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A viewer's report of a shared board, one per account */
class BattlenetDashboardReport extends Model
{
    protected $table = 'battlenet_dashboard_reports';

    protected $primaryKey = 'report_id';

    protected $connection = 'heroesprofile';

    protected $guarded = ['report_id'];

    protected $casts = ['resolved_at' => 'datetime'];
}
