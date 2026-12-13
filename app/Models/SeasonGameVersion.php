<?php

namespace App\Models;

use App\Services\GlobalDataService;
use Illuminate\Database\Eloquent\Model;

class SeasonGameVersion extends Model
{
    protected $table = 'season_game_versions';

    protected $primaryKey = 'id';

    protected $connection = 'heroesprofile';

    public $timestamps = false;

    protected $fillable = [
        'season',
        'game_version',
        'date_added',
        'patch_release_date',
        'valid_globals',
        'patch_notes_url',
    ];

    protected $casts = [
        'season' => 'integer',
        'major' => 'integer',
        'minor' => 'integer',
        'patch' => 'integer',
        'build' => 'integer',
        'date_added' => 'datetime',
        'patch_release_date' => 'datetime',
        'valid_globals' => 'boolean',
    ];

    /** Builds with games in hp.games: the ones global stats can show (valid_globals was the Globals calculator's switch) */
    public function scopePlayed($query)
    {
        return $query->whereIn('id', app(GlobalDataService::class)->playedGameVersionIds());
    }
}
