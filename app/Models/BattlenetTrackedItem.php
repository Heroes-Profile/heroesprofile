<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Something an account keeps track of, with its votes and comments: a type and which one of it. Private to the account */
class BattlenetTrackedItem extends Model
{
    protected $table = 'battlenet_tracked_items';

    protected $primaryKey = 'tracked_id';

    protected $connection = 'heroesprofile';

    protected $guarded = ['tracked_id'];

    protected $attributes = ['score' => 0];

    protected $casts = ['score' => 'integer', 'comments' => 'array'];

    /** A player's item */
    public static function player(int $blizzId, int $region): array
    {
        return ['type' => 'player', 'item' => $region.'-'.$blizzId];
    }
}
