<?php

// Card types for /Dashboard, browsed by page in the Add card window. DashboardController only saves these
// types with these filter keys; the endpoint checks the values when the card loads.
//
// Every card:
//   kind            'panel' (a whole panel as its page draws it) or 'stat' (one stat across its subjects)
//   page            a key of 'pages'
//   panel           the heading it is listed under on that page
//   title           shown in the catalog and on the card
//   subject         'player' or 'hero': what the card's list in filters holds (players or heroes)
//   max_subjects    defaults to the top-level max_subjects; a panel card for one player sets 1
//   endpoint        the existing data endpoint the card calls
//   filters         the filter keys the card takes, besides its subject list
//   default_filters filter values a new card starts with
//   default_width   width in canvas px of a new card
// A panel card also has:
//   component       the Vue component that draws it; gets the saved card and this entry
//   section         which of that component's panels (dashboard-profile-panel draws several)
// A stat card also has:
//   value           dot path to the stat in the response
//   rows            when one call returns every subject: dot path to the list, and row_key, the field naming the subject
//   format          'percent', 'number' or 'duration'
//
// Free items (sticky notes, text, shapes, pins) are saved in the same table, card_type the item's key. Each has:
//   title           shown on its toolbar
//   width, height   size in canvas px of a new one; a pin sizes to its label
//   content         what a new one starts with: text, color (a key of 'colors'), size, bold, italic, align, shape

// The profile page's filters, and its /api/v2/player stats as stat cards
$profileFilters = ['game_type', 'season', 'start_date', 'end_date'];

$profilePanel = fn (string $section, string $panel, string $title, int $width = 400, ?array $filters = null) => [
    'kind' => 'panel',
    'page' => 'profile',
    'panel' => $panel,
    'title' => $title,
    'subject' => 'player',
    'max_subjects' => 1,
    'component' => 'dashboard-profile-panel',
    'section' => $section,
    'endpoint' => '/api/v2/player',
    'filters' => $filters ?? $profileFilters,
    'default_filters' => [],
    'default_width' => $width,
];

$profileStat = fn (string $panel, string $title, string $value, string $format = 'number') => [
    'kind' => 'stat',
    'page' => 'profile',
    'panel' => $panel,
    'title' => $title,
    'subject' => 'player',
    'endpoint' => '/api/v2/player',
    'value' => $value,
    'format' => $format,
    'filters' => $profileFilters,
    'default_filters' => [],
    'default_width' => 400,
];

// Every other page's cards, built from the same few shapes. A card's kind:
//   stat            one number per subject (players, or heroes / maps / roles), from one call each or one call for all;
//                   source 'stats' with group hero / map / role: per player and picked hero (map, role), from the
//                   board's one combined query
//   fetch           a page's panel: its endpoint called with the card's filters, the answer drawn by the page's component
//   page            a page's component that loads itself (or the whole page), given the player, filters and page props
//   value           one number from an endpoint
//   talent_builder  one piece of the Talent Builder: pick, selected, combinations, replays, paths or suggestions
//   analytics       one Analytics section, for the logged-in account; analytics_stat: one Analytics number, yours and global
// Other keys: params (sent on every call), global (starts on the latest patch), selects (dropdowns: key, text, list or
// options, multi, required, default; '@first' is the list's first option), optional (fixed filters that may be left empty).
// origin: what a card says under its title in place of its panel (NGS), filled in below.
// Workflows: an arrow can pass a hero, map, role, player or build from one card to the next. A card offers what its rows
// are (a stat card's subjects), plus 'outputs' (fetch: 'build' = its answer's first build); it takes what it filters on
// (hero, game_map, role, player, its subject) plus a build for the Talent Builder's pieces
$allGameTypes = ['qm', 'ud', 'hl', 'tl', 'sl', 'ar'];

// A player's stats on a hero, map or role page, by field => [title, format]
$playerFields = [
    'win_rate' => ['Win Rate', 'percent'],
    'games_played' => ['Games Played', 'number'],
    'wins' => ['Wins', 'number'],
    'losses' => ['Losses', 'number'],
    'kda' => ['KDA', 'number'],
    'kdr' => ['KDR', 'number'],
    'avg_kills' => ['Avg Kills', 'number'],
    'avg_deaths' => ['Avg Deaths', 'number'],
    'avg_assists' => ['Avg Assists', 'number'],
    'avg_takedowns' => ['Avg Takedowns', 'number'],
    'avg_hero_damage' => ['Avg Hero Damage', 'number'],
    'avg_siege_damage' => ['Avg Siege Damage', 'number'],
    'avg_structure_damage' => ['Avg Structure Damage', 'number'],
    'avg_healing' => ['Avg Healing', 'number'],
    'avg_self_healing' => ['Avg Self Healing', 'number'],
    'avg_damage_taken' => ['Avg Damage Taken', 'number'],
    'avg_experience_contribution' => ['Avg Experience', 'number'],
    'avg_merc_camp_captures' => ['Avg Merc Camp Captures', 'number'],
    'avg_time_spent_dead' => ['Avg Time Spent Dead', 'number'],
    'avg_time_on_fire' => ['Avg Time On Fire', 'number'],
    'avg_escapes' => ['Avg Escapes', 'number'],
    'avg_clutch_heals' => ['Avg Clutch Heals', 'number'],
    'sum_game_length' => ['Total Time Played', 'duration'],
];

$siteCards = [];

// Player Heroes, Maps and Roles: a stat for some players on some heroes (maps, roles)
$playerSplits = [
    ['page' => 'player_heroes', 'slug' => 'hero', 'fixed' => 'hero', 'subject' => 'hero', 'single' => '/api/v2/player/heroes/single', 'all' => '/api/v2/player/heroes/all', 'kind' => 'Hero', 'one' => 'One Hero', 'many' => 'All Heroes'],
    ['page' => 'player_maps', 'slug' => 'map', 'fixed' => 'game_map', 'subject' => 'map', 'single' => '/api/v2/player/maps/single', 'all' => '/api/v2/player/maps/all', 'kind' => 'Map', 'one' => 'One Map', 'many' => 'All Maps'],
    ['page' => 'player_roles', 'slug' => 'role', 'fixed' => 'role', 'subject' => 'role', 'single' => '/api/v2/player/role/single', 'all' => '/api/v2/player/roles/all', 'kind' => 'Role', 'one' => 'One Role', 'many' => 'All Roles'],
];
foreach ($playerSplits as $split) {
    // The player pages always send a game type (every one by default); the endpoints fail without one
    $single = ['type' => 'single', 'page' => $split['slug'], 'game_type' => $allGameTypes];
    // One card per stat: pick players and heroes (maps, roles); every such card on the board is one query (DashboardStatsController)
    foreach ($playerFields as $field => [$title, $format]) {
        $siteCards["{$split['page']}_{$field}"] = [
            'kind' => 'stat', 'source' => 'stats', 'page' => $split['page'], 'panel' => $split['kind'].' Stats', 'title' => $title,
            'subject' => 'player', 'group' => $split['subject'], 'value' => $field, 'format' => $format,
            'filters' => $profileFilters, 'default_filters' => [], 'default_width' => 400,
        ];
    }
    // One hero's (map's, role's) panels for one player, drawn by the page's own components from its single call
    $panel = fn (string $component, string $title, array $props, int $width = 400) => [
        'kind' => 'fetch', 'page' => $split['page'], 'panel' => $split['one'], 'title' => $title, 'subject' => 'none',
        'endpoint' => $split['single'], 'async' => true, 'params' => $single, 'data_path' => '0',
        'component' => $component, 'props' => $props,
        'filters' => array_merge(['player', $split['fixed']], $profileFilters), 'default_filters' => [], 'default_width' => $width,
    ];
    $siteCards["{$split['page']}_mmr_panel"] = $panel('player-mmr-panel', $split['kind'].' MMR', ['kind' => $split['kind']], 800);
    $siteCards["{$split['page']}_party_panel"] = $panel('player-party-size-panel', 'Party Size', ['prefix' => 'stack_size_']);
    $siteCards["{$split['page']}_season_panel"] = $panel('player-season-win-rate-panel', 'Season Win Rates', [], 800);
}

