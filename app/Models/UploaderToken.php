<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A signed-in uploader (its optional Battle.net sign-in). The token itself is never stored, only its SHA-256. */
class UploaderToken extends Model
{
    protected $table = 'uploader_tokens';

    protected $primaryKey = 'uploader_token_id';

    protected $connection = 'heroesprofile';

    protected $fillable = [
        'battlenet_accounts_id',
        'token_hash',
        'device_name',
        'last_used_at',
    ];

    protected $hidden = [
        'token_hash',
    ];

    protected $casts = [
        'last_used_at' => 'datetime',
    ];

    public function battlenetAccount(): BelongsTo
    {
        return $this->belongsTo(BattlenetAccount::class, 'battlenet_accounts_id', 'battlenet_accounts_id');
    }

    public static function hash(string $token): string
    {
        return hash('sha256', $token);
    }
}
