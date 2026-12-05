<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * The dismissible notice under the nav (SiteNotice.vue); header_alert is the bar across the top of the page
 */
class SiteNotice extends Model
{
    protected $table = 'site_notice';

    protected $primaryKey = 'site_notice_id';

    protected $connection = 'heroesprofile';

    public $timestamps = false;
}