// Player Talents: one hero's most played builds for one player
$siteCards['player_talents_builds'] = [
    'kind' => 'fetch', 'page' => 'player_talents', 'panel' => 'Talent Builds', 'title' => 'Talent Builds', 'subject' => 'none',
    'endpoint' => '/api/v2/player/talents', 'async' => true, 'params' => ['game_type' => $allGameTypes], 'data_path' => 'buildData',
    'component' => 'global-talent-builds-section', 'data_prop' => 'talentbuilddata', 'outputs' => ['build'],
    'props' => ['buildtype' => 'Popular', 'statfilter' => 'win_rate', 'columnInfo' => false],
    'filters' => array_merge(['player', 'hero'], $profileFilters), 'default_filters' => ['game_type' => $allGameTypes], 'default_width' => 1200,
];

// Player Friends and Foes: the whole page's tables, for one player
$siteCards['player_friend_foe_page'] = [
    'kind' => 'page', 'page' => 'player_friend_foe', 'panel' => 'Friends and Foes', 'title' => 'Friends and Foes', 'subject' => 'player',
    'max_subjects' => 1, 'component' => 'friend-foe', 'player_props' => ['battletag' => 'battletag', 'blizzid' => 'blizz_id', 'region' => 'region'],
    'filters_prop' => 'filters', 'shared_props' => ['gametypedefault', 'urlparameters'], 'props' => ['playerloadsetting' => true],
    'filters' => ['game_type'], 'default_filters' => [], 'default_width' => 1200,
];

// Player Party
$siteCards['player_party_panel'] = [
    'kind' => 'fetch', 'page' => 'player_party', 'panel' => 'Party', 'title' => 'Party Matchups', 'subject' => 'none',
    'endpoint' => '/api/v2/player/party', 'async' => true, 'params' => ['own_party' => 1, 'game_type' => $allGameTypes],
    'component' => 'party-stats-display', 'data_prop' => 'partydata', 'props' => ['mode' => 'player'],
    'filters' => array_merge(['player'], $profileFilters), 'default_filters' => [], 'default_width' => 1200,
];

// Player Matchups: one player with or against each hero
foreach ([
    'ally_win_rate' => ['Win Rate With', 'percent'],
    'enemy_win_rate' => ['Win Rate Against', 'percent'],
    'ally_games_played' => ['Games With', 'number'],
    'enemy_games_played' => ['Games Against', 'number'],
] as $field => [$title, $format]) {
    $siteCards["player_matchups_{$field}"] = [
        'kind' => 'stat', 'page' => 'player_matchups', 'panel' => 'Matchups', 'title' => $title, 'subject' => 'hero',
        'endpoint' => '/api/v2/player/matchups', 'params' => ['game_type' => $allGameTypes], 'rows' => 'tabledata', 'row_key' => 'name', 'value' => $field, 'format' => $format,
        'filters' => array_merge(['player'], $profileFilters), 'default_filters' => [], 'default_width' => 400,
    ];
}

// Player HP MMR Breakdown: current MMR in one game type, across players
$siteCards['player_mmr_current'] = [
    'kind' => 'stat', 'page' => 'player_mmr', 'panel' => 'Current MMR', 'title' => 'Current MMR', 'subject' => 'player',
    'endpoint' => '/api/v2/player/mmr', 'params' => ['type' => 'Player'], 'value' => 'tableData.0.mmr', 'format' => 'number',
    'selects' => [['key' => 'game_type', 'text' => 'Game Type', 'list' => 'game_types_full', 'required' => true, 'default' => 'sl']],
    'filters' => ['game_type', 'season', 'start_date', 'end_date'], 'default_filters' => [], 'default_width' => 400,
];

// Player Awards: the awards panel, which loads itself
$siteCards['player_awards_panel'] = [
    'kind' => 'page', 'page' => 'player_awards', 'panel' => 'Awards', 'title' => 'Awards', 'subject' => 'player', 'max_subjects' => 1,
    'component' => 'player-awards-panel', 'player_props' => ['battletag' => 'battletag', 'blizzid' => 'blizz_id', 'region' => 'region'],
    'params_prop' => 'params', 'params' => ['game_type' => $allGameTypes],
    'filters' => $profileFilters, 'default_filters' => ['game_type' => $allGameTypes], 'default_width' => 800,
];

// Player Match History: games played under the filters, across players
$siteCards['player_match_history_games'] = [
    'kind' => 'stat', 'page' => 'player_match_history', 'panel' => 'Match History', 'title' => 'Games Played', 'subject' => 'player',
    'endpoint' => '/api/v2/player/match/history', 'params' => ['pagination_page' => 1, 'game_type' => $allGameTypes], 'value' => 'total', 'format' => 'number',
    'filters' => $profileFilters, 'default_filters' => ['game_type' => $allGameTypes], 'default_width' => 400,
];

// Global Hero Stats: each hero's numbers on the latest patch
$globalFilters = ['game_type', 'timeframe', 'timeframe_type'];
$timeframeSelect = ['key' => 'timeframe', 'text' => 'Timeframes', 'list' => 'timeframes', 'multi' => true, 'placeholder' => 'Latest timeframe'];
foreach ([
    'win_rate' => ['Win Rate', 'percent'],
    'pick_rate' => ['Pick Rate', 'percent'],
    'ban_rate' => ['Ban Rate', 'percent'],
    'popularity' => ['Popularity', 'percent'],
    'win_rate_change' => ['Win Rate Change', 'number'],
    'influence' => ['Influence', 'number'],
    'games_played' => ['Games Played', 'number'],
] as $field => [$title, $format]) {
    $siteCards["global_hero_{$field}"] = [
        'kind' => 'stat', 'page' => 'global_hero_stats', 'panel' => 'Hero Stats', 'title' => $title, 'subject' => 'hero', 'global' => true,
        'endpoint' => '/api/v1/global/hero', 'rows' => 'data', 'row_key' => 'name', 'value' => $field, 'format' => $format,
        'selects' => [$timeframeSelect], 'filters' => $globalFilters, 'default_filters' => ['game_type' => ['sl']], 'default_width' => 400,
    ];
}

