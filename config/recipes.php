<?php

use App\Rules\StatFilterInputValidation;
use App\Support\AnalyticalDbPlayerFilters;
use App\Support\GameLength;
use App\Support\PartyCombinations;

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
// teams    needs both teams' average MMR (App\Support\Recipe::fromSql), so only for everyone's games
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
    // One player's, in the order their MMR was worked out: a replay uploaded late counts from then
    'game' => [
        'title' => 'Each Game', 'ordered' => true, 'player' => true, 'where' => 'mmr_date_parsed IS NOT NULL AND (mmr_status IS NULL OR mmr_status != -1)',
        'columns' => ['g_game_parsed' => 'mmr_date_parsed', 'g_game_date' => 'game_date', 'g_game' => 'replay_id'],
    ],
    'ally' => ['title' => 'Ally Hero', 'columns' => ['g_ally' => 'arrayJoin(allies)'], 'each' => 4],
    'enemy' => ['title' => 'Enemy Hero', 'columns' => ['g_enemy' => 'arrayJoin(enemies)'], 'each' => 5],
    // PartyCombinations: a digit for each size, fives first. The first that isn't 0 is the biggest
    'enemy_party' => [
        'title' => 'Biggest Enemy Party', 'ordered' => true,
        'columns' => ['g_enemy_party' => "6 - arrayFirstIndex(d -> d != '0', splitByString('', toString(enemy_stack_value)))"],
        'where' => 'length(enemy_stack_value) = 5',
    ],
    // The whole team's parties, PartyCombinations' codes as numbers: 5 for five solos up to 50000 for a 5-stack
    'team_setup' => [
        'title' => 'Your Team Setup', 'ordered' => true,
        'columns' => ['g_team_setup' => 'toUInt32OrZero(team_stack_value)'],
        'where' => 'length(team_stack_value) = 5',
    ],
    'enemy_setup' => [
        'title' => 'Enemy Team Setup', 'ordered' => true,
        'columns' => ['g_enemy_setup' => 'toUInt32OrZero(enemy_stack_value)'],
        'where' => 'length(enemy_stack_value) = 5',
    ],
    // The two setups of a game, whichever side they're on: the bigger code, then the other in the last five digits
    'setup_matchup' => [
        'title' => 'Team Setup Matchup',
        'columns' => ['g_setup_matchup' => 'greatest(toUInt64OrZero(team_stack_value), toUInt64OrZero(enemy_stack_value)) * 100000 + least(toUInt64OrZero(team_stack_value), toUInt64OrZero(enemy_stack_value))'],
        'where' => 'length(team_stack_value) = 5 AND length(enemy_stack_value) = 5',
    ],
    // The team's average MMR before the game less the other team's: 3 is within 100 either way
    'team_mmr_gap' => [
        'title' => 'Team MMR Difference', 'ordered' => true, 'teams' => true,
        'columns' => ['g_team_mmr_gap' => 'multiIf(if(team = 0, gap_mmr, -gap_mmr) < -300, 1, if(team = 0, gap_mmr, -gap_mmr) < -100, 2, if(team = 0, gap_mmr, -gap_mmr) <= 100, 3, if(team = 0, gap_mmr, -gap_mmr) <= 300, 4, 5)'],
    ],
    // How likely the teams' MMR made an even game, from 0 to 1. It says nothing about how the game went, or who was ahead
    'evenness' => [
        'title' => 'Match Evenness', 'ordered' => true,
        'columns' => ['g_evenness' => 'multiIf(player_match_quality < 0.5, 1, player_match_quality < 0.7, 2, 3)'],
        'where' => 'player_match_quality IS NOT NULL',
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
    // Games is once for each player in one
    'distinct_games' => ['title' => 'Distinct Games', 'format' => 'number', 'sql' => 'uniqExact(replay_id)', 'only' => 'uniqExactIf(replay_id, :games)'],
    'win_rate' => ['title' => 'Win Rate', 'format' => 'percent'],
    'confidence' => ['title' => 'Confidence', 'format' => 'percent'],
    // Win rate less its confidence range: few games can't put a row on top
    'win_rate_low' => ['title' => 'Win Rate, Lowest Likely', 'format' => 'percent'],
    // Of every row before any Keep; for talents and builds, of their hero's
    'share' => ['title' => 'Share of Games', 'format' => 'percent'],
    // Of the rows with the same first grouping, before any Keep: which enemies five solos get, out of all theirs
    'share_first' => ['title' => 'Share of the First Grouping', 'format' => 'percent'],
    // Against the hero's win rate in the same rows, so a full build is held against other full builds
    'vs_hero' => ['title' => "vs the Hero's Average", 'format' => 'difference'],
    // The Talents page's numbers (BuildWinChance): full builds only, after a Keep of max_win_chance_rows or fewer
    'win_chance' => ['title' => 'Win Chance', 'format' => 'percent', 'win_chance' => 'win_rate'],
    'win_chance_confidence' => ['title' => 'Win Chance Confidence', 'format' => 'percent', 'win_chance' => 'confidence_interval'],
    'win_chance_games' => ['title' => 'Win Chance Games', 'format' => 'number', 'win_chance' => 'games_played'],
    // Unrated games have none. Everyone's comes to nothing: what one side wins the other loses
    'mmr_change' => ['title' => 'MMR Change', 'format' => 'signed', 'sql' => 'avg(player_change)', 'only' => 'avgIf(player_change, :games)', 'player' => true],
    // After the last of the games: a player's MMR over time, by day. Of several game types, the last one played
    'mmr' => [
        'title' => 'Heroes Profile MMR', 'format' => 'number', 'player' => true,
        'sql' => 'round(1800 + 40 * argMaxOrNullIf(player_conservative_rating, tuple(game_date, replay_id), ifNull(mmr_status, 0) != -1 AND isNotNull(player_conservative_rating)))',
        'only' => 'round(1800 + 40 * argMaxOrNullIf(player_conservative_rating, tuple(game_date, replay_id), ifNull(mmr_status, 0) != -1 AND isNotNull(player_conservative_rating) AND (:games)))',
    ],
    // Games without MMR count in neither
    'evenness' => ['title' => 'Match Evenness', 'format' => 'percent', 'sql' => 'avg(100 * player_match_quality)', 'only' => 'avgIf(100 * player_match_quality, :games)'],
    // How sure the player's MMR is: 0 for a new one, whose deviation is 25 / 3, and about 85 once settled. Not greatest(): it takes a missing one as 0
    'certainty' => [
        'title' => 'Rating Certainty', 'format' => 'percent',
        'sql' => 'avg(if(player_standard_deviation > 25 / 3, 0, 100 - 12 * player_standard_deviation))', 'only' => 'avgIf(if(player_standard_deviation > 25 / 3, 0, 100 - 12 * player_standard_deviation), :games)',
    ],
];
// When each talent is picked, on the in-game clock. Games recorded from October 2026 on have the times, and only games that got
// that far count: a row with too few of them (:least) has none
foreach (array_keys($levels) as $index => $level) {
    if ($level > 1) {
        $tier = $index + 1;
        $timed = "length(talent_times) >= $tier AND talent_times[$tier] > 0";
        $time = "toInt32(talent_times[$tier]) - (".GameLength::gatesSql('game_type').')';
        $columns['pick_time_'.$level] = [
            'title' => "Level {$level} Talent Time", 'heading' => 'Talent Timing', 'format' => 'seconds',
            'sql' => "if(countIf($timed) >= :least, avgIf($time, $timed), NULL)",
            'only' => "if(countIf($timed AND (:games)) >= :least, avgIf($time, $timed AND (:games)), NULL)",
        ];
    }
}
// Averages a game of the site's stats
foreach (array_diff(StatFilterInputValidation::VALID_STAT_CODES, ['win_rate']) as $code) {
    $columns['avg_'.strtolower($code)] = ['title' => ucwords(str_replace('_', ' ', $code)), 'format' => $code === 'game_time' || $code === 'time_spent_dead' ? 'seconds' : 'number', 'stat' => $code];
}
// The same stats another way. sql: worked out of the games themselves, not a sum. stat_title and of name it in the editor
// only: of some of the games
foreach (['median' => ['Median', 'quantile(0.5)', 'quantileIf(0.5)'], 'top' => ['Top 10%', 'quantile(0.9)', 'quantileIf(0.9)'], 'best' => ['Best Game', 'max', 'maxIf']] as $of => [$title, $function, $some]) {
    foreach (array_filter($columns, fn ($column) => isset($column['stat'])) as $column) {
        $value = $column['stat'] === 'game_time' ? AnalyticalDbPlayerFilters::playedLength() : 'ifNull('.strtolower($column['stat']).', 0)';
        $columns[$of.'_'.strtolower($column['stat'])] = [
            'title' => $column['title'].' ('.$title.')', 'stat_title' => $column['title'], 'of' => $title, 'format' => $column['format'], 'sql' => "$function($value)", 'only' => "$some($value, :games)",
        ];
    }
}

