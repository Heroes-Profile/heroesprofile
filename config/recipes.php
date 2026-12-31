<?php

use App\Rules\StatFilterInputValidation;
use App\Support\AnalyticalDbPlayerFilters;

// Dashboard recipes: what a user's own arrangement of the game data may group by and work out (App\Support\Recipe).
// Nothing outside these lists reaches a query.

$levels = [1 => 'level_one', 4 => 'level_four', 7 => 'level_seven', 10 => 'level_ten', 13 => 'level_thirteen', 16 => 'level_sixteen', 20 => 'level_twenty'];

// title    shown in the editor
// columns  key column => its SQL over hp.games
// where    rows left out of the grouping
// hero     its rows belong to a hero, so the hero is always grouped with it
// ordered  can be sorted by itself
// by_level a build put together a level at a time: on its own, for one hero, with an each_level step
// each     a game counts once for each of this many heroes in it: everyone's games only with one hero picked
$groups = [
    'hero' => ['title' => 'Hero', 'columns' => ['g_hero' => 'hero']],
    'map' => ['title' => 'Map', 'columns' => ['g_map' => 'game_map']],
    'role' => ['title' => 'Role', 'columns' => ['g_role' => 'role']],
    'game_type' => ['title' => 'Game Type', 'columns' => ['g_game_type' => 'game_type']],
    'patch' => ['title' => 'Patch', 'columns' => ['g_patch' => 'game_version_id'], 'ordered' => true],
    'season' => ['title' => 'Season', 'columns' => ['g_season' => 'season'], 'ordered' => true],
    'rank' => ['title' => 'Player Rank', 'columns' => ['g_rank' => 'league_tier'], 'ordered' => true],
    // Solo is stored as 0 or 1
    'party_size' => ['title' => 'Party Size', 'columns' => ['g_party_size' => 'greatest(ifNull(stack_size, 1), 1)'], 'ordered' => true],
    'hero_level' => ['title' => 'Hero Level', 'columns' => ['g_hero_level' => 'hero_level_bucket'], 'ordered' => true],
    // The in-game clock. Each is named by its first minute
    'game_length' => ['title' => 'Game Length', 'columns' => ['g_game_length' => 'arrayMax(arrayFilter(m -> m * 60 <= '.AnalyticalDbPlayerFilters::playedLength().', [0, 12, 16, 20, 25]))'], 'ordered' => true],
    // UTC, as the site's dates
    'day' => ['title' => 'Day', 'columns' => ['g_day' => 'toDate(game_date)'], 'ordered' => true],
    'week' => ['title' => 'Week', 'columns' => ['g_week' => 'toMonday(game_date)'], 'ordered' => true],
    'month' => ['title' => 'Month', 'columns' => ['g_month' => 'toStartOfMonth(game_date)'], 'ordered' => true],
    'ally' => ['title' => 'Ally Hero', 'columns' => ['g_ally' => 'arrayJoin(allies)'], 'each' => 4],
    'enemy' => ['title' => 'Enemy Hero', 'columns' => ['g_enemy' => 'arrayJoin(enemies)'], 'each' => 5],
    // PartyCombinations: a digit for each size, fives first. The first that isn't 0 is the biggest
    'enemy_party' => [
        'title' => 'Biggest Enemy Party', 'ordered' => true,
        'columns' => ['g_enemy_party' => "6 - arrayFirstIndex(d -> d != '0', splitByString('', toString(enemy_stack_value)))"],
        'where' => 'length(enemy_stack_value) = 5',
    ],
    'build' => [
        'title' => 'Full Build', 'hero' => true,
        'columns' => array_combine(array_map(fn ($column) => 'g_'.$column, $levels), $levels),
        'where' => implode(' AND ', array_map(fn ($column) => "$column != 0", $levels)),
    ],
    // 0 from the level a path stops at. Games that ended early count for the levels they reached
    'level_build' => [
        'title' => 'Build, Level by Level', 'hero' => true, 'by_level' => true,
        'columns' => array_combine(array_map(fn ($column) => 'g_'.$column, $levels), array_map(fn ($column) => "ifNull($column, 0)", $levels)),
        'where' => 'level_one != 0',
    ],
];
foreach ($levels as $level => $column) {
    $groups['talent_'.$level] = ['title' => "Level {$level} Talent", 'hero' => true, 'columns' => ['g_'.$column => $column], 'where' => "$column != 0"];
}