// Global Hero Overview: the whole page for one hero (its own patch range)
$siteCards['global_hero_overview_page'] = [
    'kind' => 'page', 'page' => 'global_hero_overview', 'panel' => 'Hero Overview', 'title' => 'Hero Overview', 'subject' => 'none',
    'component' => 'global-hero-overview', 'hero_prop' => 'inputhero', 'filters_prop' => 'filters',
    'shared_props' => ['heroes', 'gametypedefault', 'advancedfiltering', 'urlparameters'],
    'filters' => ['hero', 'game_type'], 'default_filters' => ['game_type' => ['sl']], 'default_width' => 1600,
];

// Global Talent Stats: one hero's builds
$siteCards['global_talents_builds'] = [
    'kind' => 'fetch', 'page' => 'global_talents', 'panel' => 'Talent Builds', 'title' => 'Talent Builds', 'subject' => 'none', 'global' => true,
    'endpoint' => '/api/v1/global/talents/build', 'async' => true, 'params' => ['talentbuildtype' => 'Popular'],
    'component' => 'global-talent-builds-section', 'data_prop' => 'talentbuilddata', 'props' => ['buildtype' => 'Popular'], 'outputs' => ['build'],
    'selects' => [$timeframeSelect], 'filters' => array_merge(['hero'], $globalFilters), 'default_filters' => ['game_type' => ['sl']], 'default_width' => 1200,
];

// Global Talent Builder: the page's pieces, one card each (DashboardTalentBuilderPanel). The picker makes a build; the
// others show the one an arrow passes them, with its hero, game type and timeframes, so they start left to a linked card
foreach ([
    'page' => ['pick', 'Talent Picker', 1000],
    'selected' => ['selected', 'Selected Build', 560],
    'combinations' => ['combinations', 'Build Combinations', 1200],
    'replays' => ['replays', 'Matching Replays', 1000],
    'paths' => ['paths', 'Talent Paths', 1200],
    'suggestions' => ['suggestions', 'Most Played From Here', 560],
] as $key => [$piece, $title, $width]) {
    $siteCards["global_talent_builder_{$key}"] = [
        'kind' => 'talent_builder', 'piece' => $piece, 'page' => 'global_talent_builder', 'panel' => 'Talent Builder', 'title' => $title, 'subject' => 'none',
        'selects' => [$timeframeSelect], 'filters' => array_merge(['hero'], $globalFilters),
        'default_filters' => $piece === 'pick' ? ['game_type' => ['sl']] : ['arrow' => ['hero', 'game_type', 'timeframe']], 'default_width' => $width,
    ] + ($piece === 'pick' ? ['outputs' => ['build'], 'layouts' => ['vertical', 'horizontal']] : []);
}

// Global Map Stats: one hero on each map
foreach (['win_rate' => ['Win Rate', 'percent'], 'ban_rate' => ['Ban Rate', 'percent'], 'games_played' => ['Games Played', 'number']] as $field => [$title, $format]) {
    $siteCards["global_maps_{$field}"] = [
        'kind' => 'stat', 'page' => 'global_maps', 'panel' => 'Map Stats', 'title' => $title, 'subject' => 'map', 'global' => true,
        'endpoint' => '/api/v1/global/hero/map', 'rows' => '', 'row_key' => 'name', 'value' => $field, 'format' => $format,
        'selects' => [$timeframeSelect], 'filters' => array_merge(['hero'], $globalFilters), 'default_filters' => ['game_type' => ['sl']], 'default_width' => 400,
    ];
}

// Global Matchups: one hero with, or against, each other hero
foreach (['ally' => 'Win Rate With', 'enemy' => 'Enemy Win Rate Against'] as $side => $title) {
    $siteCards["global_matchups_{$side}"] = [
        'kind' => 'stat', 'page' => 'global_matchups', 'panel' => 'Matchups', 'title' => $title, 'subject' => 'hero', 'global' => true,
        'endpoint' => '/api/v1/global/matchups', 'rows' => $side, 'row_key' => 'hero.name', 'value' => 'win_rate', 'format' => 'percent',
        'selects' => [$timeframeSelect], 'filters' => array_merge(['hero'], $globalFilters), 'default_filters' => ['game_type' => ['sl']], 'default_width' => 400,
    ];
}

// The global pages whose panels are drawn inline: the whole page as a card
foreach ([
    'global_matchup_talents' => ['global-matchups-talents-stats', 'Matchup Talent Stats', ['heroes', 'defaulttimeframe', 'defaulttimeframetype', 'gametypedefault', 'advancedfiltering', 'urlparameters']],
    'global_compositions' => ['compositions-stats', 'Compositional Stats', ['heroes', 'defaulttimeframe', 'defaulttimeframetype', 'gametypedefault', 'defaultbuildtype', 'advancedfiltering', 'urlparameters']],
    'global_draft' => ['global-draft-stats', 'Draft Stats', ['heroes', 'defaulttimeframe', 'defaulttimeframetype', 'gametypedefault', 'advancedfiltering', 'urlparameters']],
] as $page => [$component, $title, $shared]) {
    $siteCards["{$page}_page"] = [
        'kind' => 'page', 'page' => $page, 'panel' => $title, 'title' => $title, 'subject' => 'none',
        'component' => $component, 'hero_prop' => 'inputhero', 'filters_prop' => 'filters', 'shared_props' => $shared,
        'selects' => [$timeframeSelect], 'filters' => array_merge(['hero'], $globalFilters), 'optional' => ['hero'], 'default_filters' => ['game_type' => ['sl']], 'default_width' => 1600,
    ];
}

// Global Party
$siteCards['global_party_panel'] = [
    'kind' => 'fetch', 'page' => 'global_party', 'panel' => 'Party Stats', 'title' => 'Party Matchups', 'subject' => 'none', 'global' => true,
    'endpoint' => '/api/v2/global/party', 'async' => true,
    'component' => 'party-stats-display', 'data_prop' => 'partydata', 'props' => ['mode' => 'global'],
    'selects' => [$timeframeSelect], 'filters' => $globalFilters, 'default_filters' => ['game_type' => ['sl']], 'default_width' => 1200,
];

