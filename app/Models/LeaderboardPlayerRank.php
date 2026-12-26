<?php

namespace App\Models;

// Hero, role and map leaderboards split by Player Rank (CalculateLeaderboards); the same columns and filters as Leaderboard
class LeaderboardPlayerRank extends Leaderboard
{
    protected $table = 'leaderboard_player_rank';

    protected $primaryKey = 'leaderboard_player_rank_id';
}