$columns = [
    'games' => ['title' => 'Games', 'format' => 'number'],
    'win_rate' => ['title' => 'Win Rate', 'format' => 'percent'],
    'confidence' => ['title' => 'Confidence', 'format' => 'percent'],
    // Win rate less its confidence range: few games can't put a row on top
    'win_rate_low' => ['title' => 'Win Rate, Lowest Likely', 'format' => 'percent'],
    // Of every row before any Keep; for talents and builds, of their hero's
    'share' => ['title' => 'Share of Games', 'format' => 'percent'],
    // Against the hero's win rate in the same rows, so a full build is held against other full builds
    'vs_hero' => ['title' => "vs the Hero's Average", 'format' => 'difference'],
    // The Talents page's numbers (BuildWinChance): full builds only, after a Keep of max_win_chance_rows or fewer
    'win_chance' => ['title' => 'Win Chance', 'format' => 'percent', 'win_chance' => 'win_rate'],
    'win_chance_confidence' => ['title' => 'Win Chance Confidence', 'format' => 'percent', 'win_chance' => 'confidence_interval'],
    'win_chance_games' => ['title' => 'Win Chance Games', 'format' => 'number', 'win_chance' => 'games_played'],
    // Unrated games have none. Everyone's comes to nothing: what one side wins the other loses
    'mmr_change' => ['title' => 'MMR Change', 'format' => 'signed', 'sql' => 'avg(player_change)', 'player' => true],
];
// Averages a game of the site's stats
foreach (array_diff(StatFilterInputValidation::VALID_STAT_CODES, ['win_rate']) as $code) {
    $columns['avg_'.strtolower($code)] = ['title' => ucwords(str_replace('_', ' ', $code)), 'format' => $code === 'game_time' || $code === 'time_spent_dead' ? 'seconds' : 'number', 'stat' => $code];
}
// The same stats another way. sql: worked out of the games themselves, not a sum. stat_title and of name it in the editor
foreach (['median' => ['Median', 'quantile(0.5)'], 'top' => ['Top 10%', 'quantile(0.9)'], 'best' => ['Best Game', 'max']] as $of => [$title, $function]) {
    foreach (array_filter($columns, fn ($column) => isset($column['stat'])) as $column) {
        $value = $column['stat'] === 'game_time' ? AnalyticalDbPlayerFilters::playedLength() : 'ifNull('.strtolower($column['stat']).', 0)';
        $columns[$of.'_'.strtolower($column['stat'])] = [
            'title' => $column['title'].' ('.$title.')', 'stat_title' => $column['title'], 'of' => $title, 'format' => $column['format'], 'sql' => "$function($value)",
        ];
    }
}

return [
    'levels' => $levels,
    'groups' => $groups,
    'columns' => $columns,

    'max_groups' => 2,
    'max_steps' => 10,
    'max_columns' => 6,
    // Columns of the user's own math, counted in max_columns, and the columns, numbers and signs in each
    'max_math' => 3,
    'max_math_parts' => 25,
    'max_rows' => 200,
    // Keep the most played: up to this many of a thing with every row of each, and the rows that can come to
    'max_most_played' => 20,
    'max_most_played_rows' => 800,
    // A card's own design: rows of pieces, drawn once for each row of the answer
    'max_design_rows' => 8,
    'max_design_pieces' => 20,
    'max_win_chance_rows' => 25,

    // Rows with fewer games are left out, whatever the steps
    'min_games' => [
        'global' => ['default' => 50, 'lowest' => 10],
        'player' => ['default' => 5, 'lowest' => 1],
    ],

    // What a comparison's games can differ in from the card's own, by whose games they are.
    // previous_patch: true for the timeframe before the card's, whichever that is
    'compare_filters' => [
        'everyone' => ['previous_patch', 'timeframe', 'timeframe_type', 'game_type', 'league_tier', 'region', 'hero'],
        'player' => ['game_type', 'season', 'start_date', 'end_date', 'hero'],
    ],
];