// Analytics: your own account. Sections as the page draws them, and their headline numbers, yours beside everyone's
$analyticsFilters = ['game_type', 'hero', 'game_map'];
foreach ([
    'deaths' => ['analytics_deaths', 'analytics-deaths', 'Deaths'],
    'map' => ['analytics_map', 'analytics-positions', 'Map & Positions'],
    'positioning' => ['analytics_positioning', 'analytics-positioning', 'Positioning'],
    'objectives' => ['analytics_objectives', 'analytics-objectives', 'Objectives & Bosses'],
    'timelines' => ['analytics_timelines', 'analytics-timelines', 'Timelines'],
    'activity' => ['analytics_activity', 'analytics-activity', 'Activity'],
    'sessions' => ['analytics_sessions', 'analytics-sessions', 'Sessions'],
    'coaching' => ['analytics_coaching', 'analytics-coaching', 'Coaching'],
    'stacks' => ['analytics_stacks', 'analytics-stacks', 'Party'],
    'games' => ['analytics_match_history', 'analytics-games', 'Match History'],
] as $tab => [$page, $component, $title]) {
    $siteCards["{$page}_section"] = [
        'kind' => 'analytics', 'page' => $page, 'panel' => $title, 'title' => $title, 'subject' => 'none', 'tab' => $tab, 'component' => $component,
        'filters' => $analyticsFilters, 'optional' => ['hero', 'game_map'], 'default_filters' => [], 'default_width' => 1200,
    ];
}
$analyticsStat = fn (string $page, string $tab, string $title, string $query, string $field, string $format, array $match = [], ?string $divide = null) => [
    'kind' => 'analytics_stat', 'page' => $page, 'panel' => 'Numbers', 'title' => $title, 'subject' => 'none', 'tab' => $tab,
    'query' => $query, 'field' => $field, 'format' => $format, 'match' => $match, 'divide_by' => $divide,
    'filters' => $analyticsFilters, 'optional' => ['hero', 'game_map'], 'default_filters' => [], 'default_width' => 400,
];
$siteCards += [
    'analytics_deaths_deathless' => $analyticsStat('analytics_deaths', 'deaths', 'Deathless Games', 'death_timing', 'deathless_share', 'ratio'),
    'analytics_deaths_first' => $analyticsStat('analytics_deaths', 'deaths', 'First Death', 'death_timing', 'avg_first_death', 'seconds'),
    'analytics_deaths_enemy_half' => $analyticsStat('analytics_deaths', 'deaths', 'Deaths On Enemy Half', 'death_context', 'enemy_half', 'ratio', [], 'deaths'),
    'analytics_deaths_ganked' => $analyticsStat('analytics_deaths', 'deaths', 'Deaths To Ganks', 'death_context', 'ganked', 'ratio', [], 'deaths'),
    'analytics_positioning_lane' => $analyticsStat('analytics_positioning', 'positioning', 'Lane Time', 'laning', 'lane_share', 'ratio', ['phase' => 'all']),
    'analytics_positioning_solo' => $analyticsStat('analytics_positioning', 'positioning', 'Laning Alone', 'laning', 'solo_lane_share', 'ratio', ['phase' => 'all']),
    'analytics_positioning_camps' => $analyticsStat('analytics_positioning', 'positioning', 'Camp Time', 'laning', 'camp_share', 'ratio', ['phase' => 'all']),
    'analytics_positioning_front_deaths' => $analyticsStat('analytics_positioning', 'positioning', 'Front-line Deaths Per 10 Fights', 'fights', 'front_deaths_10', 'number'),
    'analytics_positioning_objective_lead' => $analyticsStat('analytics_positioning', 'positioning', 'Objective Arrival (s early)', 'objectives', 'objective_lead', 'number'),
    'analytics_positioning_objective_presence' => $analyticsStat('analytics_positioning', 'positioning', 'Objective Presence', 'objectives', 'objective_presence', 'ratio'),
    'analytics_objectives_own' => $analyticsStat('analytics_objectives', 'objectives', 'Bosses Taken Per Game', 'per_game', 'own_takes', 'number'),
    'analytics_objectives_enemy' => $analyticsStat('analytics_objectives', 'objectives', 'Enemy Bosses Per Game', 'per_game', 'enemy_takes', 'number'),
    'analytics_timelines_first_ten' => $analyticsStat('analytics_timelines', 'timelines', 'First To 10', 'tier_windows', 'first_to_10', 'ratio', [], 'games'),
    'analytics_timelines_first_ten_win' => $analyticsStat('analytics_timelines', 'timelines', 'Win Rate First To 10', 'tier_windows', 'win_rate_first_to_10', 'ratio'),
    'analytics_timelines_first_objective' => $analyticsStat('analytics_timelines', 'timelines', 'Win Rate Taking First Objective', 'objective_timing', 'win_rate_first_objective', 'ratio'),
    'analytics_timelines_participation' => $analyticsStat('analytics_timelines', 'timelines', 'Takedown Participation', 'takedowns', 'participation', 'ratio'),
    'analytics_activity_level_ten' => $analyticsStat('analytics_activity', 'activity', 'Level 10 Talent', 'talent_timing', 'avg_seconds', 'seconds', ['tier' => 3]),
    'analytics_activity_level_twenty' => $analyticsStat('analytics_activity', 'activity', 'Level 20 Talent', 'talent_timing', 'avg_seconds', 'seconds', ['tier' => 6]),
];

