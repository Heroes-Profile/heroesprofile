<?php

namespace App\Models\Api;

use Illuminate\Database\Eloquent\Model;

/** One change email sent: which change log entry ids it carried and to how many accounts. */
class ApiChangelogSend extends Model
{
    public const DIGEST = 'digest';

    public const ANNOUNCEMENT = 'announcement';

    protected $connection = 'heroesprofile_api';

    protected $table = 'api_changelog_sends';

    protected $fillable = [
        'kind',
        'entry_ids',
        'recipients',
        'performed_by',
        'sent_at',
    ];

    protected $casts = [
        'entry_ids' => 'array',
        'sent_at' => 'datetime',
    ];
}
