<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** What dashboards keep about an account: the Board Terms it agreed to, and a ban */
class BattlenetDashboardAccount extends Model
{
    protected $table = 'battlenet_dashboard_accounts';

    protected $primaryKey = 'battlenet_accounts_id';

    public $incrementing = false;

    protected $connection = 'heroesprofile';

    protected $fillable = ['battlenet_accounts_id'];

    protected $casts = [
        'terms_version' => 'integer',
        'terms_accepted_at' => 'datetime',
        'banned_at' => 'datetime',
    ];

    public static function forAccount(int $accountId): self
    {
        return self::firstOrNew(['battlenet_accounts_id' => $accountId]);
    }

    public static function bannedIds(): array
    {
        return self::whereNotNull('banned_at')->pluck('battlenet_accounts_id')->all();
    }

    public function acceptedTerms(): bool
    {
        return $this->terms_version === config('dashboard.terms_version');
    }

    /** Whether the account has agreed to the current terms, now or before */
    public static function agrees(int $accountId, bool $now): bool
    {
        $account = self::forAccount($accountId);
        if (! $account->acceptedTerms() && $now) {
            $account->forceFill(['terms_version' => config('dashboard.terms_version'), 'terms_accepted_at' => now()])->save();
        }

        return $account->acceptedTerms();
    }
}