// Esports: each league's panels, drawn by the league pages' own components
$esportsPanel = fn (string $page, string $panel, string $title, string $endpoint, string $component, array $params, array $props, array $selects, int $width = 1200, ?string $dataPath = null) => [
    'kind' => 'fetch', 'page' => $page, 'panel' => $panel, 'title' => $title, 'subject' => 'none',
    'endpoint' => $endpoint, 'params' => $params, 'data_path' => $dataPath, 'component' => $component, 'props' => $props,
    'filter_props' => ['season' => 'season', 'division' => 'division'],
    'selects' => $selects, 'filters' => array_column($selects, 'key'), 'default_filters' => [], 'default_width' => $width,
];
$seasonSelect = fn (string $list) => ['key' => 'season', 'text' => 'Season', 'list' => $list, 'required' => true, 'default' => '@first'];
$ngs = [$seasonSelect('ngs_seasons'), ['key' => 'division', 'text' => 'Division', 'list' => 'ngs_divisions']];
$siteCards += [
    'esports_ngs_standings' => $esportsPanel('esports_ngs', 'Standings', 'NGS Standings', '/api/v1/esports/ngs/standings', 'ngs-standings', [], [], $ngs),
    'esports_ngs_divisions' => $esportsPanel('esports_ngs', 'Divisions', 'NGS Divisions', '/api/v1/esports/ngs/divisions', 'ngs-divisions', [], [], [$seasonSelect('ngs_seasons')]),
    'esports_ngs_teams' => $esportsPanel('esports_ngs', 'Teams', 'NGS Teams', '/api/v1/esports/ngs/teams', 'esports-teams', [], ['esport' => 'NGS'], $ngs),
    'esports_ngs_matches' => $esportsPanel('esports_ngs', 'Recent Matches', 'NGS Recent Matches', '/api/v1/esports/ngs/matches', 'esports-recent-matches', ['pagination_page' => 1, 'esport' => 'NGS'], ['esport' => 'NGS'], $ngs, 1200, 'data'),
    'esports_ngs_heroes' => $esportsPanel('esports_ngs', 'Hero Stats', 'NGS Hero Stats', '/api/v1/esports/ngs/hero/stats', 'esports-hero-stats', ['esport' => 'NGS'], [], $ngs),
    'esports_ccl_organizations' => $esportsPanel('esports_ccl', 'Organizations', 'CCL Organizations', '/api/v1/esports/ccl/organizations', 'esports-organizations', [], ['esport' => 'CCL'], [$seasonSelect('ccl_seasons')]),
    'esports_ccl_matches' => $esportsPanel('esports_ccl', 'Recent Matches', 'CCL Recent Matches', '/api/v1/esports/ccl/matches', 'esports-recent-matches', ['pagination_page' => 1, 'esport' => 'CCL'], ['esport' => 'CCL'], [$seasonSelect('ccl_seasons')], 1200, 'data'),
    'esports_ccl_heroes' => $esportsPanel('esports_ccl', 'Hero Stats', 'CCL Hero Stats', '/api/v1/esports/ccl/hero/stats', 'esports-hero-stats', ['esport' => 'CCL'], [], [$seasonSelect('ccl_seasons')]),
    'esports_mcl_teams' => $esportsPanel('esports_masters_clash', 'Teams', 'Masters Clash Teams', '/api/v1/esports/mastersclash/teams', 'esports-organizations', [], ['esport' => 'MastersClash'], [$seasonSelect('mcl_seasons')]),
    'esports_mcl_matches' => $esportsPanel('esports_masters_clash', 'Recent Matches', 'Masters Clash Recent Matches', '/api/v1/esports/mastersclash/matches', 'esports-recent-matches', ['pagination_page' => 1, 'esport' => 'MastersClash'], ['esport' => 'MastersClash'], [$seasonSelect('mcl_seasons')], 1200, 'data'),
    'esports_mcl_heroes' => $esportsPanel('esports_masters_clash', 'Hero Stats', 'Masters Clash Hero Stats', '/api/v1/esports/mastersclash/hero/stats', 'esports-hero-stats', ['esport' => 'MastersClash'], [], [$seasonSelect('mcl_seasons')]),
    'esports_hi_teams' => $esportsPanel('esports_heroes_international', 'Main Event', 'Heroes International Teams', '/api/v1/esports/heroesinternational/teams', 'esports-organizations', ['esport' => 'hi'], ['esport' => 'hi'], [$seasonSelect('hi_seasons')]),
    'esports_hi_heroes' => $esportsPanel('esports_heroes_international', 'Main Event', 'Heroes International Hero Stats', '/api/v1/esports/heroesinternational/hero/stats', 'esports-hero-stats', ['esport' => 'hi'], [], [$seasonSelect('hi_seasons')]),
    'esports_hi_nc_teams' => $esportsPanel('esports_heroes_international', 'Nations Cup', 'Nations Cup Teams', '/api/v1/esports/heroesinternational/teams', 'esports-organizations', ['esport' => 'hi_nc'], ['esport' => 'hi_nc'], [$seasonSelect('hi_nc_seasons')]),
    'esports_hi_nc_heroes' => $esportsPanel('esports_heroes_international', 'Nations Cup', 'Nations Cup Hero Stats', '/api/v1/esports/heroesinternational/hero/stats', 'esports-hero-stats', ['esport' => 'hi_nc'], ['lowSampleGames' => 2], [$seasonSelect('hi_nc_seasons')]),
    'esports_nutcup_heroes' => $esportsPanel('esports_nutcup', 'Hero Stats', 'NutCup Hero Stats', '/api/v1/esports/nutcup/hero/stats', 'esports-hero-stats', ['esport' => 'NutCup'], ['lowSampleGames' => 2], [$seasonSelect('nut_cup_seasons')]),
    'esports_other_matches' => $esportsPanel('esports_other', 'Recent Matches', 'Other Esports Recent Matches', '/api/v1/esports/other/get/all/matches', 'esports-recent-matches', ['pagination_page' => 1], ['esport' => 'Other'], [], 1200, 'data'),
];
// One NGS division's season totals
foreach ([
    'total_games' => ['Games Played', 'number'],
    'kills' => ['Kills', 'number'],
    'takedowns' => ['Takedowns', 'number'],
    'hero_damage' => ['Avg Hero Damage', 'number'],
    'siege_damage' => ['Avg Siege Damage', 'number'],
    'healing' => ['Avg Healing', 'number'],
    'avg_game_length' => ['Avg Game Length', 'seconds'],
] as $field => [$title, $format]) {
    $siteCards["esports_ngs_division_{$field}"] = [
        'kind' => 'value', 'page' => 'esports_ngs', 'panel' => 'One Division', 'title' => $title, 'subject' => 'none',
        'endpoint' => '/api/v1/esports/ngs/division/single', 'value' => $field, 'format' => $format,
        'selects' => [$seasonSelect('ngs_seasons'), ['key' => 'division', 'text' => 'Division', 'list' => 'ngs_divisions', 'required' => true]],
        'filters' => ['season', 'division'], 'default_filters' => [], 'default_width' => 400,
    ];
}
$siteCards['esports_other_total'] = [
    'kind' => 'value', 'page' => 'esports_other', 'panel' => 'Recent Matches', 'title' => 'Matches Recorded', 'subject' => 'none',
    'endpoint' => '/api/v1/esports/other/get/all/matches', 'params' => ['pagination_page' => 1], 'value' => 'total', 'format' => 'number',
    'filters' => [], 'default_filters' => [], 'default_width' => 400,
];

// Tools Activity: unique players
$siteCards['tools_activity_month'] = [
    'kind' => 'value', 'page' => 'tools_activity', 'panel' => 'Unique Players', 'title' => 'Unique Players This Month', 'subject' => 'none',
    'endpoint' => '/api/v1/tools/activity/players/unique', 'params' => ['game_type' => null, 'region' => null], 'value' => '-1.unique_players', 'format' => 'number',
    'filters' => [], 'default_filters' => [], 'default_width' => 400,
];
$siteCards['tools_activity_chart'] = [
    'kind' => 'fetch', 'page' => 'tools_activity', 'panel' => 'Unique Players', 'title' => 'Unique Players By Month', 'subject' => 'none',
    'endpoint' => '/api/v1/tools/activity/players/unique', 'params' => ['game_type' => null, 'region' => null],
    'component' => 'line-chart', 'props' => ['dataAttribute' => 'unique_players'],
    'filters' => [], 'default_filters' => [], 'default_width' => 1200,
];