// Only in: what a column's games can be narrowed by, besides the card's own filters.
// values   code => name, or lookup: names App\Support\Recipe finds the ids of, picked from the page's own filter lists
// sql      what's one of the values; any: an array column with at least one of them
$setups = array_combine(array_map(intval(...), array_keys(PartyCombinations::NAMES)), PartyCombinations::NAMES);
$only = [
    'game_length' => ['title' => 'Game Length', 'sql' => $groups['game_length']['columns']['g_game_length'], 'values' => [0 => 'Under 12 min', 12 => '12-16 min', 16 => '16-20 min', 20 => '20-25 min', 25 => '25+ min']],
    'evenness' => [
        'title' => 'Match Evenness', 'where' => $groups['evenness']['where'],
        'sql' => $groups['evenness']['columns']['g_evenness'], 'values' => [3 => 'Even teams', 2 => 'Slightly uneven teams', 1 => 'Uneven teams'],
    ],
    'party_size' => ['title' => 'Party Size', 'sql' => $groups['party_size']['columns']['g_party_size'], 'values' => [1 => 'Solo', 2 => 'Duo', 3 => 'Trio', 4 => 'Quad', 5 => '5-Stack']],
    'enemy_party' => [
        'title' => 'Biggest Enemy Party', 'where' => $groups['enemy_party']['where'],
        'sql' => $groups['enemy_party']['columns']['g_enemy_party'], 'values' => [1 => 'Solo', 2 => 'Duo', 3 => 'Trio', 4 => 'Quad', 5 => '5-Stack'],
    ],
    'team_setup' => ['title' => 'Your Team Setup', 'where' => $groups['team_setup']['where'], 'sql' => $groups['team_setup']['columns']['g_team_setup'], 'values' => $setups],
    'enemy_setup' => ['title' => 'Enemy Team Setup', 'where' => $groups['enemy_setup']['where'], 'sql' => $groups['enemy_setup']['columns']['g_enemy_setup'], 'values' => $setups],
    'map' => ['title' => 'Map', 'sql' => 'game_map', 'lookup' => 'map'],
    'hero' => ['title' => 'Hero', 'sql' => 'hero', 'lookup' => 'hero'],
    'role' => ['title' => 'Role', 'sql' => 'role', 'lookup' => 'role'],
    'ally' => ['title' => 'Ally Hero', 'any' => 'allies', 'lookup' => 'hero'],
    'enemy' => ['title' => 'Enemy Hero', 'any' => 'enemies', 'lookup' => 'hero'],
    'game_type' => ['title' => 'Game Type', 'sql' => 'game_type', 'lookup' => 'game_type'],
    'season' => ['title' => 'Season', 'sql' => 'season', 'lookup' => 'season'],
    'rank' => ['title' => 'Player Rank', 'sql' => 'league_tier', 'values' => [0 => 'Unranked', 1 => 'Bronze', 2 => 'Silver', 3 => 'Gold', 4 => 'Platinum', 5 => 'Diamond', 6 => 'Master']],
    'hero_level' => ['title' => 'Hero Level', 'sql' => 'hero_level_bucket', 'values' => [1 => '1-5', 5 => '5-10', 10 => '10-15', 15 => '15-25', 25 => '25-40', 40 => '40-60', 60 => '60-80', 80 => '80-100', 100 => '100+']],
];

return [
    'levels' => $levels,
    'only' => $only,
    'groups' => $groups,
    'columns' => $columns,

    'max_groups' => 2,
    'max_steps' => 10,
    'max_columns' => 10,
    // Only in steps
    'max_only' => 4,
    // Columns of the user's own math, counted in max_columns, and the columns, numbers and signs in each
    'max_math' => 3,
    'max_math_parts' => 25,
    'max_rows' => 200,
    // Keep the most played: up to this many of a thing with every row of each, and the rows that can come to
    'max_most_played' => 20,
    'max_most_played_rows' => 800,
    // One player's heroes by season, or their games one by one or by day, week or month: room for all of them
    'max_player_rows' => 10000,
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
