<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class BannedIPs extends Model
{
    protected $table = 'banned_ips';

    protected $primaryKey = 'banned_ips_id';

    protected $connection = 'heroesprofile_logs';

    public $timestamps = false;

    protected $fillable = [
        'ip',
        'reason',
        'banned_date',
        'page_access',
    ];

    protected $casts = [
        'banned_date' => 'datetime',
    ];

    /**
     * Check if an IP is banned
     */
    public static function isBanned($ip)
    {
        return self::where('ip', $ip)->exists();
    }

    /** Whether the IP is whitelisted, and its ban's id (null when not banned), in one query */
    public static function whitelistAndBan(string $ip): object
    {
        $whitelist = (new WhitelistIP)->getTable();
        $banned = (new self)->getTable();

        return DB::connection((new self)->getConnectionName())->selectOne(
            "SELECT EXISTS(SELECT 1 FROM {$whitelist} WHERE ip = ?) AS whitelisted,
                (SELECT banned_ips_id FROM {$banned} WHERE ip = ? LIMIT 1) AS banned_ips_id",
            [$ip, $ip]
        );
    }

    /**
     * Get ban details for an IP
     */
    public static function getBanDetails($ip)
    {
        return self::where('ip', $ip)->first();
    }

    /**
     * Get all banned IPs
     */
    public static function getAllBannedIPs()
    {
        return self::orderBy('banned_date', 'desc')->get();
    }

    /**
     * Ban an IP address
     */
    public static function banIp($ip, $reason = null, $pageAccess = null)
    {
        return self::create([
            'ip' => $ip,
            'reason' => $reason,
            'banned_date' => now(),
            'page_access' => $pageAccess,
        ]);
    }

    /**
     * Unban an IP address
     */
    public static function unbanIp($ip)
    {
        return self::where('ip', $ip)->delete();
    }
}