// Tools Drafter is an interactive tool: the whole tool as a card
$siteCards['tools_drafter_page'] = [
    'kind' => 'page', 'page' => 'tools_drafter', 'panel' => 'Drafter', 'title' => 'Drafter', 'subject' => 'none',
    'component' => 'drafter', 'filters_prop' => 'filters', 'shared_props' => ['heroes', 'gametypedefault', 'urlparameters'],
    'filters' => [], 'default_filters' => [], 'default_width' => 1600,
];

// Where a card's numbers come from: the page browser's groups say it there, a card on its own has to. Global cards in
// their title, the others under it
foreach ($siteCards as $key => $card) {
    if (str_starts_with($card['page'], 'global_')) {
        $siteCards[$key]['title'] = 'Global '.$card['title'];
    } elseif ($card['kind'] === 'analytics_stat') {
        $siteCards[$key]['origin'] = 'Analytics';
    } elseif (str_starts_with($card['page'], 'esports_ngs') && $card['kind'] === 'value') {
        $siteCards[$key]['origin'] = 'NGS';
    }
}

return [
    'max_subjects' => 20,

    // The page browser's groups and pages, in the nav's order (nav.blade.php, navPlayerMenuItems.blade.php); a page
    // with no cards yet is still listed, with nothing to add
    'groups' => [
        'player' => 'Player',
        'global' => 'Global Hero Stats',
        'analytics' => 'Analytics',
        'esports' => 'Esports',
        'tools' => 'Tools',
        'blocks' => 'Building Blocks',
        'workflows' => 'Workflows',
    ],

    'pages' => [
        'profile' => ['name' => 'Profile', 'group' => 'player'],
        'player_heroes' => ['name' => 'Heroes', 'group' => 'player'],
        'player_maps' => ['name' => 'Maps', 'group' => 'player'],
        'player_talents' => ['name' => 'Talents', 'group' => 'player'],
        'player_friend_foe' => ['name' => 'Friends and Foes', 'group' => 'player'],
        'player_party' => ['name' => 'Party', 'group' => 'player'],
        'player_roles' => ['name' => 'Roles', 'group' => 'player'],
        'player_matchups' => ['name' => 'Matchups', 'group' => 'player'],
        'player_mmr' => ['name' => 'HP MMR Breakdown', 'group' => 'player'],
        'player_awards' => ['name' => 'Awards', 'group' => 'player'],
        'player_match_history' => ['name' => 'Match History', 'group' => 'player'],
        'player_latest_match' => ['name' => 'Latest Match', 'group' => 'player'],

        'global_hero_stats' => ['name' => 'Hero Stats', 'group' => 'global'],
        'global_hero_overview' => ['name' => 'Hero Overview', 'group' => 'global'],
        'global_talents' => ['name' => 'Talent Stats', 'group' => 'global'],
        'global_talent_builder' => ['name' => 'Talent Builder', 'group' => 'global'],
        'global_maps' => ['name' => 'Map Stats', 'group' => 'global'],
        'global_matchups' => ['name' => 'Matchup Stats', 'group' => 'global'],
        'global_matchup_talents' => ['name' => 'Matchup Talent Stats', 'group' => 'global'],
        'global_compositions' => ['name' => 'Compositional Stats', 'group' => 'global'],
        'global_party' => ['name' => 'Party Stats', 'group' => 'global'],
        'global_draft' => ['name' => 'Draft Stats', 'group' => 'global'],
        'global_leaderboard' => ['name' => 'Leaderboards', 'group' => 'global'],
        'heroes' => ['name' => 'Heroes', 'group' => 'global'],

        'analytics_summary' => ['name' => 'Summary', 'group' => 'analytics'],
        'analytics_deaths' => ['name' => 'Deaths', 'group' => 'analytics'],
        'analytics_map' => ['name' => 'Map & Positions', 'group' => 'analytics'],
        'analytics_positioning' => ['name' => 'Positioning', 'group' => 'analytics'],
        'analytics_objectives' => ['name' => 'Objectives & Bosses', 'group' => 'analytics'],
        'analytics_timelines' => ['name' => 'Timelines', 'group' => 'analytics'],
        'analytics_activity' => ['name' => 'Activity', 'group' => 'analytics'],
        'analytics_sessions' => ['name' => 'Sessions', 'group' => 'analytics'],
        'analytics_coaching' => ['name' => 'Coaching', 'group' => 'analytics'],
        'analytics_stacks' => ['name' => 'Party', 'group' => 'analytics'],
        'analytics_match_history' => ['name' => 'Match History', 'group' => 'analytics'],

        'esports_ngs' => ['name' => 'NGS', 'group' => 'esports'],
        'esports_ccl' => ['name' => 'CCL', 'group' => 'esports'],
        'esports_masters_clash' => ['name' => 'Masters Clash', 'group' => 'esports'],
        'esports_heroes_international' => ['name' => 'Heroes International', 'group' => 'esports'],
        'esports_nutcup' => ['name' => 'NutCup', 'group' => 'esports'],
        'esports_other' => ['name' => 'Other', 'group' => 'esports'],

        'tools_activity' => ['name' => 'Activity', 'group' => 'tools'],
        'tools_drafter' => ['name' => 'Drafter', 'group' => 'tools'],
        'tools_match_search' => ['name' => 'Replay Search', 'group' => 'tools'],

        'site_blocks' => ['name' => 'Site Blocks', 'group' => 'blocks'],

        'blueprints' => ['name' => 'Blueprints', 'group' => 'workflows'],
        'workflow_pickers' => ['name' => 'Pickers', 'group' => 'workflows'],
        'workflow_groups' => ['name' => 'Groups', 'group' => 'workflows'],
    ],

    // The site's own colours (tailwind.config.js), for notes, text, shapes and pins
    'colors' => [
        'lyellow' => '#ffd465',
        'quest' => '#e4b800',
        'yellow' => '#d98c40',
        'lred' => '#e44a23',
        'purple' => '#a855f7',
        'lblue' => '#315bb6',
        'blue' => '#213d7a',
        'teal' => '#008b8b',
        'lteal' => '#00c0c0',
        'green' => '#22c55e',
        'win' => '#8cd9b8',
        'soft' => '#c9cdd6',
        'surface-4' => '#393e4d',
        'white' => '#ffffff',
    ],

    // Ready-made workflows: cards placed from the middle of the view (x, y offsets; width optional), arrows [from, to,
    // what it passes] between them by index. asks: what's picked before it's laid out (hero, player)
    'blueprints' => [
        'hero_deep_dive' => [
            'title' => 'Hero Deep Dive', 'blueprint' => true, 'page' => 'blueprints', 'panel' => 'Global',
            'description' => 'Pick a hero: its win rate, maps and top builds, the top build opened in the Talent Picker with its win rate beside it, and its win rate with the teammates you pick in the three Hero Pickers on the right.',
            'asks' => ['hero'],
            'cards' => [
                ['type' => 'block_hero', 'x' => -900, 'y' => 0],
                ['type' => 'global_hero_win_rate', 'x' => -460, 'y' => 0],
                ['type' => 'global_maps_win_rate', 'x' => 0, 'y' => 0, 'filters' => ['maps' => '@all']],
                ['type' => 'global_matchups_ally', 'x' => 460, 'y' => 0],
                ['type' => 'global_talents_builds', 'x' => -460, 'y' => 700],
                ['type' => 'global_talent_builder_page', 'x' => -460, 'y' => 1500],
                ['type' => 'global_talent_builder_selected', 'x' => 600, 'y' => 1500],
                // Teammates to compare, picked on the board
                ['type' => 'block_hero', 'x' => 920, 'y' => 0, 'fill' => false],
                ['type' => 'block_hero', 'x' => 920, 'y' => 300, 'fill' => false],
                ['type' => 'block_hero', 'x' => 920, 'y' => 600, 'fill' => false],
            ],
            'arrows' => [[0, 1, 'hero'], [0, 2, 'hero'], [0, 3, 'hero'], [0, 4, 'hero'], [4, 5, 'build'], [5, 6, 'build'], [7, 3, 'compare'], [8, 3, 'compare'], [9, 3, 'compare']],
        ],
        'player_on_hero' => [
            'title' => 'Player On A Hero', 'blueprint' => true, 'page' => 'blueprints', 'panel' => 'Player',
            'description' => 'Pick a player and a hero: their win rate and games on it, hero MMR and most played builds; change either picker to update every card.',
            'asks' => ['hero', 'player'],
            'cards' => [
                ['type' => 'block_player', 'x' => -900, 'y' => 0],
                ['type' => 'block_hero', 'x' => -900, 'y' => 300],
                ['type' => 'player_heroes_win_rate', 'x' => -460, 'y' => 0],
                ['type' => 'player_heroes_games_played', 'x' => 0, 'y' => 0],
                ['type' => 'player_heroes_mmr_panel', 'x' => -460, 'y' => 300],
                ['type' => 'player_talents_builds', 'x' => -460, 'y' => 800],
            ],
            'arrows' => [[0, 2, 'player'], [1, 2, 'hero'], [0, 3, 'player'], [1, 3, 'hero'], [0, 4, 'player'], [1, 4, 'hero'], [0, 5, 'player'], [1, 5, 'hero']],
        ],
        'player_profile' => [
            'title' => 'Player Profile', 'blueprint' => true, 'page' => 'blueprints', 'panel' => 'Player',
            'description' => 'A player\'s overview, MMR and recent matches, all fed by one Player picker.',
            'asks' => ['player'],
            'cards' => [
                ['type' => 'block_player', 'x' => -900, 'y' => 0],
                ['type' => 'profile_overview_panel', 'x' => -460, 'y' => 0],
                ['type' => 'profile_mmr_panel', 'x' => 420, 'y' => 0],
                ['type' => 'profile_matches_panel', 'x' => -460, 'y' => 900],
            ],
            'arrows' => [[0, 1, 'player'], [0, 2, 'player'], [0, 3, 'player']],
        ],
        'ngs_season' => [
            'title' => 'NGS Season', 'blueprint' => true, 'page' => 'blueprints', 'panel' => 'Esports',
            'description' => 'The newest NGS season\'s standings, teams and hero stats.',
            'asks' => [],
            'cards' => [
                ['type' => 'esports_ngs_standings', 'x' => -600, 'y' => 0],
                ['type' => 'esports_ngs_teams', 'x' => 660, 'y' => 0],
                ['type' => 'esports_ngs_heroes', 'x' => -600, 'y' => 1100],
            ],
            'arrows' => [],
        ],
    ],

    // Text sizes in canvas px
    'text_sizes' => ['sm' => 14, 'md' => 18, 'lg' => 24, 'xl' => 32],

    'shapes' => ['rect', 'circle', 'diamond'],

    // Arrows: path, line width in canvas px, and the look a new one starts with
    'arrows' => [
        'paths' => ['bezier', 'straight', 'step'],
        'widths' => ['sm' => 1.5, 'md' => 2.5, 'lg' => 4],
        'heads' => ['none', 'end', 'both'],
        'style' => ['path' => 'bezier', 'color' => 'white', 'width' => 'md', 'dashed' => false, 'heads' => 'end'],
    ],

    'items' => [
        'note' => [
            'title' => 'Sticky note',
            'width' => 200,
            'height' => 200,
            'content' => ['text' => '', 'color' => 'lyellow', 'size' => 'md', 'bold' => false, 'italic' => false, 'align' => 'left'],
        ],
        'text' => [
            'title' => 'Text',
            'width' => 300,
            'height' => 60,
            'content' => ['text' => '', 'color' => 'white', 'size' => 'lg', 'bold' => false, 'italic' => false, 'align' => 'left'],
        ],
        // An area: the cards on it are linked, its pickers setting what the others show
        'group' => [
            'title' => 'Group', 'page' => 'workflow_groups', 'panel' => 'Groups',
            'description' => 'An area to drop cards in: its pickers set every card in it, and one arrow out of it sets cards elsewhere.',
            'width' => 900,
            'height' => 600,
            'content' => ['text' => 'Group', 'color' => 'teal', 'size' => 'md', 'bold' => true, 'italic' => false, 'align' => 'left'],
        ],
        'shape' => [
            'title' => 'Shape',
            'width' => 200,
            'height' => 140,
            'content' => ['text' => '', 'color' => 'teal', 'size' => 'md', 'bold' => false, 'italic' => false, 'align' => 'center', 'shape' => 'rect'],
        ],
        'pin' => [
            'title' => 'Pin',
            'width' => 160,
            'height' => 40,
            'content' => ['text' => '', 'color' => 'lred', 'size' => 'md', 'bold' => false, 'italic' => false, 'align' => 'left'],
        ],

        // Site blocks: the site's own pieces to lay out a page of your own, listed in the page browser (page, panel).
        // Width is set by the right edge; height follows the content
        'block_table' => [
            'title' => 'Table', 'block' => true, 'page' => 'site_blocks', 'panel' => 'Layout', 'width' => 600, 'height' => null,
            'content' => ['header' => true, 'rows' => [['Column 1', 'Column 2', 'Column 3'], ['', '', ''], ['', '', '']]],
        ],
        'block_panel' => [
            'title' => 'Panel', 'block' => true, 'page' => 'site_blocks', 'panel' => 'Layout', 'width' => 500, 'height' => null,
            'content' => ['title' => 'Panel', 'body' => ''],
        ],
        'block_tabs' => [
            'title' => 'Tabs', 'block' => true, 'page' => 'site_blocks', 'panel' => 'Layout', 'width' => 600, 'height' => null,
            'content' => ['tabs' => [['label' => 'Tab 1', 'body' => ''], ['label' => 'Tab 2', 'body' => '']]],
        ],
        'block_stat' => [
            'title' => 'Stat Box', 'block' => true, 'page' => 'site_blocks', 'panel' => 'Pieces', 'width' => 240, 'height' => null,
            'content' => ['title' => 'Stat', 'value' => '0', 'caption' => ''],
        ],
        // Pickers: a hero or player that every arrow out of it passes on to the cards it points at
        'block_hero' => [
            'title' => 'Hero Picker', 'block' => true, 'page' => 'workflow_pickers', 'panel' => 'Pickers', 'width' => 360, 'height' => null,
            'outputs' => ['hero'], 'content' => ['hero' => ''],
        ],
        'block_player' => [
            'title' => 'Player Picker', 'block' => true, 'page' => 'workflow_pickers', 'panel' => 'Pickers', 'width' => 360, 'height' => null,
            'outputs' => ['player'], 'content' => ['player' => null],
        ],
        'block_timeframe' => [
            'title' => 'Timeframe Picker', 'block' => true, 'page' => 'workflow_pickers', 'panel' => 'Pickers', 'width' => 360, 'height' => null,
            'outputs' => ['timeframe'], 'content' => ['timeframe' => [], 'timeframe_type' => null],
        ],
        'block_game_type' => [
            'title' => 'Game Type Picker', 'block' => true, 'page' => 'workflow_pickers', 'panel' => 'Pickers', 'width' => 360, 'height' => null,
            'outputs' => ['game_type'], 'content' => ['game_type' => ['sl']],
        ],
        'block_map' => [
            'title' => 'Map Picker', 'block' => true, 'page' => 'workflow_pickers', 'panel' => 'Pickers', 'width' => 360, 'height' => null,
            'outputs' => ['map'], 'content' => ['maps' => []],
        ],
        'block_role' => [
            'title' => 'Role Picker', 'block' => true, 'page' => 'workflow_pickers', 'panel' => 'Pickers', 'width' => 360, 'height' => null,
            'outputs' => ['role'], 'content' => ['roles' => []],
        ],
        'block_button' => [
            'title' => 'Button', 'block' => true, 'page' => 'site_blocks', 'panel' => 'Pieces', 'width' => 200, 'height' => null,
            'content' => ['text' => 'Button', 'href' => '', 'color' => 'teal'],
        ],
    ],

    'cards' => [
        'profile_overview_panel' => $profilePanel('overview', 'Overview', 'Player Overview', 800),
        'profile_account_level' => $profileStat('Overview', 'Account Level', 'account_level'),
        'profile_win_rate' => $profileStat('Overview', 'Win Rate', 'win_rate', 'percent'),
        'profile_wins' => $profileStat('Overview', 'Wins', 'wins'),
        'profile_losses' => $profileStat('Overview', 'Losses', 'losses'),
        'profile_first_to_ten' => $profileStat('Overview', 'First To Ten Win Rate', 'first_to_ten_win_rate', 'percent'),
        'profile_second_to_ten' => $profileStat('Overview', 'Second To Ten Win Rate', 'second_to_ten_win_rate', 'percent'),
        'profile_kdr' => $profileStat('Overview', 'KDR', 'kdr'),
        'profile_kda' => $profileStat('Overview', 'KDA', 'kda'),
        'profile_mvp_rate' => $profileStat('Overview', 'MVP Rate', 'mvp_rate', 'percent'),
        'profile_time_on_fire' => $profileStat('Overview', 'AVG. Time On Fire', 'average_time_on_fire', 'duration'),
        'profile_time_played' => $profileStat('Overview', 'Total Time Played', 'total_time_played', 'duration'),

        'profile_roles_panel' => $profilePanel('roles', 'Role', 'Role Win Rates'),
        'profile_bruiser_win_rate' => $profileStat('Role', 'Bruiser Win Rate', 'bruiser_win_rate', 'percent'),
        'profile_healer_win_rate' => $profileStat('Role', 'Healer Win Rate', 'healer_win_rate', 'percent'),
        'profile_melee_assassin_win_rate' => $profileStat('Role', 'Melee Assassin Win Rate', 'melee_assassin_win_rate', 'percent'),
        'profile_ranged_assassin_win_rate' => $profileStat('Role', 'Ranged Assassin Win Rate', 'ranged_assassin_win_rate', 'percent'),
        'profile_support_win_rate' => $profileStat('Role', 'Support Win Rate', 'support_win_rate', 'percent'),
        'profile_tank_win_rate' => $profileStat('Role', 'Tank Win Rate', 'tank_win_rate', 'percent'),

        'profile_party_panel' => $profilePanel('party', 'Party Size', 'Party Size'),
        'profile_solo_win_rate' => $profileStat('Party Size', 'Solo Win Rate', 'stack_one_win_rate', 'percent'),
        'profile_duo_win_rate' => $profileStat('Party Size', 'Duo Win Rate', 'stack_two_win_rate', 'percent'),
        'profile_three_stack_win_rate' => $profileStat('Party Size', '3 Players Win Rate', 'stack_three_win_rate', 'percent'),
        'profile_four_stack_win_rate' => $profileStat('Party Size', '4 Players Win Rate', 'stack_four_win_rate', 'percent'),
        'profile_five_stack_win_rate' => $profileStat('Party Size', '5 Players Win Rate', 'stack_five_win_rate', 'percent'),

        'profile_mmr_panel' => $profilePanel('mmr', 'Heroes Profile MMR', 'Heroes Profile MMR', 800),
        'profile_qm_mmr' => $profileStat('Heroes Profile MMR', 'Quick Match MMR', 'qm_mmr_data.mmr'),
        'profile_ud_mmr' => $profileStat('Heroes Profile MMR', 'Unranked Draft MMR', 'ud_mmr_data.mmr'),
        'profile_hl_mmr' => $profileStat('Heroes Profile MMR', 'Hero League MMR', 'hl_mmr_data.mmr'),
        'profile_tl_mmr' => $profileStat('Heroes Profile MMR', 'Team League MMR', 'tl_mmr_data.mmr'),
        'profile_sl_mmr' => $profileStat('Heroes Profile MMR', 'Storm League MMR', 'sl_mmr_data.mmr'),
        'profile_ar_mmr' => $profileStat('Heroes Profile MMR', 'ARAM MMR', 'ar_mmr_data.mmr'),

        'profile_sl_rank_panel' => $profilePanel('sl_rank', 'Storm League Rank', 'Storm League Rank', 400, []),
        'profile_weekday_panel' => $profilePanel('weekday', 'Week Day', 'Week Day / Time of Day'),
        'profile_matches_panel' => $profilePanel('matches', 'Recent Matches', 'Recent Matches', 1200),
    ] + $siteCards,
];
