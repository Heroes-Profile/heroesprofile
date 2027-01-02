<?php

// Card types for /Dashboard, browsed by page in the Add card window. DashboardController only saves these
// types with these filter keys; the endpoint checks the values when the card loads.
//
// Every card:
//   kind            'panel' (a whole panel as its page draws it) or 'stat' (one stat across its subjects)
//                   or 'recipe' (the user's own steps, kept in its filters as recipe: { name, comment, steps, min_games, show, value, across, compare })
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
//   frameless       it can drop its title and frame and be the page's own card (filters.bare)
//   section         which of that component's panels (dashboard-profile-panel draws several)
// A stat card also has:
//   value           dot path to the stat in the response
//   rows            when one call returns every subject: dot path to the list, and row_key, the field naming the subject
//   format          'percent', 'number' or 'duration'
//   split           a percentage's bar is red under the first and yellow under the second; without one, a win rate's
//                   colours. [0, 0]: always teal, for one that's neither good nor bad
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
    'frameless' => true,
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

// The player pages a Player Page Top can be the top of, and the filters each has besides game type, season and dates:
//   endpoint        the page's own data, whose loading the top's Filter button shows; a list where it has several
//   filters         hero, role, game_map, minimumgames, groupsize, result or ff_battletag (Find Player) as the page has them
//   props           more props for its filters
//   hero_view       the page is about the hero picked in it (/Talents/Abathur), chosen above its heading
//   card            the page's panels in one card, and its key
$playerPages = [
    'player_heroes' => ['endpoint' => '/api/v2/player/heroes/all', 'filters' => ['hero', 'role', 'game_map', 'minimumgames'], 'card' => 'player_heroes_page', 'component' => 'player-heroes-all-stats', 'title' => 'All Heroes'],
    'player_maps' => ['endpoint' => '/api/v2/player/maps/all', 'filters' => ['hero', 'role', 'minimumgames'], 'card' => 'player_maps_page', 'component' => 'player-maps-all-stats', 'title' => 'All Maps'],
    'player_roles' => ['endpoint' => '/api/v2/player/roles/all', 'filters' => ['hero', 'game_map', 'minimumgames'], 'card' => 'player_roles_page', 'component' => 'player-roles-all-stats', 'title' => 'All Roles'],
    'player_party' => ['endpoint' => '/api/v2/player/party', 'filters' => ['hero', 'game_map'], 'card' => 'player_party_page', 'component' => 'player-party', 'title' => 'Party Statistics'],
    'player_friend_foe' => ['endpoint' => '/api/v2/player/friendfoe', 'filters' => ['hero', 'game_map', 'groupsize'], 'props' => ['overrideGroupSizeRemoval' => true], 'card' => 'player_friend_foe_page', 'component' => 'friend-foe', 'title' => 'Friends and Foes'],
    'player_match_history' => [
        'endpoint' => '/api/v2/player/match/history', 'filters' => ['hero', 'role', 'game_map', 'groupsize', 'result', 'ff_battletag', 'ff_blizzid', 'ff_region'],
        'props' => ['multiheroandrole' => true, 'groupsizeadvanced' => true, 'hideadvancedfilteringbutton' => false], 'card' => 'player_match_history_page', 'component' => 'player-match-history', 'title' => 'Match History',
    ],
    'player_talents' => [
        'endpoint' => ['/api/v2/player/talents', '/api/v2/player/talents/build/heroes'], 'filters' => ['hero', 'game_map'], 'hero_view' => true,
        'card' => 'player_talents_page', 'component' => 'player-talents', 'title' => 'Talent Statistics',
    ],
    'player_matchups' => ['endpoint' => '/api/v2/player/matchups', 'filters' => ['hero', 'game_map'], 'card' => 'player_matchups_page', 'component' => 'player-matchup', 'title' => 'Matchups'],
    'player_mmr' => [
        'endpoint' => '/api/v2/player/mmr', 'filters' => ['hero', 'role', 'game_map'],
        'props' => ['includegametypefull' => false, 'includesinglegametypefull' => true, 'playerheroroletype' => true, 'rolerequired' => true, 'herorequired' => true],
        'card' => 'player_mmr_page', 'component' => 'mmr-data', 'title' => 'Heroes Profile MMR',
    ],
    'player_awards' => ['endpoint' => '/api/v2/player/awards', 'filters' => ['hero', 'role', 'game_map'], 'card' => 'player_awards_page', 'component' => 'player-awards', 'title' => 'Awards'],
];
$pageSelects = [
    'minimumgames' => ['key' => 'minimumgames', 'text' => 'Minimum Games', 'list' => 'minimum_games'],
    'groupsize' => ['key' => 'groupsize', 'text' => 'Group Size', 'list' => 'group_size'],
    'result' => ['key' => 'result', 'text' => 'Result', 'list' => 'match_result'],
];
foreach ($playerPages as $page => $item) {
    $siteCards[$item['card']] = [
        'kind' => 'page', 'body' => true, 'page' => $page, 'panel' => 'Whole Page', 'title' => $item['title'], 'subject' => 'player', 'max_subjects' => 1,
        'component' => $item['component'], 'frameless' => true, 'selects' => array_values(array_intersect_key($pageSelects, array_flip($item['filters']))),
        'optional' => ['hero', 'game_map', 'role'],
        'filters' => array_merge($profileFilters, $item['filters']), 'default_filters' => ['bare' => true], 'default_width' => 1966,
    ];
}

// Single Match, or with no match opened on it the player's latest one (/Player/.../Match/Latest)
$siteCards['single_match_page'] = [
    'kind' => 'page', 'body' => true, 'latest_match' => true, 'page' => 'player_match_history', 'panel' => 'Whole Page', 'title' => 'Latest Match', 'subject' => 'player', 'max_subjects' => 1,
    'component' => 'single-match', 'frameless' => true, 'filters' => ['replay_id'], 'default_filters' => ['bare' => true], 'default_width' => 1966,
];

// MMR is one game type's
$siteCards['player_mmr_page']['selects'] = [['key' => 'game_type', 'text' => 'Game Type', 'list' => 'game_types_full']];

// Global Hero Stats: each hero's numbers on the latest patch
// Is Matchmaking Fair?'s longer look: every patch since 2.55.8, December 2024. No more than two major patches, which is all
// someone logged out may pick
$longLook = ['timeframe' => ['2.57.1', '2.57.0', '2.55.17', '2.55.16', '2.55.15', '2.55.14', '2.55.13', '2.55.12', '2.55.10', '2.55.9', '2.55.8'], 'timeframe_type' => 'major_grouped'];
$aboutRatings = 'How often a team of 5 beats five solos, by its average MMR before the game next to theirs. With ratings within 100 the team of 5 wins slightly more than half. When five solos meet a team of 5 and the ratings are far apart, the solos are usually the higher rated side. The games shown on a bar count once for each of the team\'s five players.';
$aboutSolos = 'The same games, counted once for each solo player, whoever filled the rest of their team. A big party is three or more who queued together. Since patch 2.57.1.98858, the solo in a quad\'s team meets teams of 5 far more than any other solo.';
// How often a solo player meets a team of 5, a quad or more, and a triple or more
$soloAgainst = [
    ['do' => 'only', 'key' => 'only_1', 'name' => 'Solo players against a team of 5', 'when' => ['party_size' => [1], 'enemy_party' => [5]], 'columns' => ['games'], 'min_games' => 10],
    ['do' => 'only', 'key' => 'only_2', 'name' => 'Solo players against a quad or more', 'when' => ['party_size' => [1], 'enemy_party' => [4, 5]], 'columns' => ['games'], 'min_games' => 10],
    ['do' => 'only', 'key' => 'only_3', 'name' => 'Solo players against a triple or more', 'when' => ['party_size' => [1], 'enemy_party' => [3, 4, 5]], 'columns' => ['games'], 'min_games' => 10],
    ['do' => 'only', 'key' => 'only_4', 'name' => 'Solo players', 'when' => ['party_size' => [1]], 'columns' => ['games'], 'min_games' => 10],
    ...array_map(fn ($name, $number) => ['do' => 'math', 'key' => "math_$number", 'name' => $name, 'format' => 'percent', 'parts' => [['num' => 100], ['op' => '*'], ['col' => "only_{$number}_games"], ['op' => '/'], ['col' => 'only_4_games']]],
        ['Met a team of 5', 'Met a quad or more', 'Met a triple or more'], [1, 2, 3]),
];
$conjecture = 'Conjecture. The numbers are measured: from patch 2.57.1.98858 on, Storm League teams of 5 mostly meet quads and other teams of 5, and five solos rarely meet a quad or a triple. The one solo in a quad\'s team is the exception, and meets teams of 5 far more than before. In Europe every team of 5 met one of those, in the Americas most, less so at quiet hours, and in Korea nothing changed. Quick Match and ARAM did not change either. That Blizzard changed matchmaking with that patch is our guess, not something they have said.';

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
        ...(in_array($field, ['pick_rate', 'ban_rate', 'popularity'], true) ? ['split' => [0, 0]] : []),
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

// The global pages a Global Page Top can be the top of. The top and the card under it are both the page's own component
// (utils/globalPage.js), as its heading and filters and as its panels:
//   hero        it's about the hero picked in it
//   pair        it's about two heroes, both picked in its card
//   game_types  what it starts on, when not the account's own
//   player_game_types  starts on the player pages' game types
//   filters     more its card takes than the page's address
//   page        the add panel's page for it, when not its own
//   settings    more of what its blade gives it
$globalPages = [
    'global_hero_stats' => ['component' => 'global-hero-stats', 'title' => 'Hero Stats', 'settings' => ['defaultbuildtype', 'herostatsbanphases', 'authenticated']],
    'global_hero_overview' => ['component' => 'global-hero-overview', 'title' => 'Hero Overview', 'hero' => true],
    'global_talents' => ['component' => 'global-talents-stats', 'title' => 'Talent Stats', 'hero' => true, 'settings' => ['defaultbuildtype', 'talentstatsstyle']],
    'global_talent_builder' => ['component' => 'global-talents-builder', 'title' => 'Talent Builder', 'hero' => true, 'settings' => ['defaultbuildtype', 'talentbuilderstyle', 'talentbuilderload', 'talentbuilderwinrates', 'authenticated']],
    'global_maps' => ['component' => 'global-hero-map-stats', 'title' => 'Map Stats', 'hero' => true],
    'global_matchups' => ['component' => 'global-matchups-stats', 'title' => 'Matchup Stats', 'hero' => true],
    'global_matchup_talents' => ['component' => 'global-matchups-talents-stats', 'title' => 'Matchup Talent Stats', 'hero' => true, 'pair' => true],
    'global_compositions' => ['component' => 'compositions-stats', 'title' => 'Compositional Stats', 'settings' => ['defaultbuildtype']],
    'global_party' => ['component' => 'global-party-stats', 'title' => 'Party Stats'],
    'global_draft' => ['component' => 'global-draft-stats', 'title' => 'Draft Stats', 'hero' => true, 'game_types' => ['sl']],
    'global_leaderboard' => ['component' => 'global-leaderboard', 'title' => 'Leaderboard'],
    // Not a global page, but made of the same two cards; section: one of its sections alone, else its tabs
    'analytics' => ['component' => 'dashboard-analytics-page', 'title' => 'Analytics', 'player_game_types' => true, 'filters' => ['section'], 'page' => 'analytics_summary'],
];
// The esports pages, two cards each as well (DashboardEsportsPage):
//   draws     the page's component
//   season    its list of seasons; it opens on the newest
//   sections  its tabs, one card each on the workflow board
//   address   what its address names, so what it's about: a link to one on the board fills it in
//   empty     what it says until then
//   contact   it ends with the league pages' Contact Us link
$esportsPages = [
    'esports_home' => ['draws' => 'esports-main', 'title' => 'Esports', 'page' => 'esports_other'],
    'esports_ngs' => ['draws' => 'ngs-main', 'title' => 'NGS', 'season' => 'ngs_seasons', 'sections' => ['standings', 'divisions', 'teams', 'playerSearch', 'recentMatches', 'overallHeroStats', 'overallTalentStats'], 'contact' => true],
    'esports_ccl' => ['draws' => 'ccl-main', 'title' => 'CCL', 'season' => 'ccl_seasons', 'sections' => ['organizations', 'recentMatches', 'overallHeroStats', 'overallTalentStats'], 'contact' => true],
    'esports_masters_clash' => ['draws' => 'masters-clash-main', 'title' => 'Masters Clash', 'season' => 'mcl_seasons', 'sections' => ['teams', 'recentMatches', 'overallHeroStats', 'overallTalentStats'], 'contact' => true],
    'esports_tournaments' => ['draws' => 'heroes-international-entry', 'title' => 'Heroes International Tournaments', 'page' => 'esports_heroes_international'],
    'esports_heroes_international' => ['draws' => 'heroes-international-main', 'title' => 'Heroes International', 'season' => 'hi_seasons', 'sections' => ['teams', 'recentMatches', 'overallHeroStats', 'overallTalentStats'], 'contact' => true],
    'esports_nations_cup' => ['draws' => 'heroes-international-nations-cup', 'title' => 'Nations Cup', 'season' => 'hi_nc_seasons', 'sections' => ['teams', 'recentMatches', 'overallHeroStats', 'overallTalentStats'], 'contact' => true, 'page' => 'esports_heroes_international'],
    'esports_nutcup' => ['draws' => 'nut-cup-main', 'title' => 'NutCup', 'sections' => ['overallHeroStats', 'overallTalentStats'], 'contact' => true],
    'esports_other' => ['draws' => 'other-main', 'title' => 'HGC and More Esports', 'contact' => true],
    'esports_series' => ['draws' => 'other-series', 'title' => 'Esports Series', 'sections' => ['teams', 'recentMatches', 'players', 'overallHeroStats', 'overallTalentStats'], 'address' => ['series'], 'empty' => 'Click a series under HGC and More Esports to show it here.', 'contact' => true, 'page' => 'esports_other'],
    'esports_team' => ['draws' => 'esports-single-team', 'title' => 'Esports Team', 'address' => ['esport', 'series', 'team'], 'empty' => 'Pick a team above, or click one on an esports page, to show it here.', 'page' => 'esports_ngs'],
    'ngs_scouting_report' => ['draws' => 'ngs-scouting', 'title' => 'NGS Scouting Report', 'sections' => true, 'page' => 'esports_ngs',
        'section_titles' => ['glance' => 'At a Glance', 'targets' => 'Ban These', 'bans' => 'What Gets Banned', 'draft' => 'How They Draft', 'players' => 'Player by Player', 'maps' => 'Maps', 'beat' => 'How to Beat Them']],
    'esports_division' => ['draws' => 'ngs-single-division', 'title' => 'NGS Division', 'season' => 'ngs_seasons', 'address' => ['division'], 'empty' => 'Click a division on the NGS page to show it here.', 'page' => 'esports_ngs'],
    'esports_player' => ['draws' => 'esports-player-stats', 'title' => 'Esports Player', 'address' => ['esport', 'series', 'battletag', 'blizz_id'], 'empty' => 'Click a player on one of the esports pages to show them here.', 'page' => 'esports_ngs'],
];
$globalPages += array_map(fn ($item) => $item + ['component' => 'dashboard-esports-page'] + (empty($item['sections']) ? [] : ['filters' => ['section']]), $esportsPages);
// The tools, two cards each as well:
//   live   its top takes a new query without starting again: every pick of the draft is one
//   draws, info   drawn by DashboardToolPage, with the rest of what the page needs from info
//   holds  what was rolled stays when its card is off the screen
$globalPages += [
    'drafter' => ['component' => 'drafter', 'title' => 'Drafter', 'game_types' => ['sl'], 'live' => true, 'filters' => ['section'], 'page' => 'tools_drafter',
        'section_titles' => ['order' => 'Draft Order', 'team1' => 'Your team', 'board' => 'Heroes', 'team2' => 'Enemy team']],
    'match_search' => ['component' => 'dashboard-tool-page', 'draws' => 'match-search', 'info' => '/Match/Search/Board', 'title' => 'Replay Search', 'page' => 'tools_match_search'],
    'activity_graphs' => ['component' => 'activity-graphs', 'title' => 'Activity Graphs', 'page' => 'tools_activity'],
    'randomize_me' => ['component' => 'dashboard-tool-page', 'draws' => 'randomize-me', 'info' => '/Tools/RandomizeMe/Board', 'title' => 'Randomize Me', 'holds' => true, 'page' => 'tools_randomize_me'],
];
// The Heroes pages: the list, and one hero's page
$globalPages += [
    'heroes_index' => ['component' => 'heroes-index', 'title' => 'Heroes', 'page' => 'heroes'],
    'hero' => ['component' => 'dashboard-tool-page', 'draws' => 'hero-page', 'info' => '/Heroes/Board', 'title' => 'Hero Page', 'hero' => true, 'filters' => ['section'], 'page' => 'heroes',
        'section_titles' => ['about' => 'About', 'abilities' => 'Abilities', 'talents' => 'Talents']],
];
foreach ($globalPages as $page => $item) {
    $siteCards["{$page}_body"] = [
        'kind' => 'page', 'body' => true, 'global_page' => $page, 'page' => $item['page'] ?? $page, 'panel' => 'Whole Page', 'title' => $item['title'], 'subject' => 'none',
        'component' => $item['component'], 'frameless' => true, 'optional' => ['hero'],
        // page_query: the filters, as the page's URL has them; run goes up when Filter is pressed
        'filters' => ['page_query', 'run', ...(empty($item['hero']) ? [] : ['hero']), ...(empty($item['pair']) ? [] : ['ally_enemy']), ...($item['filters'] ?? [])],
        'default_filters' => ['bare' => true], 'default_width' => 1966, ...(empty($item['holds']) ? [] : ['holds' => true]),
    ];
}

// Recipes: a user's own steps over the global games (DashboardRecipePanel, App\Support\Recipe). Each starts as a ready-made one
$recipeBuilds = fn (?array $per) => [
    ['do' => 'group', 'by' => ['build']],
    ['do' => 'sort', 'by' => 'games', 'direction' => 'desc'],
    ...($per ? [['do' => 'keep', 'how' => 'one_per', 'by' => $per]] : []),
    ['do' => 'keep', 'how' => 'top', 'count' => 7],
    ['do' => 'work_out', 'columns' => ['win_chance', 'win_chance_confidence', 'win_chance_games']],
    ['do' => 'sort', 'by' => 'win_chance', 'direction' => 'desc'],
];
// Is This Hero Worth Learning
$winRateBy = fn (array $groups) => [['do' => 'group', 'by' => $groups], ['do' => 'work_out', 'columns' => ['win_rate']]];
// What Changed This Patch: beside the patch before, and one hero patch by patch
$previousPatch = ['who' => 'everyone', 'filters' => ['previous_patch' => true]];
// The change squared over what luck alone gives it: 1 is an ordinary wobble. About 1 hero in 125 reaches 7 by luck
$changeVsLuck = ['do' => 'math', 'key' => 'math_1', 'name' => 'Change vs Luck', 'format' => 'number', 'parts' => [
    ['col' => 'diff_win_rate'], ['op' => '*'], ['col' => 'diff_win_rate'], ['op' => '/'], ['op' => '('],
    ['col' => 'win_rate'], ['op' => '*'], ['op' => '('], ['num' => 100], ['op' => '-'], ['col' => 'win_rate'], ['op' => ')'], ['op' => '/'], ['col' => 'games'], ['op' => '+'],
    ['col' => 'other_win_rate'], ['op' => '*'], ['op' => '('], ['num' => 100], ['op' => '-'], ['col' => 'other_win_rate'], ['op' => ')'], ['op' => '/'], ['col' => 'other_games'], ['op' => ')'],
]];
// Build Lab: a hero's talents at 4 and 7 in some games beside others, the ones picked most over the others first
$talentsBeside = fn (string $name, array $compare, array $filters) => fn (int $x, int $y, int $width, int $right, int $down = 0) => array_map(fn ($level, $index) => [
    'type' => 'recipe_heroes', 'x' => $x + $index * $right, 'y' => $y + $index * $down, 'width' => $width, 'filters' => ['arrow' => ['hero'], 'recipe' => [
        'name' => "Level {$level} Talents, {$name}",
        'steps' => [
            ['do' => 'group', 'by' => ["talent_{$level}"]],
            ['do' => 'work_out', 'columns' => ['share', 'win_rate']],
            ['do' => 'sort', 'by' => 'diff_share', 'direction' => 'desc'],
        ],
        'min_games' => 50, 'show' => 'table', 'compare' => $compare,
    ]] + $filters,
], [4, 7], [0, 1]);
$masterTalents = $talentsBeside('Master and Other Ranks', ['who' => 'everyone', 'filters' => ['league_tier' => [1, 2, 3, 4, 5]]], ['league_tier' => [6]]);
$patchTalents = $talentsBeside('This Patch and Last', $previousPatch, []);
// Two Ways to Link Cards: between Pick Rate and the builds, not behind Pick Rate
$underPickRate = ['path' => 'step', 'bend' => ['x' => 0, 'y' => 125]];
// Scout a Team: from a Player Picker to a card two below it, down the gap to the right of the one between
$pastMostPlayed = ['path' => 'step', 'bend' => ['x' => 215, 'y' => 0]];
$byPatch = [
    'name' => 'Win Rate by Patch',
    'steps' => [
        ['do' => 'group', 'by' => ['patch']],
        ['do' => 'work_out', 'columns' => ['win_rate']],
        ['do' => 'sort', 'by' => 'patch', 'direction' => 'asc'],
    ],
    'min_games' => 50, 'show' => 'lines', 'value' => 'win_rate',
];
foreach ([
    'heroes' => ['Hero Recipe', 'Heroes by win rate, to change into anything you like: group, work out, keep and sort.', 'table', 800, [
        ['do' => 'group', 'by' => ['hero']],
        ['do' => 'work_out', 'columns' => ['win_rate', 'confidence']],
        ['do' => 'sort', 'by' => 'win_rate', 'direction' => 'desc'],
        ['do' => 'keep', 'how' => 'top', 'count' => 10],
    ]],
    'popular' => ['Popular Builds Recipe', 'The most played full builds, as Talent Builds\' Popular works them out. Change its steps to make your own.', 'builds', 1200, $recipeBuilds(null)],
    'hp_algorithm' => ['HP Algorithm Recipe', 'The most played build for each set of talents at 1, 4 and 7, as Talent Builds\' HP Algorithm works them out. Change its steps to make your own.', 'builds', 1200, $recipeBuilds(['talent_1', 'talent_4', 'talent_7'])],
    'unique_level_10' => ['Unique Level 10 Recipe', 'The most played build for each level 10 talent, as Talent Builds\' Unique Lvl 10 works them out. Change its steps to make your own.', 'builds', 1200, $recipeBuilds(['talent_10'])],
    // By the lowest likely win rate: by win rate alone, a few lucky games would win at every level
    'level_by_level' => ['Level by Level Builds Recipe', 'One hero\'s builds put together a level at a time: from each level 1 talent, the best talent at 4 among games with it, and so on up to 20. Pick what best means.', 'builds', 1200, [
        ['do' => 'group', 'by' => ['level_build']],
        ['do' => 'work_out', 'columns' => ['win_rate', 'confidence', 'win_rate_low']],
        ['do' => 'each_level', 'by' => 'win_rate_low', 'direction' => 'desc'],
    ]],
] as $key => [$title, $description, $show, $width, $steps]) {
    $siteCards["recipe_{$key}"] = [
        'kind' => 'recipe', 'page' => 'recipes', 'panel' => 'Recipes', 'title' => $title, 'description' => $description, 'subject' => 'none', 'global' => true,
        'selects' => [
            $timeframeSelect,
            ['key' => 'league_tier', 'text' => 'Player Rank', 'list' => 'rank_tiers', 'multi' => true, 'placeholder' => 'All'],
            ['key' => 'region', 'text' => 'Region', 'list' => 'regions', 'multi' => true, 'placeholder' => 'All'],
            ['key' => 'hero_level', 'text' => 'Hero Level', 'list' => 'hero_level', 'multi' => true, 'placeholder' => 'All'],
        ],
        'filters' => array_merge(['hero', 'game_map', 'role', 'league_tier', 'region', 'hero_level'], $globalFilters), 'optional' => $key === 'level_by_level' ? ['game_map', 'role'] : ['hero', 'game_map', 'role'],
        'default_filters' => ['game_type' => ['sl'], 'recipe' => ['steps' => $steps, 'min_games' => 50, 'show' => $show]], 'default_width' => $width,
    ];
}

// Its sliders score the hero's 200 most played builds in the browser (utils/buildScore.js)
$siteCards['recipe_own_builds'] = array_replace($siteCards['recipe_level_by_level'], [
    'title' => 'Make Your Own Builds', 'description' => 'One hero\'s builds ranked your way: how much win rate, popularity and Master players\' picks count, and which talent levels make a build different.',
    'default_filters' => ['game_type' => ['sl'], 'recipe' => [
        'steps' => [
            ['do' => 'group', 'by' => ['build']],
            ['do' => 'work_out', 'columns' => ['win_rate', 'confidence', 'share']],
            ['do' => 'sort', 'by' => 'games', 'direction' => 'desc'],
            ['do' => 'keep', 'how' => 'top', 'count' => 200],
        ],
        'min_games' => 10, 'show' => 'builds', 'compare' => ['who' => 'everyone', 'filters' => ['league_tier' => [6]]],
        'score' => ['weights' => ['win_rate' => 60, 'games' => 30, 'master' => 30], 'trust' => 50, 'levels' => [1, 4, 7], 'min_games' => 30],
    ]],
    'default_width' => 1400,
]);

// The same over one player's games
foreach ([
    'player' => ['Player Recipe', 'One player\'s heroes by games played, to change into anything you like: group, work out, keep and sort.', 'games', []],
    'player_compared' => ['Player and Everyone Recipe', 'One player\'s win rate on their heroes beside everyone\'s, and the difference. Change it to compare with another player, or their own other games.', 'diff_win_rate', ['compare' => ['who' => 'everyone', 'filters' => []]]],
] as $key => [$title, $description, $sort, $compare]) {
    $siteCards["recipe_{$key}"] = [
        'kind' => 'recipe', 'page' => 'recipes', 'panel' => 'Recipes', 'title' => $title, 'description' => $description, 'subject' => 'none',
        'filters' => array_merge(['player', 'friend', 'hero', 'game_map', 'role'], $profileFilters), 'optional' => ['friend', 'hero', 'game_map', 'role'],
        'default_filters' => ['recipe' => [
            'steps' => [
                ['do' => 'group', 'by' => ['hero']],
                ['do' => 'work_out', 'columns' => ['win_rate']],
                ['do' => 'sort', 'by' => $sort, 'direction' => 'desc'],
                ['do' => 'keep', 'how' => 'top', 'count' => 10],
            ],
            'min_games' => 5, 'show' => 'table',
        ] + $compare],
        'default_width' => 800,
    ];
}

// Global Talent Stats: one hero's builds
$siteCards['global_talents_builds'] = [
    'kind' => 'fetch', 'page' => 'global_talents', 'panel' => 'Talent Builds', 'title' => 'Talent Builds', 'subject' => 'none', 'global' => true,
    'endpoint' => '/api/v1/global/talents/build', 'async' => true, 'params' => ['talentbuildtype' => 'Popular'],
    'component' => 'global-talent-builds-section', 'data_prop' => 'talentbuilddata', 'props' => ['buildtype' => 'Popular'], 'outputs' => ['build'],
    'selects' => [$timeframeSelect], 'filters' => array_merge(['hero'], $globalFilters), 'default_filters' => ['game_type' => ['sl']], 'default_width' => 1200,
];

// Global Talent Builder: the page's pieces, one card each (DashboardTalentBuilderPanel). The picker makes a build, and Talent Paths can narrow one down; the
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
    ] + (in_array($piece, ['pick', 'paths'], true) ? ['outputs' => ['build']] : []) + ($piece === 'pick' ? ['layouts' => ['vertical', 'horizontal']] : []);
}

// Global Map Stats: one hero on each map
foreach (['win_rate' => ['Win Rate', 'percent'], 'ban_rate' => ['Ban Rate', 'percent'], 'games_played' => ['Games Played', 'number']] as $field => [$title, $format]) {
    $siteCards["global_maps_{$field}"] = [
        'kind' => 'stat', 'page' => 'global_maps', 'panel' => 'Map Stats', 'title' => $title, 'subject' => 'map', 'global' => true,
        'endpoint' => '/api/v1/global/hero/map', 'rows' => '', 'row_key' => 'name', 'value' => $field, 'format' => $format,
        ...($field === 'ban_rate' ? ['split' => [0, 0]] : []),
        'selects' => [$timeframeSelect], 'filters' => array_merge(['hero'], $globalFilters), 'default_filters' => ['game_type' => ['sl']], 'default_width' => 400,
    ];
}

// Global Matchups: one hero with, or against, each other hero
foreach (['ally' => 'Win Rate With', 'enemy' => 'Enemy Win Rate Against'] as $side => $title) {
    $siteCards["global_matchups_{$side}"] = [
        'kind' => 'stat', 'page' => 'global_matchups', 'panel' => 'Matchups', 'title' => $title, 'subject' => 'hero', 'global' => true,
        'endpoint' => '/api/v1/global/matchups', 'rows' => $side, 'row_key' => 'hero.name', 'value' => 'win_rate', 'format' => 'percent',
        'selects' => [$timeframeSelect], 'filters' => array_merge(['hero', 'game_map'], $globalFilters), 'optional' => ['game_map'], 'default_filters' => ['game_type' => ['sl']], 'default_width' => 400,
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
    'component' => 'drafter', 'filters_prop' => 'filters', 'shared_props' => ['heroes', 'defaulttimeframe', 'gametypedefault', 'urlparameters'],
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

// A profile card in a page blueprint: the page's own card, on the player its group or an arrow passes on
$onPage = ['bare' => true, 'arrow' => ['players']];

// A player page with one card: its top, and the card under it, in a group that passes on the player and filters, as wide
// as a window 2560 wide. $height is what the page takes with the most it usually shows; areas grow past it by themselves
$playerPage = fn (string $page, string $name, string $title, string $description, int $height) => [
    'title' => $name.' Page', 'blueprint' => true, 'page' => 'blueprints', 'panel' => 'Site Pages',
    'description' => $description.' Pick a player and filters at its top. In a bigger group it takes the player from there.',
    'asks' => ['player'],
    'cards' => [
        ['type' => 'background', 'x' => -1280, 'y' => -intdiv($height, 2), 'width' => 2560, 'height' => $height],
        ['type' => 'block_nav', 'x' => -1280, 'y' => -intdiv($height, 2)],
        ['type' => 'group', 'x' => -1000, 'y' => 78 - intdiv($height, 2), 'width' => 2000, 'height' => $height - 86, 'content' => ['text' => '', 'fill' => false]],
        ['type' => 'block_player_top', 'x' => -983, 'y' => 74 - intdiv($height, 2), 'content' => ['title' => $title, 'page' => $page]],
        ['type' => $playerPages[$page]['card'], 'x' => -983, 'y' => 264 - intdiv($height, 2), 'width' => 1966, 'filters' => $onPage],
    ],
    'arrows' => [],
];
// The same for the workflow board, an arrow in place of the group. Its top is where the profile's is, level with the others'
$playerFlow = fn (string $page, string $name, string $title, string $description, int $height) => [
    'title' => $name.' Page Workflow', 'blueprint' => true, 'page' => 'blueprints', 'panel' => 'Site Pages',
    'description' => $description.' An arrow passes the player and filters from its top to the card.',
    'asks' => ['player'],
    'cards' => [
        ['type' => 'block_player_top', 'x' => -983, 'y' => 60 - intdiv($height, 2), 'content' => ['title' => $title, 'page' => $page]],
        ['type' => $playerPages[$page]['card'], 'x' => -983, 'y' => 420 - intdiv($height, 2), 'width' => 1966, 'filters' => $onPage],
        ['type' => 'background', 'x' => -1040, 'y' => -intdiv($height, 2), 'width' => 2080, 'height' => $height],
    ],
    'arrows' => [[0, 1, 'group', ['bottom', 'top'], ['color' => 'teal', 'width' => 'lg']]],
];
$playerPageList = [
    'player_heroes' => ['Player Heroes', 'Hero Stats', 'Every hero a player has played, with their stats on it.', 6100],
    'player_maps' => ['Player Maps', 'Map Stats', 'Every map a player has played, with their stats on it.', 1450],
    'player_roles' => ['Player Roles', 'Role Stats', 'A player\'s stats on each role.', 1300],
    'player_party' => ['Player Party', 'Party Statistics', 'A player\'s win rates by who they play with and against.', 2260],
    'player_friend_foe' => ['Friends and Foes', 'Friend vs Foe', 'Who a player plays with and against the most.', 3300],
    'player_match_history' => ['Match History', 'Match History', 'A player\'s games.', 1600],
    'player_talents' => ['Player Talents', 'Talent Statistics', 'A player\'s talents and builds on each hero.', 9850],
    'player_matchups' => ['Player Matchups', 'Matchups', 'Who a player wins with and loses to.', 6350],
    'player_mmr' => ['Player MMR', 'Heroes Profile MMR', 'A player\'s MMR over time, by game type, hero, role or map.', 8600],
    'player_awards' => ['Player Awards', 'Awards', 'The end of match awards a player has earned.', 2100],
];

// The global pages the same way: the filters are at the top, and the page's hero too
$onGlobalPage = fn (string $page) => ['bare' => true] + ($page === 'global_hero_overview' ? ['arrow' => ['hero']] : []);
// Hero Overview is always about one
$globalTop = fn (string $page) => ['page' => $page] + ($page === 'global_hero_overview' ? ['hero' => 'Lúcio'] : []);
// plain: a page without filters
$globalPage = fn (string $page, string $name, string $description, int $height, bool $plain = false) => [
    'title' => $name.' Page', 'blueprint' => true, 'page' => 'blueprints', 'panel' => 'Site Pages',
    'description' => $description.($plain ? '' : ' Its filters are at its top.'),
    'asks' => [],
    'cards' => [
        ['type' => 'background', 'x' => -1280, 'y' => -intdiv($height, 2), 'width' => 2560, 'height' => $height],
        ['type' => 'block_nav', 'x' => -1280, 'y' => -intdiv($height, 2)],
        ['type' => 'group', 'x' => -1000, 'y' => 78 - intdiv($height, 2), 'width' => 2000, 'height' => $height - 86, 'content' => ['text' => '', 'fill' => false]],
        ['type' => 'block_global_top', 'x' => -983, 'y' => 74 - intdiv($height, 2), 'content' => $globalTop($page)],
        ['type' => "{$page}_body", 'x' => -983, 'y' => ($plain ? 160 : 264) - intdiv($height, 2), 'width' => 1966, 'filters' => $onGlobalPage($page)],
    ],
    'arrows' => [],
];
$globalFlow = fn (string $page, string $name, string $description, int $height, bool $plain = false) => [
    'title' => $name.' Page Workflow', 'blueprint' => true, 'page' => 'blueprints', 'panel' => 'Site Pages',
    'description' => $description.($plain ? '' : ' An arrow passes the filters from its top to the card.'),
    'asks' => [],
    'cards' => [
        ['type' => 'block_global_top', 'x' => -983, 'y' => 60 - intdiv($height, 2), 'content' => $globalTop($page)],
        ['type' => "{$page}_body", 'x' => -983, 'y' => 420 - intdiv($height, 2), 'width' => 1966, 'filters' => $onGlobalPage($page)],
        ['type' => 'background', 'x' => -1040, 'y' => -intdiv($height, 2), 'width' => 2080, 'height' => $height],
    ],
    'arrows' => $plain ? [] : [[0, 1, 'group', ['bottom', 'top'], ['color' => 'teal', 'width' => 'lg']]],
];
$globalPageList = [
    'global_hero_stats' => ['Hero Stats', 'Every hero\'s win, pick and ban rates, and a tier list.', 5771],
    'global_talents' => ['Talent Stats', 'A hero\'s talents and builds, or every hero\'s most popular builds.', 3136],
    'global_talent_builder' => ['Talent Builder', 'Put a build together and see how it does.', 1293],
    'global_maps' => ['Map Stats', 'How a hero does on each map, or every hero on all of them.', 1293],
    'global_matchups' => ['Matchup Stats', 'Who a hero wins with and loses to.', 1293],
    'global_matchup_talents' => ['Matchup Talent Stats', 'A hero\'s talents with or against another hero.', 1293],
    'global_compositions' => ['Compositional Stats', 'How each mix of five roles does.', 2292],
    'global_party' => ['Party Stats', 'Win rates by party size.', 1293],
    'global_draft' => ['Draft Stats', 'When a hero is picked and banned.', 1293],
    'global_leaderboard' => ['Leaderboard', 'The top players by season.', 29123],
    'global_hero_overview' => ['Hero Overview', 'Everything about one hero, patch by patch.', 4867],
    'analytics' => ['Analytics', 'Your own season games, read from their replays, or a sample without Analytics.', 3700],
];
// Every section of a page side by side, under one top. gap: from the top's start to theirs
$sectionsFlow = function (string $page, string $name, string $description, array $sections, int $height, int $gap = 360, string $query = 'tab=all') {
    $top = -intdiv($height, 2);
    $left = -intdiv(count($sections) * 2080 - 114, 2);

    return [
        'title' => $name.' Page Workflow', 'blueprint' => true, 'page' => 'blueprints', 'panel' => 'Site Pages',
        'description' => $description,
        'asks' => [],
        'cards' => [
            ['type' => 'block_global_top', 'x' => -983, 'y' => $top + 60, 'content' => ['page' => $page, 'query' => $query]],
            ...array_map(fn ($index, $section) => [
                'type' => $page.'_body', 'x' => $left + $index * 2080, 'y' => $top + 60 + $gap, 'width' => 1966, 'filters' => ['bare' => true, 'section' => $section],
            ], array_keys($sections), $sections),
            ['type' => 'background', 'x' => $left - 57, 'y' => $top, 'width' => count($sections) * 2080, 'height' => $height],
        ],
        'arrows' => array_map(fn ($card) => [0, $card, 'group', ['bottom', 'top'], ['color' => 'teal', 'width' => 'lg']], range(1, count($sections))),
    ];
};

// The esports pages: what each has, its height as a page and as a workflow, and whether it has no filters
$esportsPageList = [
    'esports_home' => ['Esports', 'Every league and tournament on the site.', 1293, 1483, true],
    'esports_ngs' => ['NGS', 'Nexus Gaming Series: standings, divisions, teams, matches, and hero and talent stats.', 1293, 6500],
    'esports_ccl' => ['CCL', 'Community Clash League: organizations, matches, and hero and talent stats.', 1293, 6500],
    'esports_masters_clash' => ['Masters Clash', 'Teams, matches, and hero and talent stats.', 1293, 6500],
    'esports_tournaments' => ['Heroes International Tournaments', 'The main tournament and the Nations Cup, to pick from.', 1293, 1483, true],
    'esports_heroes_international' => ['Heroes International', 'Teams, matches, and hero and talent stats.', 1293, 6500],
    'esports_nations_cup' => ['Nations Cup', 'Heroes International Nations Cup: teams, matches, and hero and talent stats.', 1293, 6500],
    'esports_nutcup' => ['NutCup', 'Hero and talent stats.', 1293, 6500],
    'esports_other' => ['HGC and More Esports', 'Every other tournament, and their matches.', 3600, 3790],
    'esports_series' => ['Esports Series', 'One tournament: teams, matches, players, and hero and talent stats. Shows the one clicked.', 1293, 6500],
    'esports_team' => ['Esports Team', 'One team: players, heroes, maps and matches. Shows the one clicked.', 1293, 1483],
    'esports_division' => ['NGS Division', 'One NGS division: teams, heroes, maps and matches. Shows the one clicked.', 1293, 1483],
    'esports_player' => ['Esports Player', 'One player\'s esports games: teams, roles, heroes, maps and matches. Shows the one clicked.', 1293, 1483],
];

// The tools with one card under their top, the same way
$toolPageList = [
    'drafter' => ['Drafter', 'Draft against the other team, with suggestions for every ban and pick.', 1293, 1483],
    'match_search' => ['Replay Search', 'Search recent replays by game type, map, heroes, players, patch and more.', 1293, 1483],
    'activity_graphs' => ['Activity Graphs', 'Unique players per month.', 1500, 1690],
    'randomize_me' => ['Randomize Me', 'A random hero, build, map and game type.', 1293, 1483, true],
];
// A hero's tabs side by side
$heroFlow = function (int $height) {
    $top = -intdiv($height, 2);
    $piece = fn (string $section, int $x, int $width) => ['type' => 'hero_body', 'x' => $x, 'y' => $top + 420, 'width' => $width, 'filters' => ['bare' => true, 'section' => $section]];

    return [
        'title' => 'Hero Page Workflow', 'blueprint' => true, 'page' => 'blueprints', 'panel' => 'Site Pages',
        'description' => 'A hero\'s stats, abilities and talents side by side. Arrows pass the hero from its top to each one.',
        'asks' => [],
        'cards' => [
            ['type' => 'block_global_top', 'x' => -983, 'y' => $top + 60, 'content' => ['page' => 'hero']],
            $piece('about', -2047, 1966),
            $piece('abilities', 33, 950),
            $piece('talents', 1097, 950),
            ['type' => 'background', 'x' => -2104, 'y' => $top, 'width' => 4208, 'height' => $height],
        ],
        'arrows' => array_map(fn ($card) => [0, $card, 'group', ['bottom', 'top'], ['color' => 'teal', 'width' => 'lg']], range(1, 3)),
    ];
};
// The Drafter in pieces, all of one draft: a pick in any goes through the top to the rest
$drafterFlow = function (int $height) {
    $top = -intdiv($height, 2);
    $piece = fn (string $section, int $x, int $y, int $width) => ['type' => 'drafter_body', 'x' => $x, 'y' => $top + $y, 'width' => $width, 'filters' => ['bare' => true, 'section' => $section]];

    return [
        'title' => 'Drafter Page Workflow', 'blueprint' => true, 'page' => 'blueprints', 'panel' => 'Site Pages',
        'description' => 'The Drafter in pieces: the draft order, both teams and the heroes. Arrows pass the filters and the draft, so a pick in one shows in all of them.',
        'asks' => [],
        'cards' => [
            ['type' => 'block_global_top', 'x' => -983, 'y' => $top + 340, 'content' => ['page' => 'drafter']],
            $piece('order', -951, 60, 1902),
            $piece('team1', -1080, 700, 340),
            $piece('board', -620, 700, 1240),
            $piece('team2', 740, 700, 340),
            ['type' => 'background', 'x' => -1140, 'y' => $top, 'width' => 2280, 'height' => $height],
        ],
        'arrows' => array_map(fn ($card) => [0, $card, 'group', $card === 1 ? ['top', 'bottom'] : ['bottom', 'top'], ['color' => 'teal', 'width' => 'lg']], range(1, 4)),
    ];
};

// NGS Scouting: the team it opens on, and one section of its report
$scoutingTeams = 'esport=NGS&team=BG+I+Need+My+Caster+Role&mine=Tricky+Gooses&season=22&division=A';
$scoutingWords = 'Pick the team you play next, and your own to compare maps with. Everything is from their NGS games that season.';
$scoutingCard = fn (string $section, int $x, int $y, int $width) => ['type' => 'ngs_scouting_report_body', 'x' => $x, 'y' => $y, 'width' => $width, 'filters' => ['bare' => true, 'section' => $section]];

// Scout a Team: the same two recipes under each player
$mostPlayed = [
    'name' => 'Most Played Heroes',
    'steps' => [
        ['do' => 'group', 'by' => ['hero']],
        ['do' => 'work_out', 'columns' => ['win_rate']],
        ['do' => 'sort', 'by' => 'games', 'direction' => 'desc'],
        ['do' => 'keep', 'how' => 'top', 'count' => 8],
    ],
    'min_games' => 3, 'show' => 'table',
];
// Only heroes they win more on than everyone does
$toBan = [
    'name' => 'Heroes to Ban',
    'steps' => [
        ['do' => 'group', 'by' => ['hero']],
        ['do' => 'work_out', 'columns' => ['win_rate']],
        ['do' => 'keep', 'how' => 'at_least', 'column' => 'other_games', 'value' => 1],
        ['do' => 'keep', 'how' => 'at_least', 'column' => 'diff_win_rate', 'value' => 0],
        ['do' => 'sort', 'by' => 'diff_win_rate', 'direction' => 'desc'],
        ['do' => 'keep', 'how' => 'top', 'count' => 6],
    ],
    'min_games' => 10, 'show' => 'table', 'compare' => ['who' => 'everyone', 'filters' => []],
];
// Each player's own, for telling two apart
$bestHeroes = ['name' => 'Best Heroes'] + $toBan;
$bestMaps = [
    'name' => 'Best Maps',
    'steps' => [
        ['do' => 'group', 'by' => ['map']],
        ['do' => 'work_out', 'columns' => ['win_rate']],
        ['do' => 'keep', 'how' => 'at_least', 'column' => 'other_games', 'value' => 1],
        ['do' => 'sort', 'by' => 'diff_win_rate', 'direction' => 'desc'],
        ['do' => 'keep', 'how' => 'top', 'count' => 6],
    ],
    'min_games' => 10, 'show' => 'table', 'compare' => ['who' => 'everyone', 'filters' => []],
];
// One player's games with a friend beside their games without
$together = fn (string $name, ?string $by, array $more = []) => $more + [
    'name' => $name,
    'steps' => [
        ...($by ? [['do' => 'group', 'by' => [$by]]] : []),
        ['do' => 'work_out', 'columns' => ['win_rate']],
        ...(in_array($by, ['hero', 'map'], true) ? [['do' => 'sort', 'by' => 'win_rate', 'direction' => 'desc'], ['do' => 'keep', 'how' => 'top', 'count' => 8]] : []),
        ...(in_array($by, ['season', 'party_size'], true) ? [['do' => 'sort', 'by' => $by, 'direction' => 'asc']] : []),
    ],
    'min_games' => 5, 'show' => 'table', 'compare' => ['who' => 'same', 'filters' => []],
];

$dashboard = [
    // On production only these players get in, as [blizz_id, region]. null opens it to everyone (RestrictDashboard)
    'production_players' => [[67280, 1]],

    'max_subjects' => 20,

    // The Board Terms (DashboardTerms.vue): a new number asks everyone to agree again
    'terms_version' => 1,
    // Reports from different accounts that turn a shared board's link off, or hide a published board
    'reports_to_hide' => 3,

    // Boards published for everyone. A tag's key is what's saved
    'publish' => [
        'max_tags' => 3,
        // Times a day an account can publish, and its boards published at once
        'per_day' => 5,
        'max_boards' => 5,
        'description_length' => 500,
        // How many of its cards a board shows in the list, and the kinds they can be (and a Mix): whole pages are too big, Analytics is
        // each viewer's own
        'list_cards' => 3,
        'list_kinds' => ['stat', 'value', 'panel', 'fetch', 'page', 'recipe', 'talent_builder'],
        // Whose numbers a snapshot has where a board leaves the player to its viewer
        'snapshot_player' => ['battletag' => 'Zemill', 'blizz_id' => 67280, 'region' => 1],
        // The list's Trending: most upvoted in this many days
        'trending_days' => 7,
        'tags' => [
            ['name' => 'Heroes and builds', 'tags' => [
                'hero_guide' => ['name' => 'Hero Guide'],
                'talent_builds' => ['name' => 'Talent Builds'],
                'build_theorycrafting' => ['name' => 'Build Theorycrafting'],
                'hero_comparison' => ['name' => 'Hero Comparison'],
                'counters_and_matchups' => ['name' => 'Counters and Matchups'],
                'synergies_and_duos' => ['name' => 'Synergies and Duos'],
            ]],
            ['name' => 'Maps and drafting', 'tags' => [
                'map_guide' => ['name' => 'Map Guide'],
                'drafting' => ['name' => 'Drafting'],
                'bans' => ['name' => 'Bans'],
                'team_comps' => ['name' => 'Team Comps'],
            ]],
            ['name' => 'Players and teams', 'tags' => [
                'player_review' => ['name' => 'Player Review'],
                'climbing' => ['name' => 'Climbing'],
                'friends_and_rivals' => ['name' => 'Friends and Rivals'],
                'party_play' => ['name' => 'Party Play'],
                'team' => ['name' => 'Team'],
                'scouting' => ['name' => 'Scouting'],
                'esports' => ['name' => 'Esports'],
            ]],
            ['name' => 'The game', 'tags' => [
                'meta' => ['name' => 'Meta'],
                'patch_changes' => ['name' => 'Patch Changes'],
                'balance' => ['name' => 'Balance'],
                'matchmaking' => ['name' => 'Matchmaking'],
                'mmr_and_ranks' => ['name' => 'MMR and Ranks'],
                'game_modes' => ['name' => 'Game Modes'],
            ]],
            ['name' => 'Other', 'tags' => [
                'new_players' => ['name' => 'New Players'],
                'tools' => ['name' => 'Tools'],
                'data_deep_dive' => ['name' => 'Data Deep Dive'],
                'fun' => ['name' => 'Fun'],
            ]],
        ],
    ],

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
        'tools_randomize_me' => ['name' => 'Randomize Me', 'group' => 'tools'],

        'site_blocks' => ['name' => 'Site Blocks', 'group' => 'blocks'],
        'recipes' => ['name' => 'Recipes', 'group' => 'blocks'],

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
    // what it passes, the sides it joins, its style] between them by index. asks: what's picked before it's laid out (hero, player)
    'player_pages' => $playerPages,
    'global_pages' => $globalPages,

    'blueprints' => [
        // The same cards twice, linked by a group on the left and by arrows on the right
        'link_cards' => [
            'title' => 'Two Ways to Link Cards', 'blueprint' => true, 'page' => 'blueprints', 'panel' => 'Examples',
            'description' => 'The same cards twice: a group shares one hero pick with everything in it, and arrows pass it from card to card. Change either Hero Picker to see its side follow. Under them, both used together, one arrow that fills a whole group, and which to use when.',
            'asks' => ['hero'],
            'cards' => [
                ['type' => 'text', 'x' => -1660, 'y' => -1579, 'width' => 1240, 'height' => 50, 'content' => ['text' => 'A group shares one pick', 'size' => 'xl', 'bold' => true]],
                ['type' => 'text', 'x' => -1660, 'y' => -1524, 'width' => 1240, 'height' => 110, 'content' => ['text' => 'Drop a picker and some cards in a group, and every card in it follows the picker. Best when all the cards are about the same hero or player.', 'color' => 'soft']],
                ['type' => 'group', 'x' => -1660, 'y' => -1399, 'width' => 1240, 'height' => 1220, 'content' => ['text' => 'Pick a hero here']],
                ['type' => 'block_hero', 'x' => -1640, 'y' => -1339, 'content' => ['hero' => 'Lúcio']],
                ['type' => 'global_hero_win_rate', 'x' => -1160, 'y' => -1339, 'width' => 720, 'filters' => ['arrow' => ['heroes']]],
                ['type' => 'global_hero_pick_rate', 'x' => -1160, 'y' => -1109, 'width' => 720, 'filters' => ['arrow' => ['heroes']]],
                ['type' => 'global_talents_builds', 'x' => -1640, 'y' => -869, 'width' => 1200, 'filters' => ['arrow' => ['hero']]],

                ['type' => 'text', 'x' => -240, 'y' => -1579, 'width' => 1900, 'height' => 50, 'content' => ['text' => 'Arrows pass a pick, or a result', 'size' => 'xl', 'bold' => true]],
                ['type' => 'text', 'x' => -240, 'y' => -1524, 'width' => 1900, 'height' => 110, 'content' => ['text' => 'Draw an arrow from the picker to each card. A card can pass on its own result too: click another build in the list, and Selected Build follows. A group only shares its pickers.', 'color' => 'soft']],
                ['type' => 'block_hero', 'x' => -240, 'y' => -1339, 'content' => ['hero' => 'Lúcio']],
                ['type' => 'global_hero_win_rate', 'x' => 240, 'y' => -1339, 'width' => 720, 'filters' => ['arrow' => ['heroes']]],
                ['type' => 'global_hero_pick_rate', 'x' => 240, 'y' => -1109, 'width' => 720, 'filters' => ['arrow' => ['heroes']]],
                ['type' => 'global_talents_builds', 'x' => -240, 'y' => -869, 'width' => 1200, 'filters' => ['arrow' => ['hero']]],
                ['type' => 'global_talent_builder_selected', 'x' => 1100, 'y' => -869],
                // One behind each way
                ['type' => 'background', 'x' => -1684, 'y' => -1619, 'width' => 1288, 'height' => 1480],
                ['type' => 'background', 'x' => -264, 'y' => -1619, 'width' => 1948, 'height' => 1480],

                // Both together: what everything follows in the group, and a hero for each chart outside it
                ['type' => 'text', 'x' => -1660, 'y' => -51, 'width' => 1570, 'height' => 50, 'content' => ['text' => 'Use both together', 'size' => 'xl', 'bold' => true]],
                ['type' => 'text', 'x' => -1660, 'y' => 4, 'width' => 1570, 'height' => 110, 'content' => ['text' => 'The game types and timeframes are in the group, so both charts follow them. Each hero is only for one chart, so its picker stays outside the group and has an arrow.', 'color' => 'soft']],
                ['type' => 'group', 'x' => -1660, 'y' => 431, 'width' => 1570, 'height' => 800, 'content' => ['text' => 'Filters for everything in here']],
                ['type' => 'block_hero', 'x' => -1640, 'y' => 131, 'content' => ['hero' => 'Lúcio']],
                ['type' => 'block_hero', 'x' => -1060, 'y' => 131, 'fill' => false, 'content' => ['hero' => 'Valla']],
                ['type' => 'block_game_type', 'x' => -470, 'y' => 491],
                ['type' => 'block_timeframe', 'x' => -470, 'y' => 761, 'content' => ['timeframe' => '@recent:4']],
                ['type' => 'recipe_heroes', 'x' => -1640, 'y' => 491, 'width' => 560, 'filters' => ['arrow' => ['hero'], 'recipe' => [
                    'name' => 'Win Rate by Hero Level', 'steps' => $winRateBy(['hero_level']), 'min_games' => 50, 'show' => 'lines', 'value' => 'win_rate',
                ]]],
                ['type' => 'recipe_heroes', 'x' => -1060, 'y' => 491, 'width' => 560, 'filters' => ['arrow' => ['hero'], 'recipe' => [
                    'name' => 'Win Rate by Hero Level', 'steps' => $winRateBy(['hero_level']), 'min_games' => 50, 'show' => 'lines', 'value' => 'win_rate',
                ]]],

                // A click in a list, by one arrow, to every card in a group
                ['type' => 'text', 'x' => 90, 'y' => -51, 'width' => 1570, 'height' => 50, 'content' => ['text' => 'One arrow can fill a whole group', 'size' => 'xl', 'bold' => true]],
                ['type' => 'text', 'x' => 90, 'y' => 4, 'width' => 1570, 'height' => 110, 'content' => ['text' => 'Click a hero in the list. Its arrow goes to the group, so every card in there changes to that hero, and any card you add to the group later does too.', 'color' => 'soft']],
                ['type' => 'recipe_heroes', 'x' => 90, 'y' => 131, 'width' => 540, 'filters' => ['recipe' => [
                    'name' => 'Highest Win Rates',
                    'steps' => [
                        ['do' => 'group', 'by' => ['hero']],
                        ['do' => 'work_out', 'columns' => ['win_rate']],
                        ['do' => 'sort', 'by' => 'win_rate', 'direction' => 'desc'],
                        ['do' => 'keep', 'how' => 'top', 'count' => 10],
                    ],
                    'min_games' => 50, 'show' => 'table',
                ]]],
                ['type' => 'group', 'x' => 790, 'y' => 131, 'width' => 870, 'height' => 1100, 'content' => ['text' => 'The hero you clicked']],
                ['type' => 'global_hero_win_rate', 'x' => 810, 'y' => 191, 'width' => 405, 'filters' => ['arrow' => ['heroes']]],
                ['type' => 'global_hero_pick_rate', 'x' => 1235, 'y' => 191, 'width' => 405, 'filters' => ['arrow' => ['heroes']]],
                ['type' => 'recipe_heroes', 'x' => 810, 'y' => 421, 'width' => 830, 'filters' => ['arrow' => ['hero'], 'recipe' => [
                    'name' => 'Its Best Maps',
                    'steps' => [
                        ['do' => 'group', 'by' => ['map']],
                        ['do' => 'work_out', 'columns' => ['win_rate', 'confidence']],
                        ['do' => 'sort', 'by' => 'win_rate', 'direction' => 'desc'],
                        ['do' => 'keep', 'how' => 'top', 'count' => 8],
                    ],
                    'min_games' => 50, 'show' => 'table',
                ]]],

                // The rule the example boards follow
                ['type' => 'text', 'x' => -1660, 'y' => 1359, 'width' => 3320, 'height' => 50, 'content' => ['text' => 'Which one should I use?', 'size' => 'xl', 'bold' => true]],
                ['type' => 'text', 'x' => -1660, 'y' => 1424, 'width' => 1080, 'height' => 40, 'content' => ['text' => 'Everything follows it: a group', 'bold' => true]],
                ['type' => 'text', 'x' => -1660, 'y' => 1469, 'width' => 1080, 'height' => 110, 'content' => ['text' => 'Put the picker in the group with the cards, with no arrows. The example boards have their main filters in the group like this.', 'color' => 'soft']],
                ['type' => 'text', 'x' => -540, 'y' => 1424, 'width' => 1080, 'height' => 40, 'content' => ['text' => 'Only some cards follow it: arrows', 'bold' => true]],
                ['type' => 'text', 'x' => -540, 'y' => 1469, 'width' => 1080, 'height' => 110, 'content' => ['text' => 'Keep the picker outside the group, and draw an arrow to each card that needs it. If a card gets a pick from both, its arrow wins.', 'color' => 'soft']],
                ['type' => 'text', 'x' => 580, 'y' => 1424, 'width' => 1080, 'height' => 40, 'content' => ['text' => 'It comes from a click: an arrow', 'bold' => true]],
                ['type' => 'text', 'x' => 580, 'y' => 1469, 'width' => 1080, 'height' => 110, 'content' => ['text' => 'Draw it from the card you click in, to one card or to a whole group. A group shares its pickers, but not what you click in its cards.', 'color' => 'soft']],
                ['type' => 'background', 'x' => -1684, 'y' => -91, 'width' => 1618, 'height' => 1362],
                ['type' => 'background', 'x' => 66, 'y' => -91, 'width' => 1618, 'height' => 1362],
                ['type' => 'background', 'x' => -1684, 'y' => 1319, 'width' => 3368, 'height' => 300],
            ],
            'arrows' => [[9, 10, 'hero'], [9, 11, 'hero'], [9, 12, 'hero', ['bottom', 'top'], $underPickRate], [12, 13, 'build'], [19, 23, 'hero', ['bottom', 'top']], [20, 24, 'hero', ['bottom', 'top']], [27, 28, 'hero']],
        ],
        'bad_map_analysis' => [
            'title' => 'Player Bad Map Analysis', 'blueprint' => true, 'page' => 'blueprints', 'panel' => 'Examples',
            'description' => 'Pick a player and the game types they play: their worst maps, then the best heroes on the one you pick, their own heroes there, a build to play, and real games with that build to watch. Under them, for your own account with Analytics, why you lose on that map. Each card fills from the one before; click another map, hero or build and everything after it changes.',
            'asks' => ['player'],
            'cards' => [
                ['type' => 'text', 'x' => -1720, 'y' => -1165, 'width' => 2280, 'height' => 50, 'content' => ['text' => 'Which map do you lose the most on, and what can you do to improve?', 'size' => 'xl', 'bold' => true]],
                ['type' => 'text', 'x' => -1720, 'y' => -1110, 'width' => 2280, 'height' => 110, 'content' => ['text' => 'Pick a player to see their worst maps, where their win rate is lowest next to everyone\'s. Each card fills from the one before it: click another map, hero or build and everything after it changes. The game types picked here go to every card; a season or dates only to the player\'s own games. Everyone\'s are from the latest patch. Further down, your own Analytics on the map you picked.', 'color' => 'soft']],
                // Its player, game types, season and dates go to every card in the group
                ['type' => 'group', 'x' => -1760, 'y' => -995, 'width' => 3520, 'height' => 2160, 'content' => ['text' => '', 'fill' => false]],
                ['type' => 'block_player_top', 'x' => -1720, 'y' => -985, 'content' => ['title' => 'Player Bad Map Analysis']],
                // Only maps everyone still plays: the cards after it take no others
                ['type' => 'recipe_player_compared', 'x' => -1720, 'y' => -755, 'width' => 900, 'filters' => ['arrow' => ['player'], 'recipe' => [
                    'name' => 'Your Worst Maps',
                    'steps' => [
                        ['do' => 'group', 'by' => ['map']],
                        ['do' => 'work_out', 'columns' => ['win_rate']],
                        ['do' => 'keep', 'how' => 'at_least', 'column' => 'other_games', 'value' => 1],
                        ['do' => 'sort', 'by' => 'diff_win_rate', 'direction' => 'asc'],
                        ['do' => 'keep', 'how' => 'top', 'count' => 8],
                    ],
                    'min_games' => 10, 'show' => 'table', 'compare' => ['who' => 'everyone', 'filters' => []],
                ]]],
                // By the lowest likely win rate, so a rarely played hero can't win on a few lucky games
                ['type' => 'recipe_heroes', 'x' => -620, 'y' => -755, 'width' => 900, 'filters' => ['arrow' => ['game_map'], 'recipe' => [
                    'name' => 'Best Heroes on This Map',
                    'steps' => [
                        ['do' => 'group', 'by' => ['hero']],
                        ['do' => 'work_out', 'columns' => ['win_rate', 'win_rate_low']],
                        ['do' => 'sort', 'by' => 'win_rate_low', 'direction' => 'desc'],
                        ['do' => 'keep', 'how' => 'top', 'count' => 8],
                    ],
                    'min_games' => 50, 'show' => 'table',
                ]]],
                ['type' => 'recipe_player', 'x' => -1720, 'y' => 325, 'width' => 800, 'filters' => ['arrow' => ['player', 'game_map'], 'recipe' => [
                    'name' => 'Your Heroes on This Map',
                    'steps' => [
                        ['do' => 'group', 'by' => ['hero']],
                        ['do' => 'work_out', 'columns' => ['win_rate']],
                        ['do' => 'sort', 'by' => 'games', 'direction' => 'desc'],
                        ['do' => 'keep', 'how' => 'top', 'count' => 8],
                    ],
                    'min_games' => 1, 'show' => 'table',
                ]]],
                // One hero on one map on one patch: few builds have the usual 50 games
                ['type' => 'recipe_hp_algorithm', 'x' => -760, 'y' => 325, 'width' => 1200, 'filters' => ['arrow' => ['hero', 'game_map'], 'recipe' => [
                    'name' => 'Builds to Play', 'steps' => $recipeBuilds(['talent_1', 'talent_4', 'talent_7']), 'min_games' => 10, 'show' => 'builds',
                ]]],
                ['type' => 'global_talent_builder_selected', 'x' => 720, 'y' => -755],
                ['type' => 'global_talent_builder_replays', 'x' => 720, 'y' => -135],
                // Your own Analytics on the map: one arrow into the group is one to each card in it
                ['type' => 'group', 'x' => -1760, 'y' => 1285, 'width' => 4952, 'height' => 3800, 'content' => ['text' => '', 'fill' => false]],
                ['type' => 'text', 'x' => -1720, 'y' => 1315, 'width' => 2280, 'height' => 50, 'content' => ['text' => 'Why do you lose there?', 'size' => 'xl', 'bold' => true]],
                ['type' => 'text', 'x' => -1720, 'y' => 1370, 'width' => 2280, 'height' => 60, 'content' => ['text' => 'Your own Analytics games on the map picked above, beside everyone\'s. They follow its game types, but not a season or dates.', 'color' => 'soft']],
                ['type' => 'analytics_deaths_first', 'x' => -1720, 'y' => 1460, 'width' => 792, 'filters' => ['arrow' => ['game_map']]],
                ['type' => 'analytics_deaths_enemy_half', 'x' => -904, 'y' => 1460, 'width' => 792, 'filters' => ['arrow' => ['game_map']]],
                ['type' => 'analytics_deaths_ganked', 'x' => -88, 'y' => 1460, 'width' => 792, 'filters' => ['arrow' => ['game_map']]],
                ['type' => 'analytics_positioning_objective_presence', 'x' => 728, 'y' => 1460, 'width' => 792, 'filters' => ['arrow' => ['game_map']]],
                ['type' => 'analytics_timelines_first_ten', 'x' => 1544, 'y' => 1460, 'width' => 792, 'filters' => ['arrow' => ['game_map']]],
                ['type' => 'analytics_timelines_first_objective', 'x' => 2360, 'y' => 1460, 'width' => 792, 'filters' => ['arrow' => ['game_map']]],
                // One row: how long each is depends on the player
                ['type' => 'analytics_deaths_section', 'x' => -1720, 'y' => 1730, 'width' => 1200, 'filters' => ['arrow' => ['game_map']]],
                ['type' => 'analytics_positioning_section', 'x' => -496, 'y' => 1730, 'width' => 1200, 'filters' => ['arrow' => ['game_map']]],
                ['type' => 'analytics_objectives_section', 'x' => 728, 'y' => 1730, 'width' => 1200, 'filters' => ['arrow' => ['game_map']]],
                ['type' => 'analytics_coaching_section', 'x' => 1952, 'y' => 1730, 'width' => 1200, 'filters' => ['arrow' => ['game_map']]],
            ],
            // Around the left of the instructions beside them
            'arrows' => [
                [4, 5, 'map'], [4, 6, 'map', ['bottom', 'top']], [4, 7, 'map', ['bottom', 'top']], [5, 7, 'hero', ['bottom', 'top']], [7, 8, 'build'], [7, 9, 'build'],
                [4, 10, 'map', ['left', 'left'], ['path' => 'step', 'bend' => ['x' => -510, 'y' => 0]]], [3, 10, 'group', ['left', 'left'], ['path' => 'step', 'bend' => ['x' => -650, 'y' => 0]]],
            ],
        ],
        'hero_on_map' => [
            'title' => 'Should I Play This Hero on This Map?', 'blueprint' => true, 'page' => 'blueprints', 'panel' => 'Examples',
            'description' => 'For the draft: pick a hero and a map to see how the hero does there, how you do on it there, builds to play and how it does against the enemies you pick. Beside them, the best heroes on the map and your own.',
            'asks' => ['player'],
            'cards' => [
                ['type' => 'text', 'x' => -1350, 'y' => -1550, 'width' => 2280, 'height' => 50, 'content' => ['text' => 'Is this hero good on this map, and are you good on it there?', 'size' => 'xl', 'bold' => true]],
                ['type' => 'text', 'x' => -1350, 'y' => -1495, 'width' => 2280, 'height' => 110, 'content' => ['text' => 'Pick a hero on the left and a map at the top right. The game types picked here go to every card; a season or dates only to the player\'s own games. Everyone\'s are from the latest patch. Your own games on one hero and map can be few, so look at the games beside the win rate.', 'color' => 'soft']],
                // Its player, game types and map go to every card in the group. The hero stays outside: the lists on the right are of every hero
                ['type' => 'group', 'x' => -930, 'y' => -1380, 'width' => 2280, 'height' => 2520, 'content' => ['text' => '', 'fill' => false]],
                ['type' => 'block_player_top', 'x' => -890, 'y' => -1370, 'width' => 1800, 'content' => ['title' => 'Should I Play This Hero on This Map?']],
                ['type' => 'block_map', 'x' => 950, 'y' => -1370, 'content' => ['maps' => ['Infernal Shrines']]],
                ['type' => 'block_hero', 'x' => -1350, 'y' => -1140, 'content' => ['hero' => 'Lúcio']],
                ['type' => 'recipe_heroes', 'x' => -890, 'y' => -1140, 'width' => 1200, 'filters' => ['arrow' => ['hero', 'game_map'], 'recipe' => [
                    'name' => 'This Hero on This Map',
                    'steps' => [
                        ['do' => 'group', 'by' => ['hero']],
                        ['do' => 'work_out', 'columns' => ['win_rate', 'confidence']],
                    ],
                    'min_games' => 10, 'show' => 'number',
                ]]],
                ['type' => 'recipe_player_compared', 'x' => -890, 'y' => -680, 'width' => 1200, 'filters' => ['arrow' => ['player', 'hero', 'game_map'], 'recipe' => [
                    'name' => 'You on This Hero and Map',
                    'steps' => [
                        ['do' => 'group', 'by' => ['hero']],
                        ['do' => 'work_out', 'columns' => ['win_rate']],
                    ],
                    'min_games' => 1, 'show' => 'number', 'compare' => ['who' => 'everyone', 'filters' => []],
                ]]],
                // One hero on one map on one patch: few builds have the usual 50 games
                ['type' => 'recipe_hp_algorithm', 'x' => -890, 'y' => -220, 'width' => 1200, 'filters' => ['arrow' => ['hero', 'game_map'], 'recipe' => [
                    'name' => 'Builds to Play', 'steps' => $recipeBuilds(['talent_1', 'talent_4', 'talent_7']), 'min_games' => 10, 'show' => 'builds',
                ]]],
                ['type' => 'global_talent_builder_selected', 'x' => -250, 'y' => 650],
                // By the lowest likely win rate, so a few lucky games can't put a hero on top
                ['type' => 'recipe_heroes', 'x' => 410, 'y' => -1140, 'width' => 900, 'filters' => ['arrow' => ['game_map'], 'recipe' => [
                    'name' => 'Best Heroes on This Map',
                    'steps' => [
                        ['do' => 'group', 'by' => ['hero']],
                        ['do' => 'work_out', 'columns' => ['win_rate', 'win_rate_low']],
                        ['do' => 'sort', 'by' => 'win_rate_low', 'direction' => 'desc'],
                        ['do' => 'keep', 'how' => 'top', 'count' => 10],
                    ],
                    'min_games' => 50, 'show' => 'table',
                ]]],
                ['type' => 'recipe_player', 'x' => 410, 'y' => -40, 'width' => 900, 'filters' => ['arrow' => ['player', 'game_map'], 'recipe' => [
                    'name' => 'Your Best Heroes on This Map',
                    'steps' => [
                        ['do' => 'group', 'by' => ['hero']],
                        ['do' => 'work_out', 'columns' => ['win_rate', 'win_rate_low']],
                        ['do' => 'sort', 'by' => 'win_rate_low', 'direction' => 'desc'],
                        ['do' => 'keep', 'how' => 'top', 'count' => 10],
                    ],
                    'min_games' => 1, 'show' => 'table',
                ]]],
                // Its rows are the enemies picked beside it
                ['type' => 'global_matchups_enemy', 'x' => -890, 'y' => 650, 'width' => 560, 'filters' => ['arrow' => ['hero', 'game_map']]],
                ['type' => 'text', 'x' => -1350, 'y' => 590, 'width' => 360, 'height' => 50, 'content' => ['text' => 'Enemies in your draft', 'bold' => true]],
                ['type' => 'block_hero', 'x' => -1350, 'y' => 650, 'fill' => false, 'content' => ['hero' => 'Valla']],
                ['type' => 'block_hero', 'x' => -1350, 'y' => 950, 'fill' => false, 'content' => ['hero' => 'Muradin']],
                ['type' => 'block_hero', 'x' => -1350, 'y' => 1250, 'fill' => false, 'content' => ['hero' => 'Malfurion']],
            ],
            'arrows' => [
                [5, 6, 'hero'], [5, 7, 'hero'], [5, 8, 'hero'], [5, 12, 'hero'], [8, 9, 'build', ['bottom', 'top']],
                [14, 12, 'compare'], [15, 12, 'compare'], [16, 12, 'compare'],
            ],
        ],
        'patch_changes' => [
            'title' => 'What Changed This Patch', 'blueprint' => true, 'page' => 'blueprints', 'panel' => 'Examples',
            'description' => 'The latest patch beside the one before it: the heroes whose win rate rose and fell the most, and the ones people play more now. Click a hero for their win rate patch by patch, and the builds to play on the biggest riser.',
            'cards' => [
                ['type' => 'text', 'x' => -1450, 'y' => -1490, 'width' => 2280, 'height' => 50, 'content' => ['text' => 'Who went up, who went down, and what are people playing now?', 'size' => 'xl', 'bold' => true]],
                ['type' => 'text', 'x' => -1450, 'y' => -1435, 'width' => 2280, 'height' => 110, 'content' => ['text' => 'The latest patch beside the one before it, both named on each list. Every game on each counts, so their game totals differ, for heroes with at least 50 games in both. Risers and fallers are only listed when the change is too big to be luck: Change vs Luck is about 1 for an ordinary wobble, and 7 or more gets a hero listed. In a patch\'s first days those lists can be short or empty. Click a hero in a list and the chart under it follows.', 'color' => 'soft']],
                // Its game types go to every card in the group
                ['type' => 'group', 'x' => -1490, 'y' => -1320, 'width' => 2980, 'height' => 2820, 'content' => ['text' => '', 'fill' => false]],
                ['type' => 'block_game_type', 'x' => -1450, 'y' => -1310],
                // A chart each: of several lists feeding one, only the last would count
                ['type' => 'recipe_heroes', 'x' => -1450, 'y' => -1070, 'width' => 900, 'filters' => ['recipe' => [
                    'name' => 'Biggest Risers',
                    'steps' => [
                        ['do' => 'group', 'by' => ['hero']],
                        ['do' => 'work_out', 'columns' => ['win_rate']],
                        $changeVsLuck,
                        ['do' => 'keep', 'how' => 'at_least', 'column' => 'math_1', 'value' => 7],
                        ['do' => 'keep', 'how' => 'at_least', 'column' => 'diff_win_rate', 'value' => 0],
                        ['do' => 'sort', 'by' => 'diff_win_rate', 'direction' => 'desc'],
                        ['do' => 'keep', 'how' => 'top', 'count' => 8],
                    ],
                    'min_games' => 50, 'show' => 'table', 'compare' => $previousPatch,
                ]]],
                ['type' => 'recipe_heroes', 'x' => -450, 'y' => -1070, 'width' => 900, 'filters' => ['recipe' => [
                    'name' => 'Biggest Fallers',
                    'steps' => [
                        ['do' => 'group', 'by' => ['hero']],
                        ['do' => 'work_out', 'columns' => ['win_rate']],
                        $changeVsLuck,
                        ['do' => 'keep', 'how' => 'at_least', 'column' => 'math_1', 'value' => 7],
                        ['do' => 'keep', 'how' => 'at_most', 'column' => 'diff_win_rate', 'value' => 0],
                        ['do' => 'sort', 'by' => 'diff_win_rate', 'direction' => 'asc'],
                        ['do' => 'keep', 'how' => 'top', 'count' => 8],
                    ],
                    'min_games' => 50, 'show' => 'table', 'compare' => $previousPatch,
                ]]],
                ['type' => 'recipe_heroes', 'x' => 550, 'y' => -1070, 'width' => 900, 'filters' => ['recipe' => [
                    'name' => 'Played More Now',
                    'steps' => [
                        ['do' => 'group', 'by' => ['hero']],
                        ['do' => 'work_out', 'columns' => ['share']],
                        ['do' => 'keep', 'how' => 'at_least', 'column' => 'other_games', 'value' => 50],
                        ['do' => 'sort', 'by' => 'diff_share', 'direction' => 'desc'],
                        ['do' => 'keep', 'how' => 'top', 'count' => 8],
                    ],
                    'min_games' => 50, 'show' => 'table', 'compare' => $previousPatch,
                ]]],
                ['type' => 'recipe_heroes', 'x' => -1450, 'y' => -10, 'width' => 900, 'filters' => ['arrow' => ['hero'], 'timeframe' => '@recent', 'recipe' => $byPatch]],
                ['type' => 'recipe_heroes', 'x' => -450, 'y' => -10, 'width' => 900, 'filters' => ['arrow' => ['hero'], 'timeframe' => '@recent', 'recipe' => $byPatch]],
                ['type' => 'recipe_heroes', 'x' => 550, 'y' => -10, 'width' => 900, 'filters' => ['arrow' => ['hero'], 'timeframe' => '@recent', 'recipe' => $byPatch]],
                // One hero on one patch: few builds have the usual 50 games
                ['type' => 'recipe_popular', 'x' => -1450, 'y' => 690, 'width' => 1200, 'filters' => ['arrow' => ['hero'], 'recipe' => [
                    'name' => 'Popular Builds This Patch', 'steps' => $recipeBuilds(null), 'min_games' => 10, 'show' => 'builds',
                ]]],
                ['type' => 'global_talent_builder_selected', 'x' => -50, 'y' => 690],
            ],
            // Around the left of the instructions beside them
            'arrows' => [
                [4, 7, 'hero', ['bottom', 'top']], [5, 8, 'hero', ['bottom', 'top']], [6, 9, 'hero', ['bottom', 'top']],
                // Round the chart between them, clear of the cards and the group's edge
                [4, 10, 'hero', ['left', 'left'], ['path' => 'step', 'bend' => ['x' => -530, 'y' => 0]]], [10, 11, 'build'],
            ],
        ],
        'build_lab' => [
            'title' => 'Build Lab', 'blueprint' => true, 'page' => 'blueprints', 'panel' => 'Examples',
            'description' => 'One hero\'s best builds, found four ways side by side: the best for each set of early talents, the best talent level by level, the most played, and the best with each level 10 talent. Each opens in a Selected Build of its own, with real games of the popular ones to watch. Beside them, when to change it: level 10 talents by map and game length, what Master players pick, what changed since the last patch, and strong builds few people play.',
            'asks' => ['hero'],
            'cards' => [
                ['type' => 'text', 'x' => -3010, 'y' => -2683, 'width' => 2280, 'height' => 50, 'content' => ['text' => 'Which build is best, and when should you change it?', 'size' => 'xl', 'bold' => true]],
                ['type' => 'text', 'x' => -3010, 'y' => -2628, 'width' => 2280, 'height' => 110, 'content' => ['text' => 'Pick a hero, and each list on the left finds its best builds its own way. A build that does well in several lists is a safer pick than one that tops a single list. Level by Level and Underused Builds show win rate and the other three win chance, so compare those builds, not their numbers. The right side shows when a build should change: by map, by game length, in Master and since the last patch. If a list is short, pick more timeframes.', 'color' => 'soft']],
                // Its hero and game types go to every card
                ['type' => 'group', 'x' => -3070, 'y' => -2513, 'width' => 6140, 'height' => 5195, 'content' => ['text' => '', 'fill' => false]],
                ['type' => 'block_hero', 'x' => -3010, 'y' => -2503, 'content' => ['hero' => 'Lúcio']],
                ['type' => 'block_game_type', 'x' => -2610, 'y' => -2503],
                ['type' => 'block_timeframe', 'x' => -3010, 'y' => -2263, 'content' => ['timeframe' => '@major']],
                ['type' => 'text', 'x' => -3010, 'y' => -2073, 'width' => 1860, 'height' => 60, 'content' => ['text' => 'The most played build for each set of talents at 1, 4 and 7, by win chance.', 'color' => 'soft']],
                ['type' => 'recipe_hp_algorithm', 'x' => -3010, 'y' => -1993, 'width' => 1200, 'filters' => ['arrow' => ['hero'], 'recipe' => [
                    'name' => 'HP Algorithm Builds', 'steps' => $recipeBuilds(['talent_1', 'talent_4', 'talent_7']), 'min_games' => 10, 'show' => 'builds',
                ]]],
                ['type' => 'global_talent_builder_selected', 'x' => -1710, 'y' => -1993],
                ['type' => 'text', 'x' => -1030, 'y' => -2073, 'width' => 1860, 'height' => 60, 'content' => ['text' => 'From each level 1 talent, the best talent at each level after it. A build stops early where too few games are left.', 'color' => 'soft']],
                ['type' => 'recipe_level_by_level', 'x' => -1030, 'y' => -1993, 'width' => 1260, 'filters' => ['arrow' => ['hero']]],
                ['type' => 'global_talent_builder_selected', 'x' => 290, 'y' => -1993],
                ['type' => 'text', 'x' => -3010, 'y' => -1173, 'width' => 1860, 'height' => 60, 'content' => ['text' => 'The builds people play most, by win chance.', 'color' => 'soft']],
                ['type' => 'recipe_popular', 'x' => -3010, 'y' => -1093, 'width' => 1200, 'filters' => ['arrow' => ['hero'], 'recipe' => [
                    'name' => 'Popular Builds', 'steps' => $recipeBuilds(null), 'min_games' => 10, 'show' => 'builds',
                ]]],
                ['type' => 'global_talent_builder_selected', 'x' => -1710, 'y' => -1093],
                ['type' => 'text', 'x' => -1030, 'y' => -1173, 'width' => 1860, 'height' => 60, 'content' => ['text' => 'The most played build for each level 10 talent, by win chance.', 'color' => 'soft']],
                ['type' => 'recipe_unique_level_10', 'x' => -1030, 'y' => -1093, 'width' => 1200, 'filters' => ['arrow' => ['hero'], 'recipe' => [
                    'name' => 'Builds by Level 10 Talent', 'steps' => $recipeBuilds(['talent_10']), 'min_games' => 10, 'show' => 'builds',
                ]]],
                ['type' => 'global_talent_builder_selected', 'x' => 270, 'y' => -1093],
                // Only one list can feed it; the most played builds have the most games to show
                ['type' => 'global_talent_builder_replays', 'x' => -3010, 'y' => -273],
                // Its timeframes go to all but the last patch's, which has the newest one
                ['type' => 'group', 'x' => -3050, 'y' => -2313, 'width' => 6100, 'height' => 4135, 'content' => ['text' => '', 'fill' => false]],
                ['type' => 'text', 'x' => 930, 'y' => -2073, 'width' => 2080, 'height' => 60, 'content' => ['text' => 'Which level 10 talent? Read across a map\'s row, or see which line is on top in long games.', 'color' => 'soft']],
                ['type' => 'recipe_heroes', 'x' => 930, 'y' => -1993, 'width' => 1028, 'filters' => ['arrow' => ['hero'], 'recipe' => [
                    'name' => 'Level 10 Talents by Map',
                    'steps' => [
                        ['do' => 'group', 'by' => ['map', 'talent_10']],
                        ['do' => 'work_out', 'columns' => ['win_rate']],
                        ['do' => 'sort', 'by' => 'games', 'direction' => 'desc'],
                    ],
                    'min_games' => 50, 'show' => 'heatmap', 'value' => 'win_rate',
                ]]],
                ['type' => 'recipe_heroes', 'x' => 1982, 'y' => -1993, 'width' => 1028, 'filters' => ['arrow' => ['hero'], 'recipe' => [
                    'name' => 'Level 10 Talents by Game Length', 'steps' => $winRateBy(['talent_10', 'game_length']), 'min_games' => 50, 'show' => 'lines', 'value' => 'win_rate',
                ]]],
                ['type' => 'text', 'x' => 930, 'y' => -1133, 'width' => 2080, 'height' => 70, 'content' => ['text' => 'What do Master players pick differently? Share of Games is how often each talent is picked. The ones they pick most over the other ranks are first.', 'color' => 'soft']],
                ...$masterTalents(930, -1053, 2080, 0, 500),
                ['type' => 'text', 'x' => 930, 'y' => -53, 'width' => 1860, 'height' => 70, 'content' => ['text' => 'Builds that win, but that at most 2% of players pick. Few games can be luck, so the lowest likely win rate decides the order.', 'color' => 'soft']],
                ['type' => 'recipe_popular', 'x' => 930, 'y' => 27, 'width' => 1440, 'filters' => ['arrow' => ['hero'], 'recipe' => [
                    'name' => 'Underused Builds',
                    'steps' => [
                        ['do' => 'group', 'by' => ['build']],
                        ['do' => 'work_out', 'columns' => ['win_rate', 'confidence', 'win_rate_low', 'share']],
                        ['do' => 'keep', 'how' => 'at_most', 'column' => 'share', 'value' => 2],
                        ['do' => 'sort', 'by' => 'win_rate_low', 'direction' => 'desc'],
                        ['do' => 'keep', 'how' => 'top', 'count' => 7],
                    ],
                    'min_games' => 30, 'show' => 'builds',
                ]]],
                ['type' => 'global_talent_builder_selected', 'x' => 2450, 'y' => 27],
                ['type' => 'text', 'x' => -3010, 'y' => 1882, 'width' => 2280, 'height' => 50, 'content' => ['text' => 'What changed this patch?', 'size' => 'xl', 'bold' => true]],
                ['type' => 'text', 'x' => -3010, 'y' => 1937, 'width' => 2280, 'height' => 60, 'content' => ['text' => 'The latest patch beside the one before it, whatever timeframes are picked above. The talents people pick more now are first.', 'color' => 'soft']],
                ...$patchTalents(-3010, 2017, 1998, 2022),
                ['type' => 'text', 'x' => -1030, 'y' => -281, 'width' => 1860, 'height' => 68, 'content' => ['text' => 'Every build at once. Wide lines are played a lot, teal ones win more and red ones less. Click talents to see only the builds through them, or see what Master players pick.', 'color' => 'soft']],
                ['type' => 'global_talent_builder_paths', 'x' => -1030, 'y' => -213, 'width' => 1260, 'filters' => ['arrow' => ['hero']]],
                ['type' => 'text', 'x' => -3010, 'y' => 687, 'width' => 2280, 'height' => 50, 'content' => ['text' => 'Make your own builds', 'size' => 'xl', 'bold' => true]],
                ['type' => 'text', 'x' => -3010, 'y' => 742, 'width' => 2280, 'height' => 60, 'content' => ['text' => 'Decide what makes a build good. Drag the sliders, and the list follows.', 'color' => 'soft']],
                ['type' => 'recipe_own_builds', 'x' => -3010, 'y' => 822, 'width' => 1860, 'filters' => ['arrow' => ['hero']]],
                ['type' => 'global_talent_builder_selected', 'x' => -1050, 'y' => 822],
                ['type' => 'global_talent_builder_selected', 'x' => 290, 'y' => -213],
            ],
            'arrows' => [[7, 8, 'build'], [10, 11, 'build'], [13, 14, 'build'], [16, 17, 'build'], [13, 18, 'build', ['bottom', 'top']], [27, 28, 'build'], [37, 38, 'build'], [34, 39, 'build']],
        ],
        'rank_gap' => [
            'title' => 'Low Ranks Against Master', 'blueprint' => true, 'page' => 'blueprints', 'panel' => 'Examples',
            'description' => 'The heroes that win in Bronze and Silver but not in Master, and the other way round. Click one for the builds each rank plays on it, and see a whole role\'s heroes rank by rank.',
            'cards' => [
                ['type' => 'text', 'x' => -2050, 'y' => -1550, 'width' => 2280, 'height' => 50, 'content' => ['text' => 'Which heroes win in low ranks but not in Master?', 'size' => 'xl', 'bold' => true]],
                ['type' => 'text', 'x' => -2050, 'y' => -1495, 'width' => 2280, 'height' => 110, 'content' => ['text' => 'Bronze and Silver beside Master, for heroes with at least 50 games in both, when the gap is too big to be luck: Gap vs Luck is about 1 for an ordinary wobble, and 7 or more gets a hero listed. Click a hero in a list, and the builds under it show what each rank plays. It starts on the latest four patches, as Master has the fewest games. Ranks are Heroes Profile\'s own.', 'color' => 'soft']],
                // Its game types and timeframes go to every card in the group. The role stays outside: it's for the heatmap alone
                ['type' => 'group', 'x' => -2090, 'y' => -1380, 'width' => 3740, 'height' => 2940, 'content' => ['text' => '', 'fill' => false]],
                ['type' => 'block_game_type', 'x' => -2050, 'y' => -1370],
                ['type' => 'block_timeframe', 'x' => -1650, 'y' => -1370, 'content' => ['timeframe' => '@recent:4']],
                // Builds of its own for each list: of two feeding one card, only the last would count
                ['type' => 'recipe_heroes', 'x' => -2050, 'y' => -1130, 'width' => 1200, 'filters' => ['league_tier' => [1, 2], 'recipe' => [
                    'name' => 'Better in Bronze and Silver',
                    'steps' => [
                        ['do' => 'group', 'by' => ['hero']],
                        ['do' => 'work_out', 'columns' => ['win_rate']],
                        ['name' => 'Gap vs Luck'] + $changeVsLuck,
                        ['do' => 'keep', 'how' => 'at_least', 'column' => 'math_1', 'value' => 7],
                        ['do' => 'keep', 'how' => 'at_least', 'column' => 'diff_win_rate', 'value' => 0],
                        ['do' => 'sort', 'by' => 'diff_win_rate', 'direction' => 'desc'],
                        ['do' => 'keep', 'how' => 'top', 'count' => 8],
                    ],
                    'min_games' => 50, 'show' => 'table', 'compare' => ['who' => 'everyone', 'filters' => ['league_tier' => [6]]],
                ]]],
                ['type' => 'recipe_heroes', 'x' => -750, 'y' => -1130, 'width' => 1200, 'filters' => ['league_tier' => [1, 2], 'recipe' => [
                    'name' => 'Better in Master',
                    'steps' => [
                        ['do' => 'group', 'by' => ['hero']],
                        ['do' => 'work_out', 'columns' => ['win_rate']],
                        ['name' => 'Gap vs Luck'] + $changeVsLuck,
                        ['do' => 'keep', 'how' => 'at_least', 'column' => 'math_1', 'value' => 7],
                        ['do' => 'keep', 'how' => 'at_most', 'column' => 'diff_win_rate', 'value' => 0],
                        ['do' => 'sort', 'by' => 'diff_win_rate', 'direction' => 'asc'],
                        ['do' => 'keep', 'how' => 'top', 'count' => 8],
                    ],
                    'min_games' => 50, 'show' => 'table', 'compare' => ['who' => 'everyone', 'filters' => ['league_tier' => [6]]],
                ]]],
                ['type' => 'recipe_popular', 'x' => -2050, 'y' => -70, 'width' => 1200, 'filters' => ['arrow' => ['hero'], 'league_tier' => [1, 2], 'recipe' => [
                    'name' => 'Builds in Bronze and Silver', 'steps' => $recipeBuilds(null), 'min_games' => 10, 'show' => 'builds',
                ]]],
                ['type' => 'recipe_popular', 'x' => -750, 'y' => -70, 'width' => 1200, 'filters' => ['arrow' => ['hero'], 'league_tier' => [1, 2], 'recipe' => [
                    'name' => 'Builds in Bronze and Silver', 'steps' => $recipeBuilds(null), 'min_games' => 10, 'show' => 'builds',
                ]]],
                ['type' => 'recipe_popular', 'x' => -2050, 'y' => 750, 'width' => 1200, 'filters' => ['arrow' => ['hero'], 'league_tier' => [6], 'recipe' => [
                    'name' => 'Builds in Master', 'steps' => $recipeBuilds(null), 'min_games' => 10, 'show' => 'builds',
                ]]],
                ['type' => 'recipe_popular', 'x' => -750, 'y' => 750, 'width' => 1200, 'filters' => ['arrow' => ['hero'], 'league_tier' => [6], 'recipe' => [
                    'name' => 'Builds in Master', 'steps' => $recipeBuilds(null), 'min_games' => 10, 'show' => 'builds',
                ]]],
                // One role at a time: every hero at every rank is more rows than a recipe has
                ['type' => 'recipe_heroes', 'x' => 610, 'y' => -1130, 'width' => 1000, 'filters' => ['arrow' => ['role'], 'league_tier' => [1, 2, 3, 4, 5, 6], 'recipe' => [
                    'name' => 'Win Rate by Rank',
                    'steps' => [
                        ['do' => 'group', 'by' => ['hero', 'rank']],
                        ['do' => 'work_out', 'columns' => ['win_rate']],
                        ['do' => 'sort', 'by' => 'games', 'direction' => 'desc'],
                    ],
                    'min_games' => 50, 'show' => 'heatmap', 'value' => 'win_rate',
                ]]],
                ['type' => 'block_role', 'x' => 1750, 'y' => -1130, 'content' => ['roles' => ['Healer']]],
            ],
            // Around the left of the instructions beside them
            'arrows' => [
                [5, 7, 'hero', ['bottom', 'top']], [6, 8, 'hero', ['bottom', 'top']],
                // Round the builds between them
                [5, 9, 'hero', ['left', 'left'], ['path' => 'step', 'bend' => ['x' => -530, 'y' => 0]]],
                [6, 10, 'hero', ['right', 'right'], ['path' => 'step', 'bend' => ['x' => 80, 'y' => 0]]],
                [12, 11, 'role'],
            ],
        ],
        'fair_matchmaking' => [
            'title' => 'Is Matchmaking Fair?', 'blueprint' => true, 'page' => 'blueprints', 'panel' => 'Examples',
            'description' => 'Do five solos really get matched against five-stacks, how often, and who wins? Every team setup against every other, how even the teams\' ratings were, and the same for one player\'s own games.',
            'asks' => ['player'],
            'cards' => [
                ['type' => 'text', 'x' => -1960, 'y' => -3462, 'width' => 2600, 'height' => 50, 'content' => ['text' => 'Is matchmaking fair, and do solos get five-stacks?', 'size' => 'xl', 'bold' => true]],
                ['type' => 'text', 'x' => -1960, 'y' => -3407, 'width' => 2600, 'height' => 130, 'content' => ['text' => 'Each number is about the team on the left, playing against the team at the top. If parties were kept apart, five solos would only ever meet five solos. Win rates near 50% mean neither side had the edge. Teams are often rated differently, such as five solos rated higher than the team of 5 they meet, so the evenly rated games have a table of their own. Match Evenness is how close to a coin flip the teams\' ratings made the game: 100% is as even as it gets. It uses Heroes Profile\'s own MMR, not Blizzard\'s, and doesn\'t say who was ahead. A game counts once for each player in it.', 'color' => 'soft']],
                ['type' => 'group', 'x' => -2000, 'y' => -3282, 'width' => 4000, 'height' => 5645, 'content' => ['text' => '', 'fill' => false]],
                ['type' => 'block_game_type', 'x' => -1960, 'y' => -3272],
                ['type' => 'block_timeframe', 'x' => -1560, 'y' => -3272, 'content' => ['timeframe' => ['2.57'], 'timeframe_type' => 'major']],
                ['type' => 'recipe_heroes', 'x' => -1960, 'y' => -3082, 'width' => 1280, 'filters' => ['recipe' => [
                    'name' => 'How Often They Meet',
                    'steps' => [
                        ['do' => 'group', 'by' => ['team_setup', 'enemy_setup']],
                        ['do' => 'work_out', 'columns' => ['share_first', 'distinct_games']],
                    ],
                    'min_games' => 100, 'show' => 'heatmap', 'value' => 'share_first',
                ]]],
                ['type' => 'recipe_heroes', 'x' => -640, 'y' => -3082, 'width' => 1280, 'filters' => ['recipe' => [
                    'name' => 'How Often the Left Team Wins',
                    'steps' => [
                        ['do' => 'group', 'by' => ['team_setup', 'enemy_setup']],
                        ['do' => 'work_out', 'columns' => ['win_rate', 'distinct_games']],
                    ],
                    'min_games' => 100, 'show' => 'heatmap', 'value' => 'win_rate',
                ]]],
                ['type' => 'recipe_heroes', 'x' => -1960, 'y' => -2482, 'width' => 1280, 'filters' => ['recipe' => [
                    'name' => 'How Close the Ratings Were',
                    'steps' => [
                        ['do' => 'group', 'by' => ['team_setup', 'enemy_setup']],
                        ['do' => 'work_out', 'columns' => ['evenness', 'distinct_games']],
                    ],
                    'min_games' => 100, 'show' => 'heatmap', 'value' => 'evenness',
                ]]],
                ['type' => 'recipe_heroes', 'x' => -640, 'y' => -2482, 'width' => 1280, 'filters' => ['recipe' => [
                    'name' => 'How Common Each Team Setup Is',
                    'steps' => [
                        ['do' => 'group', 'by' => ['team_setup']],
                        ['do' => 'work_out', 'columns' => ['share', 'win_rate', 'evenness']],
                        ['do' => 'sort', 'by' => 'share', 'direction' => 'desc'],
                    ],
                    'min_games' => 100, 'show' => 'table',
                ]]],
                ['type' => 'recipe_heroes', 'x' => 680, 'y' => -2482, 'width' => 1280, 'filters' => ['recipe' => [
                    'name' => 'Even and Uneven Games by Rank',
                    'steps' => [
                        ['do' => 'group', 'by' => ['rank', 'evenness']],
                        ['do' => 'work_out', 'columns' => ['share_first']],
                    ],
                    'min_games' => 100, 'show' => 'heatmap', 'value' => 'share_first',
                ]]],
                ['type' => 'recipe_heroes', 'x' => -1960, 'y' => -327, 'width' => 1280, 'filters' => ['recipe' => [
                    'name' => 'Win Rate by Rank and Party Size',
                    'steps' => [
                        ['do' => 'group', 'by' => ['rank', 'party_size']],
                        ['do' => 'work_out', 'columns' => ['win_rate']],
                    ],
                    'min_games' => 100, 'show' => 'heatmap', 'value' => 'win_rate',
                ]]],
                ['type' => 'recipe_heroes', 'x' => -1960, 'y' => 273, 'width' => 1280, 'filters' => ['recipe' => [
                    'name' => 'Do Uneven Games End Sooner?',
                    'steps' => [
                        ['do' => 'group', 'by' => ['evenness']],
                        ['do' => 'work_out', 'columns' => ['share', 'avg_game_time']],
                        ['do' => 'sort', 'by' => 'share', 'direction' => 'desc'],
                    ],
                    'min_games' => 100, 'show' => 'table',
                ]]],
                ['type' => 'recipe_player', 'x' => -640, 'y' => 1033, 'width' => 1280, 'filters' => ['arrow' => ['player'], 'recipe' => [
                    'name' => 'Who You Play Against',
                    'steps' => [
                        ['do' => 'group', 'by' => ['enemy_setup']],
                        ['do' => 'work_out', 'columns' => ['share', 'win_rate', 'evenness']],
                        ['do' => 'sort', 'by' => 'share', 'direction' => 'desc'],
                    ],
                    'min_games' => 1, 'show' => 'table',
                ]]],
                ['type' => 'recipe_player', 'x' => 680, 'y' => 1033, 'width' => 1280, 'filters' => ['arrow' => ['player'], 'recipe' => [
                    'name' => 'Your Party Against Theirs',
                    'steps' => [
                        ['do' => 'group', 'by' => ['party_size', 'enemy_party']],
                        ['do' => 'work_out', 'columns' => ['win_rate']],
                    ],
                    'min_games' => 1, 'show' => 'heatmap', 'value' => 'win_rate',
                ]]],
                // Only for the two beside it: everyone's games aren't a player's
                ['type' => 'block_player', 'x' => -640, 'y' => 773],
                // The matchup it's about stands out: a team of 5 against 5 Solo
                ['type' => 'recipe_heroes', 'x' => -640, 'y' => -327, 'width' => 2600, 'filters' => ['recipe' => [
                    'name' => 'Games per Matchup',
                    'steps' => [
                        ['do' => 'group', 'by' => ['setup_matchup']],
                        ['do' => 'work_out', 'columns' => ['distinct_games', 'share']],
                        ['do' => 'sort', 'by' => 'distinct_games', 'direction' => 'desc'],
                    ],
                    'min_games' => 10, 'show' => 'bars', 'value' => 'distinct_games', 'highlight' => 5000000005,
                ]]],
                // Few games and one patch need more time than the rest of the board, so a group with a timeframe of its own
                ['type' => 'text', 'x' => -1960, 'y' => 2423, 'width' => 2600, 'height' => 50, 'content' => ['text' => 'A longer look: since December 2024', 'size' => 'xl', 'bold' => true]],
                ['type' => 'group', 'x' => -2000, 'y' => 2493, 'width' => 4000, 'height' => 1570, 'content' => ['text' => '', 'fill' => false]],
                ['type' => 'block_game_type', 'x' => -1960, 'y' => 2503],
                ['type' => 'block_timeframe', 'x' => -1560, 'y' => 2503, 'content' => $longLook],
                ['type' => 'text', 'x' => -1960, 'y' => 2680, 'width' => 1940, 'height' => 130, 'content' => ['text' => $aboutRatings, 'color' => 'soft']],
                ['type' => 'text', 'x' => 20, 'y' => 2680, 'width' => 1940, 'height' => 130, 'content' => ['text' => $conjecture, 'color' => 'yellow']],
                ['type' => 'recipe_heroes', 'x' => -1960, 'y' => 2813, 'width' => 1940, 'filters' => ['recipe' => [
                    'name' => 'How Often a Team of 5 Beats 5 Solo, by MMR',
                    'steps' => [
                        ['do' => 'group', 'by' => ['team_mmr_gap']],
                        ['do' => 'only', 'key' => 'only_1', 'name' => 'Team of 5', 'when' => ['team_setup' => [50000], 'enemy_setup' => [5]], 'columns' => ['win_rate', 'games'], 'min_games' => 100],
                    ],
                    'min_games' => 100, 'show' => 'bars', 'value' => 'only_1_win_rate',
                ]]],
                ['type' => 'recipe_heroes', 'x' => 20, 'y' => 2813, 'width' => 1940, 'filters' => ['recipe' => [
                    'name' => 'Did Matchmaking Change?',
                    'steps' => [
                        ['do' => 'group', 'by' => ['patch']],
                        ['do' => 'only', 'key' => 'only_1', 'name' => 'Team of 5 against a quad or team of 5', 'when' => ['team_setup' => [50000], 'enemy_setup' => [4001, 50000]], 'columns' => ['games'], 'min_games' => 10],
                        ['do' => 'only', 'key' => 'only_2', 'name' => 'Team of 5', 'when' => ['team_setup' => [50000]], 'columns' => ['games'], 'min_games' => 10],
                        ['do' => 'only', 'key' => 'only_3', 'name' => '5 Solo against a quad or triple', 'when' => ['team_setup' => [5], 'enemy_setup' => [302, 4001]], 'columns' => ['games'], 'min_games' => 10],
                        ['do' => 'only', 'key' => 'only_4', 'name' => '5 Solo', 'when' => ['team_setup' => [5]], 'columns' => ['games'], 'min_games' => 10],
                        ['do' => 'math', 'key' => 'math_1', 'name' => 'Teams of 5 that met a quad or team of 5', 'format' => 'percent', 'parts' => [['num' => 100], ['op' => '*'], ['col' => 'only_1_games'], ['op' => '/'], ['col' => 'only_2_games']]],
                        ['do' => 'math', 'key' => 'math_2', 'name' => '5 Solo that met a quad or triple', 'format' => 'percent', 'parts' => [['num' => 100], ['op' => '*'], ['col' => 'only_3_games'], ['op' => '/'], ['col' => 'only_4_games']]],
                    ],
                    // 1,000 games
                    'min_games' => 10000, 'show' => 'lines', 'value' => 'math_1', 'values' => ['math_1', 'math_2'],
                ]]],
                // The same, without the games one side was rated to win. Last, so the arrows' numbers stay
                ['type' => 'recipe_heroes', 'x' => 680, 'y' => -3082, 'width' => 1280, 'filters' => ['recipe' => [
                    'name' => 'How Often the Left Team Wins, Evenly Rated Games',
                    'steps' => [
                        ['do' => 'group', 'by' => ['team_setup', 'enemy_setup']],
                        ['do' => 'only', 'key' => 'only_1', 'name' => 'Evenly rated games', 'when' => ['evenness' => [3]], 'columns' => ['win_rate', 'distinct_games'], 'min_games' => 100],
                    ],
                    'min_games' => 100, 'show' => 'heatmap', 'value' => 'only_1_win_rate',
                ]]],
                // The tables above go by team, so a solo in a quad's team is lost in them: these are the solo players' own games
                ['type' => 'text', 'x' => -1960, 'y' => -1822, 'width' => 2600, 'height' => 50, 'content' => ['text' => 'If you queue alone', 'size' => 'xl', 'bold' => true]],
                ['type' => 'text', 'x' => -1960, 'y' => -1757, 'width' => 2600, 'height' => 110, 'content' => ['text' => $aboutSolos, 'color' => 'soft']],
                ['type' => 'recipe_heroes', 'x' => -1960, 'y' => -1627, 'width' => 1940, 'filters' => ['recipe' => [
                    'name' => 'Who You Face, by Party Size',
                    'steps' => [
                        ['do' => 'group', 'by' => ['party_size', 'enemy_party']],
                        ['do' => 'work_out', 'columns' => ['share_first', 'distinct_games']],
                    ],
                    'min_games' => 100, 'show' => 'heatmap', 'value' => 'share_first',
                ]]],
                ['type' => 'recipe_heroes', 'x' => 20, 'y' => -1627, 'width' => 1940, 'filters' => ['recipe' => [
                    'name' => 'How Often a Solo Player Meets a Big Party, by Their Own Team',
                    'comment' => 'The party they meet is always on the enemy team. Each group of bars is the solo player\'s own team: who else was on it.',
                    'steps' => [
                        ['do' => 'group', 'by' => ['team_setup']],
                        ...$soloAgainst,
                        // The setups with a solo in them
                        ['do' => 'keep', 'how' => 'at_least', 'column' => 'only_4_games', 'value' => 100],
                    ],
                    'min_games' => 100, 'show' => 'bars', 'value' => 'math_1', 'values' => ['math_1', 'math_2', 'math_3'],
                ]]],
                ['type' => 'recipe_heroes', 'x' => -1960, 'y' => -977, 'width' => 1940, 'filters' => ['recipe' => [
                    'name' => 'How Often a Solo Player Wins',
                    'steps' => [
                        ['do' => 'group', 'by' => ['team_setup', 'enemy_party']],
                        ['do' => 'only', 'key' => 'only_1', 'name' => 'Solo players', 'when' => ['party_size' => [1]], 'columns' => ['win_rate', 'games', 'distinct_games'], 'min_games' => 100],
                        ['do' => 'keep', 'how' => 'at_least', 'column' => 'only_1_games', 'value' => 100],
                    ],
                    'min_games' => 100, 'show' => 'heatmap', 'value' => 'only_1_win_rate',
                ]]],
                ['type' => 'recipe_heroes', 'x' => 20, 'y' => -977, 'width' => 1940, 'filters' => ['recipe' => [
                    'name' => 'How Often a Solo Player Meets a Big Party, by Rank',
                    'comment' => 'The party they meet is always on the enemy team. Parties on the solo player\'s own team don\'t count.',
                    'steps' => [
                        ['do' => 'group', 'by' => ['rank']],
                        ...$soloAgainst,
                    ],
                    'min_games' => 100, 'show' => 'bars', 'value' => 'math_1', 'values' => ['math_1', 'math_2', 'math_3'],
                ]]],
                ['type' => 'recipe_player', 'x' => -640, 'y' => 1583, 'width' => 1280, 'filters' => ['arrow' => ['player'], 'recipe' => [
                    'name' => 'Who You Face, by Your Party Size',
                    'steps' => [
                        ['do' => 'group', 'by' => ['party_size', 'enemy_party']],
                        ['do' => 'work_out', 'columns' => ['share_first']],
                    ],
                    'min_games' => 1, 'show' => 'heatmap', 'value' => 'share_first',
                ]]],
                ['type' => 'recipe_heroes', 'x' => -1960, 'y' => 3463, 'width' => 3920, 'filters' => ['recipe' => [
                    'name' => 'Solo Players That Met a Team of 5, by Patch',
                    'steps' => [
                        ['do' => 'group', 'by' => ['patch']],
                        ['do' => 'only', 'key' => 'only_1', 'name' => 'Solo players against a team of 5', 'when' => ['party_size' => [1], 'enemy_setup' => [50000]], 'columns' => ['games'], 'min_games' => 10],
                        ['do' => 'only', 'key' => 'only_2', 'name' => 'Solo players', 'when' => ['party_size' => [1]], 'columns' => ['games'], 'min_games' => 10],
                        ['do' => 'only', 'key' => 'only_3', 'name' => 'With a quad, against a team of 5', 'when' => ['party_size' => [1], 'team_setup' => [4001], 'enemy_setup' => [50000]], 'columns' => ['games'], 'min_games' => 10],
                        ['do' => 'only', 'key' => 'only_4', 'name' => 'Solo players with a quad', 'when' => ['party_size' => [1], 'team_setup' => [4001]], 'columns' => ['games'], 'min_games' => 10],
                        ['do' => 'math', 'key' => 'math_1', 'name' => 'Every solo player', 'format' => 'percent', 'parts' => [['num' => 100], ['op' => '*'], ['col' => 'only_1_games'], ['op' => '/'], ['col' => 'only_2_games']]],
                        ['do' => 'math', 'key' => 'math_2', 'name' => 'Solo players with a quad', 'format' => 'percent', 'parts' => [['num' => 100], ['op' => '*'], ['col' => 'only_3_games'], ['op' => '/'], ['col' => 'only_4_games']]],
                    ],
                    'min_games' => 10000, 'show' => 'lines', 'value' => 'math_1', 'values' => ['math_1', 'math_2'],
                ]]],
            ],
            'arrows' => [[14, 12, 'player', ['bottom', 'top']], [14, 13, 'player', ['right', 'top']], [14, 31, 'player', ['left', 'left']]],
        ],
        'worth_learning' => [
            'title' => 'Is This Hero Worth Learning?', 'blueprint' => true, 'page' => 'blueprints', 'panel' => 'Examples',
            'description' => 'Two heroes side by side: how much more people win with them as their hero level goes up, whether that holds at every rank, and whether they need friends to do well.',
            'cards' => [
                ['type' => 'text', 'x' => -1280, 'y' => -1370, 'width' => 2280, 'height' => 50, 'content' => ['text' => 'How much does practice pay off, and does it hold at your rank?', 'size' => 'xl', 'bold' => true]],
                ['type' => 'text', 'x' => -1280, 'y' => -1315, 'width' => 2280, 'height' => 110, 'content' => ['text' => 'Pick two heroes to compare. A line that climbs with hero level is a hero that rewards practice; a flat one plays much the same from the start. People also keep playing the heroes they\'re good at, so not all of a climb is practice.', 'color' => 'soft']],
                // Its game types and timeframes go to every card in the group. The heroes stay outside: each has a column of its own
                ['type' => 'group', 'x' => -1320, 'y' => -890, 'width' => 2700, 'height' => 2260, 'content' => ['text' => '', 'fill' => false]],
                ['type' => 'block_hero', 'x' => -1280, 'y' => -1190, 'content' => ['hero' => 'Medivh']],
                ['type' => 'block_hero', 'x' => -120, 'y' => -1190, 'content' => ['hero' => 'D.Va']],
                ['type' => 'block_game_type', 'x' => 980, 'y' => -870],
                ['type' => 'block_timeframe', 'x' => 980, 'y' => -600, 'content' => ['timeframe' => '@recent:4']],
                ['type' => 'recipe_heroes', 'x' => -1280, 'y' => -870, 'width' => 1000, 'filters' => ['arrow' => ['hero'], 'recipe' => [
                    'name' => 'Win Rate by Hero Level', 'steps' => $winRateBy(['hero_level']), 'min_games' => 50, 'show' => 'lines', 'value' => 'win_rate',
                ]]],
                ['type' => 'recipe_heroes', 'x' => -1280, 'y' => -110, 'width' => 1000, 'filters' => ['arrow' => ['hero'], 'league_tier' => [1, 2, 3, 4, 5, 6], 'recipe' => [
                    'name' => 'Win Rate by Rank and Hero Level', 'steps' => $winRateBy(['rank', 'hero_level']), 'min_games' => 50, 'show' => 'heatmap', 'value' => 'win_rate',
                ]]],
                ['type' => 'recipe_heroes', 'x' => -1280, 'y' => 650, 'width' => 1000, 'filters' => ['arrow' => ['hero'], 'recipe' => [
                    'name' => 'Win Rate by Party Size', 'steps' => $winRateBy(['party_size']), 'min_games' => 50, 'show' => 'bars', 'value' => 'win_rate',
                ]]],
                ['type' => 'recipe_heroes', 'x' => -120, 'y' => -870, 'width' => 1000, 'filters' => ['arrow' => ['hero'], 'recipe' => [
                    'name' => 'Win Rate by Hero Level', 'steps' => $winRateBy(['hero_level']), 'min_games' => 50, 'show' => 'lines', 'value' => 'win_rate',
                ]]],
                ['type' => 'recipe_heroes', 'x' => -120, 'y' => -110, 'width' => 1000, 'filters' => ['arrow' => ['hero'], 'league_tier' => [1, 2, 3, 4, 5, 6], 'recipe' => [
                    'name' => 'Win Rate by Rank and Hero Level', 'steps' => $winRateBy(['rank', 'hero_level']), 'min_games' => 50, 'show' => 'heatmap', 'value' => 'win_rate',
                ]]],
                ['type' => 'recipe_heroes', 'x' => -120, 'y' => 650, 'width' => 1000, 'filters' => ['arrow' => ['hero'], 'recipe' => [
                    'name' => 'Win Rate by Party Size', 'steps' => $winRateBy(['party_size']), 'min_games' => 50, 'show' => 'bars', 'value' => 'win_rate',
                ]]],
            ],
            // Around the left of the instructions beside them
            'arrows' => [
                [3, 7, 'hero', ['bottom', 'top']], [4, 10, 'hero', ['bottom', 'top']],
                // Round the cards between them
                [3, 8, 'hero', ['left', 'left'], ['path' => 'step', 'bend' => ['x' => -530, 'y' => 0]]], [3, 9, 'hero', ['left', 'left'], ['path' => 'step', 'bend' => ['x' => -530, 'y' => 0]]],
                [4, 11, 'hero', ['left', 'left'], ['path' => 'step', 'bend' => ['x' => -80, 'y' => 0]]], [4, 12, 'hero', ['left', 'left'], ['path' => 'step', 'bend' => ['x' => -80, 'y' => 0]]],
            ],
        ],
        'mmr_rank_overview' => [
            'title' => 'Player MMR and Rank Overview', 'blueprint' => true, 'page' => 'blueprints', 'panel' => 'Examples',
            'description' => 'Are you climbing, and what helps or hurts? A player\'s MMR after every game beside their win rate season by season, their worst maps and heroes next to everyone\'s win rates, their best days and times, and how each hero has gone over the seasons.',
            'asks' => ['player'],
            'cards' => [
                ['type' => 'text', 'x' => -1996, 'y' => -6200, 'width' => 2280, 'height' => 50, 'content' => ['text' => 'Are you climbing, and what helps or hurts?', 'size' => 'xl', 'bold' => true]],
                ['type' => 'text', 'x' => -1996, 'y' => -6145, 'width' => 2280, 'height' => 110, 'content' => ['text' => 'Pick a player and the game types they play. It starts on Storm League with Hero League or Team League, whichever they played more, as that\'s where their Storm League MMR started. Leave the season empty to see every season; pick one and all of this is about that season. The MMR graph on the right shows one game type, the first one picked. MMR here is Heroes Profile\'s own, not the in-game rank. Week days only show on your own account, or for players who made theirs public.', 'color' => 'soft']],
                // Its player, game types, season and dates go to every card in the group
                ['type' => 'group', 'x' => -2036, 'y' => -6010, 'width' => 4072, 'height' => 8300, 'content' => ['text' => '', 'fill' => false]],
                // As wide as it draws, so its arrows start at its edges. Level with the Starting League's bottom
                ['type' => 'block_player_top', 'x' => -983, 'y' => -5777, 'content' => ['title' => 'Player MMR and Rank Overview']],
                // Any number of games: 10 a season left out most of what's played in ARAM. The whole width, for every season there's been
                ['type' => 'recipe_player', 'x' => -1996, 'y' => -5550, 'width' => 3992, 'filters' => ['arrow' => ['player'], 'recipe' => [
                    'name' => 'Your Heroes by Season',
                    'steps' => [
                        ['do' => 'group', 'by' => ['hero', 'season']],
                        ['do' => 'work_out', 'columns' => ['win_rate']],
                    ],
                    'min_games' => 1, 'show' => 'heatmap', 'value' => 'win_rate',
                ]]],
                ['type' => 'profile_mmr_panel', 'x' => -1996, 'y' => -1550, 'width' => 1030, 'filters' => ['arrow' => ['players']]],
                ['type' => 'profile_sl_rank_panel', 'x' => -906, 'y' => -1550, 'width' => 876, 'filters' => ['arrow' => ['players']]],
                // Every season they played, however few the games; as wide as the column, for all their names
                ['type' => 'recipe_player', 'x' => -1996, 'y' => -730, 'width' => 1966, 'filters' => ['arrow' => ['player'], 'recipe' => [
                    'name' => 'Win Rate by Season',
                    'steps' => [
                        ['do' => 'group', 'by' => ['season']],
                        ['do' => 'work_out', 'columns' => ['win_rate']],
                    ],
                    'min_games' => 1, 'show' => 'lines', 'value' => 'win_rate',
                ]]],
                ['type' => 'profile_weekday_panel', 'x' => -1996, 'y' => -30, 'width' => 1966, 'filters' => ['arrow' => ['players']]],
                // Only maps and heroes everyone has games on, for something to compare with
                ['type' => 'recipe_player_compared', 'x' => -1996, 'y' => 760, 'width' => 953, 'filters' => ['arrow' => ['player'], 'recipe' => [
                    'name' => 'Your Worst Maps',
                    'steps' => [
                        ['do' => 'group', 'by' => ['map']],
                        ['do' => 'work_out', 'columns' => ['win_rate']],
                        ['do' => 'keep', 'how' => 'at_least', 'column' => 'other_games', 'value' => 1],
                        ['do' => 'sort', 'by' => 'diff_win_rate', 'direction' => 'asc'],
                        ['do' => 'keep', 'how' => 'top', 'count' => 8],
                    ],
                    'min_games' => 10, 'show' => 'table', 'compare' => ['who' => 'everyone', 'filters' => []],
                ]]],
                ['type' => 'recipe_player_compared', 'x' => -983, 'y' => 760, 'width' => 953, 'filters' => ['arrow' => ['player'], 'recipe' => [
                    'name' => 'Your Worst Heroes',
                    'steps' => [
                        ['do' => 'group', 'by' => ['hero']],
                        ['do' => 'work_out', 'columns' => ['win_rate']],
                        ['do' => 'keep', 'how' => 'at_least', 'column' => 'other_games', 'value' => 1],
                        ['do' => 'sort', 'by' => 'diff_win_rate', 'direction' => 'asc'],
                        ['do' => 'keep', 'how' => 'top', 'count' => 8],
                    ],
                    'min_games' => 10, 'show' => 'table', 'compare' => ['who' => 'everyone', 'filters' => []],
                ]]],
                // Hero or Team League into Storm League. Newest first, so Storm League has the first colour
                ['type' => 'recipe_player', 'x' => 30, 'y' => -1550, 'width' => 1966, 'filters' => ['arrow' => ['player'], 'recipe' => [
                    'name' => 'MMR Over Time',
                    'steps' => [
                        ['do' => 'group', 'by' => ['game', 'game_type']],
                        ['do' => 'work_out', 'columns' => ['mmr']],
                        ['do' => 'sort', 'by' => 'game', 'direction' => 'desc'],
                    ],
                    'min_games' => 1, 'show' => 'lines', 'value' => 'mmr',
                ]]],
                // MMR after every game, with the games under it: a column of its own
                ['type' => 'player_mmr_page', 'x' => 30, 'y' => -850, 'filters' => ['arrow' => ['players']]],
                // The top gives it the player, and gets the game types back
                ['type' => 'block_old_league', 'x' => 1476, 'y' => -5930],
            ],
            'arrows' => [
                [3, 13, 'group', ['right', 'left'], ['path' => 'step']], [13, 3, 'game_type', ['top', 'top'], ['path' => 'step']],
            ],
        ],
        'scout_team' => [
            'title' => 'Scout a Team', 'blueprint' => true, 'page' => 'blueprints', 'panel' => 'Examples',
            'description' => 'Who are these five, and what do you ban? Pick up to five players: their MMR, MVP rate and record on one map side by side, then each one\'s most played heroes and the heroes they beat everyone\'s average on, from the last two seasons. For any team; private profiles stay private.',
            // Another team's players: none of them is you
            'asks' => [],
            'cards' => [
                ['type' => 'text', 'x' => -2530, 'y' => -1455, 'width' => 2280, 'height' => 50, 'content' => ['text' => 'Who are these five, and what do you ban?', 'size' => 'xl', 'bold' => true]],
                ['type' => 'text', 'x' => -2530, 'y' => -1400, 'width' => 2280, 'height' => 110, 'content' => ['text' => 'Search for each of their players in a Player Picker. Under each: the heroes they play most, then the ones they win more on than everyone does, which are the ones to ban. These are from the last two seasons, in the game types picked here. The MMR is for the first game type picked. A private profile shows nothing.', 'color' => 'soft']],
                // Its game types go to every card in it. The players are in a group of their own, as a group passes a recipe only its first player
                // Wide enough on the right for the last player's arrow to run clear of its edge
                ['type' => 'group', 'x' => -2590, 'y' => -1285, 'width' => 5270, 'height' => 2736, 'content' => ['text' => '', 'fill' => false]],
                ['type' => 'block_game_type', 'x' => -2530, 'y' => -1275, 'content' => ['game_type' => ['sl', 'ud', 'qm']]],
                // Its players and map go to the cards beside them, a row for each player
                ['type' => 'group', 'x' => -2550, 'y' => -1045, 'width' => 5100, 'height' => 640, 'content' => ['text' => '', 'fill' => false]],
                ['type' => 'block_map', 'x' => -2530, 'y' => -1035, 'content' => ['maps' => ['Infernal Shrines']]],
                ['type' => 'player_mmr_current', 'x' => -1490, 'y' => -1035, 'width' => 860, 'filters' => ['arrow' => ['players', 'game_type'], 'show_options' => true]],
                ['type' => 'profile_mvp_rate', 'x' => -450, 'y' => -1035, 'width' => 860, 'filters' => ['arrow' => ['players'], 'season' => '@recent:2']],
                ['type' => 'player_maps_win_rate', 'x' => 590, 'y' => -1035, 'width' => 860, 'filters' => ['arrow' => ['players', 'maps'], 'season' => '@recent:2']],
                ['type' => 'player_maps_games_played', 'x' => 1630, 'y' => -1035, 'width' => 860, 'filters' => ['arrow' => ['players', 'maps'], 'season' => '@recent:2']],
                // Each centred over its column, so its arrow goes straight down
                // On /Dashboard/Examples the first one opens on the viewer
                ['type' => 'block_player', 'x' => -2280, 'y' => -675],
                ['type' => 'block_player', 'x' => -1240, 'y' => -675, 'fill' => false],
                ['type' => 'block_player', 'x' => -200, 'y' => -675, 'fill' => false],
                ['type' => 'block_player', 'x' => 840, 'y' => -675, 'fill' => false],
                ['type' => 'block_player', 'x' => 1880, 'y' => -675, 'fill' => false],
                ['type' => 'recipe_player', 'x' => -2530, 'y' => -335, 'width' => 860, 'filters' => ['arrow' => ['player'], 'season' => '@recent:2', 'recipe' => $mostPlayed]],
                ['type' => 'recipe_player', 'x' => -1490, 'y' => -335, 'width' => 860, 'filters' => ['arrow' => ['player'], 'season' => '@recent:2', 'recipe' => $mostPlayed]],
                ['type' => 'recipe_player', 'x' => -450, 'y' => -335, 'width' => 860, 'filters' => ['arrow' => ['player'], 'season' => '@recent:2', 'recipe' => $mostPlayed]],
                ['type' => 'recipe_player', 'x' => 590, 'y' => -335, 'width' => 860, 'filters' => ['arrow' => ['player'], 'season' => '@recent:2', 'recipe' => $mostPlayed]],
                ['type' => 'recipe_player', 'x' => 1630, 'y' => -335, 'width' => 860, 'filters' => ['arrow' => ['player'], 'season' => '@recent:2', 'recipe' => $mostPlayed]],
                ['type' => 'recipe_player_compared', 'x' => -2530, 'y' => 535, 'width' => 860, 'filters' => ['arrow' => ['player'], 'season' => '@recent:2', 'recipe' => $toBan]],
                ['type' => 'recipe_player_compared', 'x' => -1490, 'y' => 535, 'width' => 860, 'filters' => ['arrow' => ['player'], 'season' => '@recent:2', 'recipe' => $toBan]],
                ['type' => 'recipe_player_compared', 'x' => -450, 'y' => 535, 'width' => 860, 'filters' => ['arrow' => ['player'], 'season' => '@recent:2', 'recipe' => $toBan]],
                ['type' => 'recipe_player_compared', 'x' => 590, 'y' => 535, 'width' => 860, 'filters' => ['arrow' => ['player'], 'season' => '@recent:2', 'recipe' => $toBan]],
                ['type' => 'recipe_player_compared', 'x' => 1630, 'y' => 535, 'width' => 860, 'filters' => ['arrow' => ['player'], 'season' => '@recent:2', 'recipe' => $toBan]],
            ],
            'arrows' => [
                [3, 4, 'game_type', ['right', 'top']],
                [10, 15, 'player', ['bottom', 'top']], [11, 16, 'player', ['bottom', 'top']], [12, 17, 'player', ['bottom', 'top']], [13, 18, 'player', ['bottom', 'top']], [14, 19, 'player', ['bottom', 'top']],
                // Down the gap beside the most played
                [10, 20, 'player', ['right', 'right'], $pastMostPlayed], [11, 21, 'player', ['right', 'right'], $pastMostPlayed], [12, 22, 'player', ['right', 'right'], $pastMostPlayed], [13, 23, 'player', ['right', 'right'], $pastMostPlayed], [14, 24, 'player', ['right', 'right'], $pastMostPlayed],
            ],
        ],
        'tonight' => [
            'title' => 'Who Plays What Tonight?', 'blueprint' => true, 'page' => 'blueprints', 'panel' => 'Examples',
            'description' => 'Five of you are on: who tanks, who heals, and on which hero? You and up to four friends side by side in every role, then on a hero you pick for each role, with the Drafter beside them.',
            'asks' => ['player'],
            'cards' => [
                ['type' => 'text', 'x' => -1813, 'y' => -1270, 'width' => 1966, 'height' => 50, 'content' => ['text' => 'Five of you are on. Who plays what?', 'size' => 'xl', 'bold' => true]],
                ['type' => 'text', 'x' => -1813, 'y' => -1215, 'width' => 1966, 'height' => 110, 'content' => ['text' => 'You are at the top; add your friends in the four Player Pickers. Each row is a role: who wins most in it, then who wins most on the hero picked there, and on how many games. Change a hero and only its row changes. Pick a season at the top for how you have all been playing lately. Then draft on the right; the Drafter takes no picks from here, so click the heroes in yourself.', 'color' => 'soft']],
                // Its players, game types, season and dates go to every card in the group, a row for each player
                ['type' => 'group', 'x' => -1853, 'y' => -1100, 'width' => 2606, 'height' => 2370, 'content' => ['text' => '', 'fill' => false]],
                ['type' => 'block_player_top', 'x' => -1813, 'y' => -1090, 'content' => ['title' => 'Who Plays What Tonight?']],
                ['type' => 'block_player', 'x' => -1813, 'y' => -860, 'fill' => false],
                ['type' => 'block_player', 'x' => -1278, 'y' => -860, 'fill' => false],
                ['type' => 'block_player', 'x' => -743, 'y' => -860, 'fill' => false],
                ['type' => 'block_player', 'x' => -208, 'y' => -860, 'fill' => false],
                // A row for each role. The group would give a card every hero picked in it, so each has its own by an arrow
                // Every card is as tall as with all five of you, so the heroes stay halfway down them
                ['type' => 'profile_tank_win_rate', 'x' => -1813, 'y' => -580, 'width' => 440, 'height' => 347, 'filters' => ['arrow' => ['players']]],
                ['type' => 'player_heroes_win_rate', 'x' => -1333, 'y' => -580, 'width' => 410, 'height' => 347, 'filters' => ['arrow' => ['players', 'heroes']]],
                ['type' => 'block_hero', 'x' => -775, 'y' => -487, 'row' => -580, 'content' => ['hero' => 'Muradin']],
                ['type' => 'player_heroes_games_played', 'x' => -267, 'y' => -580, 'width' => 420, 'height' => 347, 'filters' => ['arrow' => ['players', 'heroes']]],
                ['type' => 'profile_bruiser_win_rate', 'x' => -1813, 'y' => -210, 'width' => 440, 'height' => 347, 'filters' => ['arrow' => ['players']]],
                ['type' => 'player_heroes_win_rate', 'x' => -1333, 'y' => -210, 'width' => 410, 'height' => 347, 'filters' => ['arrow' => ['players', 'heroes']]],
                ['type' => 'block_hero', 'x' => -775, 'y' => -117, 'row' => -210, 'content' => ['hero' => 'Sonya']],
                ['type' => 'player_heroes_games_played', 'x' => -267, 'y' => -210, 'width' => 420, 'height' => 347, 'filters' => ['arrow' => ['players', 'heroes']]],
                ['type' => 'profile_healer_win_rate', 'x' => -1813, 'y' => 160, 'width' => 440, 'height' => 347, 'filters' => ['arrow' => ['players']]],
                ['type' => 'player_heroes_win_rate', 'x' => -1333, 'y' => 160, 'width' => 410, 'height' => 347, 'filters' => ['arrow' => ['players', 'heroes']]],
                ['type' => 'block_hero', 'x' => -775, 'y' => 253, 'row' => 160, 'content' => ['hero' => 'Lúcio']],
                ['type' => 'player_heroes_games_played', 'x' => -267, 'y' => 160, 'width' => 420, 'height' => 347, 'filters' => ['arrow' => ['players', 'heroes']]],
                ['type' => 'profile_melee_assassin_win_rate', 'x' => -1813, 'y' => 530, 'width' => 440, 'height' => 347, 'filters' => ['arrow' => ['players']]],
                ['type' => 'player_heroes_win_rate', 'x' => -1333, 'y' => 530, 'width' => 410, 'height' => 347, 'filters' => ['arrow' => ['players', 'heroes']]],
                ['type' => 'block_hero', 'x' => -775, 'y' => 623, 'row' => 530, 'content' => ['hero' => 'Illidan']],
                ['type' => 'player_heroes_games_played', 'x' => -267, 'y' => 530, 'width' => 420, 'height' => 347, 'filters' => ['arrow' => ['players', 'heroes']]],
                ['type' => 'profile_ranged_assassin_win_rate', 'x' => -1813, 'y' => 900, 'width' => 440, 'height' => 347, 'filters' => ['arrow' => ['players']]],
                ['type' => 'player_heroes_win_rate', 'x' => -1333, 'y' => 900, 'width' => 410, 'height' => 347, 'filters' => ['arrow' => ['players', 'heroes']]],
                ['type' => 'block_hero', 'x' => -775, 'y' => 993, 'row' => 900, 'content' => ['hero' => 'Valla']],
                ['type' => 'player_heroes_games_played', 'x' => -267, 'y' => 900, 'width' => 420, 'height' => 347, 'filters' => ['arrow' => ['players', 'heroes']]],
                ['type' => 'tools_drafter_page', 'x' => 813, 'y' => -1100, 'width' => 1600],
                // Who they play with the most, to drag onto the pickers
                ['type' => 'block_friends', 'x' => 193, 'y' => -1090],
            ],
            'arrows' => [
                [10, 9, 'hero'], [10, 11, 'hero'],
                [14, 13, 'hero'], [14, 15, 'hero'],
                [18, 17, 'hero'], [18, 19, 'hero'],
                [22, 21, 'hero'], [22, 23, 'hero'],
                [26, 25, 'hero'], [26, 27, 'hero'],
            ],
        ],
        'player_hero_loss_review' => [
            'title' => 'Player Hero Loss Review', 'blueprint' => true, 'page' => 'blueprints', 'panel' => 'Examples',
            'description' => 'The heroes you lose the most games on against everyone\'s average, then what goes wrong on the one you click: the maps you lose on, your builds beside the ones that win, who you play it with, and your own Analytics on its deaths, positioning and objectives.',
            'asks' => ['player'],
            'cards' => [
                ['type' => 'text', 'x' => -983, 'y' => -850, 'width' => 2040, 'height' => 50, 'content' => ['text' => 'Which hero do you lose the most games on, and why?', 'size' => 'xl', 'bold' => true]],
                ['type' => 'text', 'x' => -983, 'y' => -795, 'width' => 2040, 'height' => 110, 'content' => ['text' => 'Games Lost is how many more games you\'d have won on a hero at everyone\'s win rate. A hero you play a lot and lose a little on can add up to more than one you rarely play. The top one opens; click another hero and everything after it changes. Everyone\'s games are from the latest patch.', 'color' => 'soft']],
                // Its player, game types, season and dates go to both cards in the group
                ['type' => 'group', 'x' => -1023, 'y' => -680, 'width' => 2120, 'height' => 1280, 'content' => ['text' => '', 'fill' => false]],
                ['type' => 'block_player_top', 'x' => -983, 'y' => -670, 'content' => ['title' => 'Player Hero Loss Review']],
                ['type' => 'recipe_player_compared', 'x' => -983, 'y' => -440, 'width' => 1060, 'filters' => ['arrow' => ['player'], 'recipe' => [
                    'name' => 'Heroes You Lose Most On',
                    'steps' => [
                        ['do' => 'group', 'by' => ['hero']],
                        ['do' => 'work_out', 'columns' => ['win_rate']],
                        ['do' => 'keep', 'how' => 'at_least', 'column' => 'other_games', 'value' => 1],
                        ['do' => 'math', 'key' => 'math_1', 'name' => 'Games Lost', 'format' => 'number', 'parts' => [
                            ['op' => '('], ['col' => 'other_win_rate'], ['op' => '-'], ['col' => 'win_rate'], ['op' => ')'], ['op' => '*'], ['col' => 'games'], ['op' => '/'], ['num' => 100],
                        ]],
                        ['do' => 'sort', 'by' => 'math_1', 'direction' => 'desc'],
                        ['do' => 'keep', 'how' => 'top', 'count' => 8],
                    ],
                    'min_games' => 10, 'show' => 'table', 'compare' => ['who' => 'everyone', 'filters' => []],
                ]]],
                ['type' => 'recipe_player_compared', 'x' => 157, 'y' => -440, 'width' => 900, 'filters' => ['arrow' => ['player', 'hero'], 'recipe' => [
                    'name' => 'Maps You Lose On With It',
                    'steps' => [
                        ['do' => 'group', 'by' => ['map']],
                        ['do' => 'work_out', 'columns' => ['win_rate']],
                        ['do' => 'keep', 'how' => 'at_least', 'column' => 'other_games', 'value' => 1],
                        ['do' => 'sort', 'by' => 'diff_win_rate', 'direction' => 'asc'],
                        ['do' => 'keep', 'how' => 'top', 'count' => 8],
                    ],
                    'min_games' => 5, 'show' => 'table', 'compare' => ['who' => 'everyone', 'filters' => []],
                ]]],
                // The hero clicked: one arrow into the group is one to each card in it
                ['type' => 'group', 'x' => -1023, 'y' => 720, 'width' => 4952, 'height' => 4700, 'content' => ['text' => '', 'fill' => false]],
                ['type' => 'text', 'x' => -983, 'y' => 750, 'width' => 2280, 'height' => 50, 'content' => ['text' => 'What goes wrong on it?', 'size' => 'xl', 'bold' => true]],
                ['type' => 'text', 'x' => -983, 'y' => 805, 'width' => 2280, 'height' => 60, 'content' => ['text' => 'Your own Analytics games on the hero picked above, beside everyone\'s. They follow its game types, but not a season or dates.', 'color' => 'soft']],
                ['type' => 'analytics_deaths_deathless', 'x' => -983, 'y' => 895, 'width' => 792, 'filters' => ['arrow' => ['hero']]],
                ['type' => 'analytics_deaths_first', 'x' => -167, 'y' => 895, 'width' => 792, 'filters' => ['arrow' => ['hero']]],
                ['type' => 'analytics_deaths_ganked', 'x' => 649, 'y' => 895, 'width' => 792, 'filters' => ['arrow' => ['hero']]],
                ['type' => 'analytics_positioning_front_deaths', 'x' => 1465, 'y' => 895, 'width' => 792, 'filters' => ['arrow' => ['hero']]],
                ['type' => 'analytics_positioning_objective_presence', 'x' => 2281, 'y' => 895, 'width' => 792, 'filters' => ['arrow' => ['hero']]],
                ['type' => 'analytics_timelines_participation', 'x' => 3097, 'y' => 895, 'width' => 792, 'filters' => ['arrow' => ['hero']]],
                ['type' => 'player_talents_builds', 'x' => -983, 'y' => 1165, 'width' => 1200, 'filters' => ['arrow' => ['player', 'hero']]],
                ['type' => 'recipe_hp_algorithm', 'x' => 241, 'y' => 1165, 'width' => 1200, 'filters' => ['arrow' => ['hero'], 'recipe' => [
                    'name' => 'Builds That Win', 'steps' => $recipeBuilds(['talent_1', 'talent_4', 'talent_7']), 'min_games' => 50, 'show' => 'builds',
                ]]],
                ['type' => 'recipe_player_compared', 'x' => 1465, 'y' => 1165, 'width' => 1200, 'filters' => ['arrow' => ['player', 'hero'], 'recipe' => [
                    'name' => 'Alone or in a Party',
                    'steps' => [
                        ['do' => 'group', 'by' => ['party_size']],
                        ['do' => 'work_out', 'columns' => ['win_rate']],
                        ['do' => 'sort', 'by' => 'party_size', 'direction' => 'asc'],
                    ],
                    'min_games' => 5, 'show' => 'table', 'compare' => ['who' => 'everyone', 'filters' => []],
                ]]],
                ['type' => 'recipe_player', 'x' => 2689, 'y' => 1165, 'width' => 1200, 'filters' => ['arrow' => ['player', 'hero'], 'recipe' => [
                    'name' => 'Season by Season',
                    'steps' => [
                        ['do' => 'group', 'by' => ['season']],
                        ['do' => 'work_out', 'columns' => ['win_rate']],
                    ],
                    'min_games' => 5, 'show' => 'lines', 'value' => 'win_rate',
                ]]],
                // One row: how long each is depends on the player
                ['type' => 'analytics_deaths_section', 'x' => -983, 'y' => 2065, 'width' => 1200, 'filters' => ['arrow' => ['hero']]],
                ['type' => 'analytics_positioning_section', 'x' => 241, 'y' => 2065, 'width' => 1200, 'filters' => ['arrow' => ['hero']]],
                ['type' => 'analytics_objectives_section', 'x' => 1465, 'y' => 2065, 'width' => 1200, 'filters' => ['arrow' => ['hero']]],
                ['type' => 'analytics_coaching_section', 'x' => 2689, 'y' => 2065, 'width' => 1200, 'filters' => ['arrow' => ['hero']]],
            ],
            // Around the left of the instructions beside them
            'arrows' => [
                [4, 5, 'hero'],
                [4, 6, 'hero', ['left', 'left'], ['path' => 'step', 'bend' => ['x' => -510, 'y' => 0]]], [3, 6, 'group', ['left', 'left'], ['path' => 'step', 'bend' => ['x' => -650, 'y' => 0]]],
            ],
        ],
        'hero_skill_review' => [
            'title' => 'Player Hero Skill Review', 'blueprint' => true, 'page' => 'blueprints', 'panel' => 'Examples',
            'description' => 'Pick a hero and a player: how strong the hero is, then the player on it beside everyone and beside Master players, overall, by map and by level 10 talent. Under them, popular builds beside their own, their MMR and seasons on it, and who it\'s good with and against. For your own account with Analytics, also how you play it.',
            'asks' => ['hero', 'player'],
            'cards' => [
                ['type' => 'text', 'x' => -2513, 'y' => -2330, 'width' => 2280, 'height' => 50, 'content' => ['text' => 'How strong is this hero, how are you on it, and what do the best do differently?', 'size' => 'xl', 'bold' => true]],
                ['type' => 'text', 'x' => -2513, 'y' => -2275, 'width' => 2280, 'height' => 110, 'content' => ['text' => 'Pick a hero, and everything here is about that hero: on the left how they do for everyone, and in the middle how the player you pick does. The game types beside the hero are for everyone\'s numbers, but not the matchups; the player\'s own filters only change the cards in their box, and a season or dates only their own games. Everyone\'s and Master players\' games are from the latest patch. Master is a player\'s overall rank, not their rank on this hero.', 'color' => 'soft']],
                // The hero goes to every card; the game types beside it to everyone's
                ['type' => 'group', 'x' => -2553, 'y' => -2160, 'width' => 5106, 'height' => 9640, 'content' => ['text' => '', 'fill' => false]],
                ['type' => 'block_hero', 'x' => -2513, 'y' => -2150, 'content' => ['hero' => 'Lúcio']],
                ['type' => 'block_game_type', 'x' => -2113, 'y' => -2150, 'content' => ['game_type' => ['qm', 'ud', 'hl', 'tl', 'sl', 'ar']]],
                ['type' => 'global_hero_win_rate', 'x' => -2513, 'y' => -1960, 'width' => 468, 'filters' => ['arrow' => ['heroes']]],
                ['type' => 'global_hero_pick_rate', 'x' => -2021, 'y' => -1960, 'width' => 468, 'filters' => ['arrow' => ['heroes']]],
                ['type' => 'global_hero_ban_rate', 'x' => -2513, 'y' => -1730, 'width' => 468, 'filters' => ['arrow' => ['heroes']]],
                ['type' => 'global_hero_win_rate_change', 'x' => -2021, 'y' => -1730, 'width' => 468, 'filters' => ['arrow' => ['heroes']]],
                ['type' => 'text', 'x' => -2513, 'y' => -1490, 'width' => 960, 'height' => 50, 'content' => ['text' => 'The hero', 'size' => 'xl', 'bold' => true]],
                ['type' => 'recipe_heroes', 'x' => -2513, 'y' => -1430, 'width' => 960, 'filters' => ['arrow' => ['hero'], 'recipe' => [
                    'name' => 'This Hero',
                    'steps' => [
                        ['do' => 'group', 'by' => ['hero']],
                        ['do' => 'work_out', 'columns' => ['win_rate', 'confidence']],
                    ],
                    'min_games' => 10, 'show' => 'number',
                ]]],
                ['type' => 'recipe_heroes', 'x' => -2513, 'y' => -990, 'width' => 960, 'filters' => ['arrow' => ['hero'], 'recipe' => [
                    'name' => 'Level 10 Talents',
                    'steps' => [
                        ['do' => 'group', 'by' => ['talent_10']],
                        ['do' => 'work_out', 'columns' => ['win_rate', 'confidence']],
                        ['do' => 'sort', 'by' => 'games', 'direction' => 'desc'],
                    ],
                    'min_games' => 50, 'show' => 'table',
                ]]],
                ['type' => 'recipe_heroes', 'x' => -2513, 'y' => -490, 'width' => 960, 'filters' => ['arrow' => ['hero'], 'recipe' => [
                    'name' => 'Its Best Maps',
                    'steps' => [
                        ['do' => 'group', 'by' => ['map']],
                        ['do' => 'work_out', 'columns' => ['win_rate', 'confidence']],
                        ['do' => 'sort', 'by' => 'win_rate', 'direction' => 'desc'],
                        ['do' => 'keep', 'how' => 'top', 'count' => 8],
                    ],
                    'min_games' => 50, 'show' => 'table',
                ]]],
                ['type' => 'recipe_heroes', 'x' => -2513, 'y' => 210, 'width' => 960, 'filters' => ['arrow' => ['hero'], 'recipe' => [
                    'name' => 'Does Practice Pay Off?', 'steps' => $winRateBy(['hero_level']), 'min_games' => 50, 'show' => 'lines', 'value' => 'win_rate',
                ]]],
                ['type' => 'recipe_popular', 'x' => -2513, 'y' => 830, 'width' => 960, 'filters' => ['arrow' => ['hero']]],
                // The player in a group of their own, so their filters stay with their cards
                ['type' => 'group', 'x' => -1493, 'y' => -2150, 'width' => 2020, 'height' => 9600, 'content' => ['text' => 'You on this hero', 'fill' => false]],
                ['type' => 'block_player_top', 'x' => -1473, 'y' => -2090, 'width' => 1980, 'content' => ['title' => 'Player Hero Skill Review']],
                ['type' => 'text', 'x' => -1473, 'y' => -1860, 'width' => 966, 'height' => 50, 'content' => ['text' => 'You and everyone', 'size' => 'xl', 'bold' => true]],
                ['type' => 'text', 'x' => -459, 'y' => -1860, 'width' => 966, 'height' => 50, 'content' => ['text' => 'You and the best', 'size' => 'xl', 'bold' => true]],
                ['type' => 'recipe_player_compared', 'x' => -1473, 'y' => -1800, 'width' => 966, 'filters' => ['arrow' => ['player', 'hero'], 'recipe' => [
                    'name' => 'You and Everyone',
                    'steps' => [
                        ['do' => 'group', 'by' => ['hero']],
                        ['do' => 'work_out', 'columns' => ['win_rate']],
                    ],
                    'min_games' => 1, 'show' => 'number', 'compare' => ['who' => 'everyone', 'filters' => []],
                ]]],
                ['type' => 'recipe_player_compared', 'x' => -459, 'y' => -1800, 'width' => 966, 'filters' => ['arrow' => ['player', 'hero'], 'recipe' => [
                    'name' => 'You and Master',
                    'steps' => [
                        ['do' => 'group', 'by' => ['hero']],
                        ['do' => 'work_out', 'columns' => ['win_rate']],
                    ],
                    'min_games' => 1, 'show' => 'number', 'compare' => ['who' => 'everyone', 'filters' => ['league_tier' => [6]]],
                ]]],
                ['type' => 'recipe_player_compared', 'x' => -1473, 'y' => -1360, 'width' => 966, 'filters' => ['arrow' => ['player', 'hero'], 'recipe' => [
                    'name' => 'Your Worst Maps vs Everyone',
                    'steps' => [
                        ['do' => 'group', 'by' => ['map']],
                        ['do' => 'work_out', 'columns' => ['win_rate']],
                        ['do' => 'keep', 'how' => 'at_least', 'column' => 'other_games', 'value' => 20],
                        ['do' => 'sort', 'by' => 'diff_win_rate', 'direction' => 'asc'],
                        ['do' => 'keep', 'how' => 'top', 'count' => 8],
                    ],
                    'min_games' => 5, 'show' => 'table', 'compare' => ['who' => 'everyone', 'filters' => []],
                ]]],
                ['type' => 'recipe_player_compared', 'x' => -459, 'y' => -1360, 'width' => 966, 'filters' => ['arrow' => ['player', 'hero'], 'recipe' => [
                    'name' => 'Your Worst Maps vs Master',
                    'steps' => [
                        ['do' => 'group', 'by' => ['map']],
                        ['do' => 'work_out', 'columns' => ['win_rate']],
                        ['do' => 'keep', 'how' => 'at_least', 'column' => 'other_games', 'value' => 20],
                        ['do' => 'sort', 'by' => 'diff_win_rate', 'direction' => 'asc'],
                        ['do' => 'keep', 'how' => 'top', 'count' => 8],
                    ],
                    'min_games' => 5, 'show' => 'table', 'compare' => ['who' => 'everyone', 'filters' => ['league_tier' => [6]]],
                ]]],
                ['type' => 'recipe_player_compared', 'x' => -1473, 'y' => -520, 'width' => 966, 'filters' => ['arrow' => ['player', 'hero'], 'recipe' => [
                    'name' => 'Level 10 Talents, You and Everyone',
                    'steps' => [
                        ['do' => 'group', 'by' => ['talent_10']],
                        ['do' => 'work_out', 'columns' => ['win_rate']],
                        ['do' => 'sort', 'by' => 'games', 'direction' => 'desc'],
                    ],
                    'min_games' => 5, 'show' => 'table', 'compare' => ['who' => 'everyone', 'filters' => []],
                ]]],
                ['type' => 'recipe_player_compared', 'x' => -459, 'y' => -520, 'width' => 966, 'filters' => ['arrow' => ['player', 'hero'], 'recipe' => [
                    'name' => 'Level 10 Talents, You and Master',
                    'steps' => [
                        ['do' => 'group', 'by' => ['talent_10']],
                        ['do' => 'work_out', 'columns' => ['win_rate']],
                        ['do' => 'sort', 'by' => 'games', 'direction' => 'desc'],
                    ],
                    'min_games' => 5, 'show' => 'table', 'compare' => ['who' => 'everyone', 'filters' => ['league_tier' => [6]]],
                ]]],
                ['type' => 'player_talents_builds', 'x' => -1473, 'y' => 120, 'width' => 1980, 'filters' => ['arrow' => ['player', 'hero']]],
                ['type' => 'player_heroes_mmr_panel', 'x' => -1473, 'y' => 830, 'width' => 966, 'filters' => ['arrow' => ['player', 'hero']]],
                ['type' => 'player_heroes_season_panel', 'x' => -459, 'y' => 830, 'width' => 966, 'filters' => ['arrow' => ['player', 'hero']]],
                ['type' => 'text', 'x' => -1473, 'y' => 1530, 'width' => 1980, 'height' => 50, 'content' => ['text' => 'How do you play it?', 'size' => 'xl', 'bold' => true]],
                ['type' => 'text', 'x' => -1473, 'y' => 1585, 'width' => 1980, 'height' => 70, 'content' => ['text' => 'Your own Analytics games on this hero, beside everyone\'s. They follow the game types picked here, but not a season or dates. Only you can see them, with Patreon, a paid API plan or a trial.', 'color' => 'soft']],
                ['type' => 'analytics_deaths_deathless', 'x' => -1473, 'y' => 1675, 'width' => 644, 'filters' => ['arrow' => ['hero']]],
                ['type' => 'analytics_deaths_first', 'x' => -805, 'y' => 1675, 'width' => 644, 'filters' => ['arrow' => ['hero']]],
                ['type' => 'analytics_deaths_ganked', 'x' => -137, 'y' => 1675, 'width' => 644, 'filters' => ['arrow' => ['hero']]],
                ['type' => 'analytics_positioning_front_deaths', 'x' => -1473, 'y' => 1945, 'width' => 644, 'filters' => ['arrow' => ['hero']]],
                ['type' => 'analytics_positioning_objective_presence', 'x' => -805, 'y' => 1945, 'width' => 644, 'filters' => ['arrow' => ['hero']]],
                ['type' => 'analytics_timelines_participation', 'x' => -137, 'y' => 1945, 'width' => 644, 'filters' => ['arrow' => ['hero']]],
                ['type' => 'analytics_deaths_section', 'x' => -1473, 'y' => 2215, 'width' => 966, 'filters' => ['arrow' => ['hero']]],
                ['type' => 'analytics_positioning_section', 'x' => -459, 'y' => 2215, 'width' => 966, 'filters' => ['arrow' => ['hero']]],
                ['type' => 'analytics_objectives_section', 'x' => -1473, 'y' => 4815, 'width' => 966, 'filters' => ['arrow' => ['hero']]],
                ['type' => 'analytics_coaching_section', 'x' => -459, 'y' => 4815, 'width' => 966, 'filters' => ['arrow' => ['hero']]],
                // Every hero with and against it: as long as the hero list, so a column of its own
                ['type' => 'global_matchups_body', 'x' => 567, 'y' => -2150, 'filters' => ['bare' => true, 'arrow' => ['hero']]],
            ],
            'arrows' => [],
        ],
        'ngs_scouting' => [
            'title' => 'NGS Scouting', 'blueprint' => true, 'page' => 'blueprints', 'panel' => 'Examples',
            'description' => 'A scouting report on the NGS team you play next: what to ban, what they\'ll ban, how they draft, who plays what, their maps beside yours, and how to beat them.',
            'asks' => [],
            'cards' => [
                ['type' => 'text', 'x' => -2023, 'y' => -1300, 'width' => 1966, 'height' => 50, 'content' => ['text' => 'How do you beat the team you play next?', 'size' => 'xl', 'bold' => true]],
                ['type' => 'text', 'x' => -2023, 'y' => -1245, 'width' => 1966, 'height' => 80, 'content' => ['text' => $scoutingWords, 'color' => 'soft']],
                ['type' => 'block_global_top', 'x' => -368, 'y' => -1120, 'width' => 1406, 'content' => ['page' => 'ngs_scouting_report', 'query' => $scoutingTeams]],
                ['type' => 'group', 'x' => -2043, 'y' => -760, 'width' => 2006, 'height' => 2000, 'content' => ['text' => 'Your bans and theirs', 'fill' => false]],
                $scoutingCard('glance', -2023, -700, 1966),
                $scoutingCard('targets', -2023, -160, 971),
                $scoutingCard('bans', -1028, -160, 971),
                $scoutingCard('draft', -2023, 820, 1966),
                ['type' => 'group', 'x' => 37, 'y' => -760, 'width' => 2006, 'height' => 2900, 'content' => ['text' => 'Their players and maps', 'fill' => false]],
                $scoutingCard('players', 57, -700, 1966),
                $scoutingCard('maps', 57, 460, 1966),
                $scoutingCard('beat', 57, 1660, 1966),
                ['type' => 'block_ngs_team', 'x' => -1038, 'y' => -1120],
            ],
            'arrows' => [[2, 3, 'group', ['bottom', 'top']], [2, 8, 'group', ['bottom', 'top']], [12, 2, 'ngs_team', ['right', 'left']]],
        ],
        'rivals' => [
            'title' => 'Who\'s Better?', 'blueprint' => true, 'page' => 'blueprints', 'panel' => 'Examples',
            'description' => 'You or your friend, and at what? Both players side by side: MMR, win rate, KDA and MVP rate, every role and party size, then one hero and one map you pick. Beside them, the heroes and maps each of you beats everyone\'s average on.',
            'asks' => ['player'],
            'cards' => [
                ['type' => 'text', 'x' => -2223, 'y' => -1085, 'width' => 2280, 'height' => 50, 'content' => ['text' => 'Who\'s better, you or your rival, and at what?', 'size' => 'xl', 'bold' => true]],
                ['type' => 'text', 'x' => -2223, 'y' => -1030, 'width' => 2280, 'height' => 110, 'content' => ['text' => 'You are at the top; pick your rival beside you. Each card has a row for each of you. Pick a hero and a map to settle those too. On the right, the heroes and maps you do best on against everyone, then your rival\'s; until you pick one, both columns are yours. Game types, seasons and dates picked at the top are for both of you.', 'color' => 'soft']],
                // Its players, hero, map, game types, season and dates go to every card in the group, a row for each player
                ['type' => 'group', 'x' => -2263, 'y' => -755, 'width' => 3006, 'height' => 1840, 'content' => ['text' => '', 'fill' => false]],
                ['type' => 'block_player_top', 'x' => -2223, 'y' => -745, 'content' => ['title' => 'Who\'s Better?']],
                ['type' => 'block_player', 'x' => -217, 'y' => -745, 'fill' => false],
                ['type' => 'player_mmr_current', 'x' => -2223, 'y' => -465, 'width' => 442, 'filters' => ['arrow' => ['players', 'game_type'], 'show_options' => true]],
                ['type' => 'profile_win_rate', 'x' => -1742, 'y' => -465, 'width' => 442, 'filters' => ['arrow' => ['players']]],
                ['type' => 'profile_kda', 'x' => -1261, 'y' => -465, 'width' => 442, 'filters' => ['arrow' => ['players']]],
                ['type' => 'profile_mvp_rate', 'x' => -780, 'y' => -465, 'width' => 442, 'filters' => ['arrow' => ['players']]],
                ['type' => 'profile_first_to_ten', 'x' => -299, 'y' => -465, 'width' => 442, 'filters' => ['arrow' => ['players']]],
                ['type' => 'profile_tank_win_rate', 'x' => -2223, 'y' => -195, 'width' => 442, 'filters' => ['arrow' => ['players']]],
                ['type' => 'profile_bruiser_win_rate', 'x' => -1742, 'y' => -195, 'width' => 442, 'filters' => ['arrow' => ['players']]],
                ['type' => 'profile_healer_win_rate', 'x' => -1261, 'y' => -195, 'width' => 442, 'filters' => ['arrow' => ['players']]],
                ['type' => 'profile_melee_assassin_win_rate', 'x' => -780, 'y' => -195, 'width' => 442, 'filters' => ['arrow' => ['players']]],
                ['type' => 'profile_ranged_assassin_win_rate', 'x' => -299, 'y' => -195, 'width' => 442, 'filters' => ['arrow' => ['players']]],
                ['type' => 'profile_solo_win_rate', 'x' => -2223, 'y' => 75, 'width' => 442, 'filters' => ['arrow' => ['players']]],
                ['type' => 'profile_duo_win_rate', 'x' => -1742, 'y' => 75, 'width' => 442, 'filters' => ['arrow' => ['players']]],
                ['type' => 'profile_three_stack_win_rate', 'x' => -1261, 'y' => 75, 'width' => 442, 'filters' => ['arrow' => ['players']]],
                ['type' => 'profile_four_stack_win_rate', 'x' => -780, 'y' => 75, 'width' => 442, 'filters' => ['arrow' => ['players']]],
                ['type' => 'profile_five_stack_win_rate', 'x' => -299, 'y' => 75, 'width' => 442, 'filters' => ['arrow' => ['players']]],
                ['type' => 'block_hero', 'x' => -2223, 'y' => 345, 'content' => ['hero' => 'Lúcio']],
                ['type' => 'player_heroes_win_rate', 'x' => -1823, 'y' => 345, 'width' => 463, 'filters' => ['arrow' => ['players', 'heroes']]],
                ['type' => 'player_heroes_games_played', 'x' => -1322, 'y' => 345, 'width' => 463, 'filters' => ['arrow' => ['players', 'heroes']]],
                ['type' => 'player_heroes_kda', 'x' => -821, 'y' => 345, 'width' => 463, 'filters' => ['arrow' => ['players', 'heroes']]],
                ['type' => 'player_heroes_avg_time_spent_dead', 'x' => -320, 'y' => 345, 'width' => 463, 'filters' => ['arrow' => ['players', 'heroes']]],
                ['type' => 'block_map', 'x' => -2223, 'y' => 675, 'content' => ['maps' => ['Infernal Shrines']]],
                ['type' => 'player_maps_win_rate', 'x' => -1823, 'y' => 675, 'width' => 463, 'filters' => ['arrow' => ['players', 'maps']]],
                ['type' => 'player_maps_games_played', 'x' => -1322, 'y' => 675, 'width' => 463, 'filters' => ['arrow' => ['players', 'maps']]],
                ['type' => 'player_maps_kda', 'x' => -821, 'y' => 675, 'width' => 463, 'filters' => ['arrow' => ['players', 'maps']]],
                ['type' => 'player_maps_avg_time_spent_dead', 'x' => -320, 'y' => 675, 'width' => 463, 'filters' => ['arrow' => ['players', 'maps']]],
                // Outside that group, whose hero and map would narrow them: yours, then your rival's
                ['type' => 'group', 'x' => 843, 'y' => -755, 'width' => 940, 'height' => 1840, 'content' => ['text' => '', 'fill' => false]],
                ['type' => 'recipe_player_compared', 'x' => 883, 'y' => -745, 'width' => 860, 'filters' => ['arrow' => ['player'], 'recipe' => $bestHeroes]],
                ['type' => 'recipe_player_compared', 'x' => 883, 'y' => 175, 'width' => 860, 'filters' => ['arrow' => ['player'], 'recipe' => $bestMaps]],
                ['type' => 'group', 'x' => 1883, 'y' => -755, 'width' => 940, 'height' => 1840, 'content' => ['text' => '', 'fill' => false]],
                ['type' => 'recipe_player_compared', 'x' => 1923, 'y' => -745, 'width' => 860, 'filters' => ['arrow' => ['player'], 'recipe' => $bestHeroes]],
                ['type' => 'recipe_player_compared', 'x' => 1923, 'y' => 175, 'width' => 860, 'filters' => ['arrow' => ['player'], 'recipe' => $bestMaps]],
                // Who they play with the most, to drag onto the picker
                ['type' => 'block_friends', 'x' => 183, 'y' => -745],
            ],
            // Above the cards. The rival's own arrow comes after everything from the top, so it's their player
            'arrows' => [
                // A friend clicked is picked
                [36, 4, 'player', ['top', 'top'], ['path' => 'step', 'bend' => ['x' => 0, 'y' => -30]]],
                [3, 30, 'group', ['top', 'top'], ['path' => 'step', 'bend' => ['x' => 0, 'y' => -60]]],
                [3, 33, 'group', ['top', 'top'], ['path' => 'step', 'bend' => ['x' => 0, 'y' => -60]]],
                [4, 33, 'player', ['top', 'top'], ['path' => 'step', 'bend' => ['x' => 0, 'y' => -110]]],
            ],
        ],
        'friend_tracker' => [
            'title' => 'Friend Tracker', 'blueprint' => true, 'page' => 'blueprints', 'panel' => 'Examples',
            'description' => 'Keep track of the people you play with. Click one of your matches to see who was in it, drag them onto your private list, and upvote or downvote them each time you meet. Nobody else sees your list.',
            'asks' => ['player'],
            'cards' => [
                ['type' => 'text', 'x' => -1524, 'y' => -1030, 'width' => 2280, 'height' => 50, 'content' => ['text' => 'Who do you want to play with again?', 'size' => 'xl', 'bold' => true]],
                ['type' => 'text', 'x' => -1524, 'y' => -975, 'width' => 2280, 'height' => 110, 'content' => ['text' => 'Click a match to see everyone in it, starting with your latest. Drag a player onto Tracked Players, then vote on them each time you play together. The list is kept with your account: nobody else sees it, even on a board you share.', 'size' => 'md', 'color' => 'gray', 'align' => 'left']],
                // Its player, game types, season and dates go to the matches
                ['type' => 'group', 'x' => -1564, 'y' => -800, 'width' => 3128, 'height' => 1830, 'content' => ['text' => '', 'fill' => false]],
                ['type' => 'block_player_top', 'x' => -1524, 'y' => -790, 'content' => ['title' => 'Friend Tracker']],
                ['type' => 'player_match_history_page', 'x' => -1524, 'y' => -560, 'width' => 1640, 'filters' => $onPage],
                ['type' => 'block_match_players', 'x' => 140, 'y' => -560],
                ['type' => 'block_tracked', 'x' => 804, 'y' => -560],
            ],
            'arrows' => [],
        ],
        'duo' => [
            'title' => 'What Should We Play Together?', 'blueprint' => true, 'page' => 'blueprints', 'panel' => 'Examples',
            'description' => 'You and one friend: how much more you win on the same team than apart, on which heroes and maps, in which party sizes, and season by season. Click one of your heroes and one of theirs to see how the two do together for everyone.',
            'asks' => ['player'],
            'cards' => [
                ['type' => 'text', 'x' => -1663, 'y' => -1540, 'width' => 2280, 'height' => 50, 'content' => ['text' => 'What should the two of you play?', 'size' => 'xl', 'bold' => true]],
                ['type' => 'text', 'x' => -1663, 'y' => -1485, 'width' => 2280, 'height' => 110, 'content' => ['text' => 'You are at the top; pick your friend beside you. Games together are the ones on the same team, in a party or not. Other games are yours without them. Click a map to see your heroes on it with them. Click one of your heroes, then one of theirs, to see how often the pair wins in everyone\'s games.', 'color' => 'soft']],
                // Its player, game types, season and dates go to every card in it but those in the group inside
                ['type' => 'group', 'x' => -1703, 'y' => -1270, 'width' => 3966, 'height' => 2810, 'content' => ['text' => '', 'fill' => false]],
                ['type' => 'block_player_top', 'x' => -1663, 'y' => -1260, 'content' => ['title' => 'What Should We Play Together?']],
                ['type' => 'block_player', 'x' => 343, 'y' => -1260, 'fill' => false],
                // The other way round: their games, with you
                ['type' => 'recipe_player', 'x' => 803, 'y' => -1260, 'width' => 860, 'filters' => ['arrow' => ['player', 'friend'], 'recipe' => $together('Their Best Heroes With You', 'hero')]],
                // Your hero, and a row for theirs
                ['type' => 'global_matchups_ally', 'x' => 803, 'y' => -140, 'width' => 860, 'filters' => ['arrow' => ['hero']]],
                // Your games with them: the top and the picker, each by one arrow
                ['type' => 'group', 'x' => -1663, 'y' => -960, 'width' => 2366, 'height' => 2480, 'content' => ['text' => '', 'fill' => false]],
                ['type' => 'recipe_player', 'x' => -1623, 'y' => -940, 'width' => 1113, 'filters' => ['arrow' => ['player', 'friend'], 'recipe' => $together('Together and Apart', null, ['show' => 'number', 'min_games' => 1])]],
                ['type' => 'recipe_player', 'x' => -1623, 'y' => -440, 'width' => 1113, 'filters' => ['arrow' => ['player', 'friend'], 'recipe' => $together('Your Maps Together', 'map')]],
                ['type' => 'recipe_player', 'x' => -1623, 'y' => 630, 'width' => 1113, 'filters' => ['arrow' => ['player', 'friend', 'game_map'], 'recipe' => ['name' => 'Your Heroes on This Map Together', 'min_games' => 1, 'compare' => null] + $together('', 'hero')]],
                ['type' => 'recipe_player', 'x' => -470, 'y' => -940, 'width' => 1133, 'filters' => ['arrow' => ['player', 'friend'], 'recipe' => $together('Your Best Heroes With Them', 'hero')]],
                ['type' => 'recipe_player', 'x' => -470, 'y' => 120, 'width' => 1133, 'filters' => ['arrow' => ['player', 'friend'], 'recipe' => $together('By Party Size', 'party_size')]],
                ['type' => 'recipe_player', 'x' => -470, 'y' => 930, 'width' => 1133, 'filters' => ['arrow' => ['player', 'friend'], 'recipe' => $together('Season by Season', 'season', ['show' => 'lines', 'value' => 'win_rate'])]],
                // Who they play with the most, to drag onto the picker
                ['type' => 'block_friends', 'x' => 1703, 'y' => -1260],
            ],
            'arrows' => [
                // A friend clicked is picked
                [14, 4, 'player', ['top', 'top'], ['path' => 'step', 'bend' => ['x' => 0, 'y' => -100]]],
                [3, 7, 'group', ['bottom', 'top']], [4, 7, 'friend', ['bottom', 'top']],
                [4, 5, 'player'], [3, 5, 'friend', ['top', 'top'], ['path' => 'step', 'bend' => ['x' => 0, 'y' => -60]]],
                [9, 10, 'map', ['bottom', 'top']],
                [11, 6, 'hero', ['right', 'left']], [5, 6, 'compare', ['bottom', 'top']],
            ],
        ],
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
                ['type' => 'player_talents_builds', 'x' => -460, 'y' => 1100],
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
        'profile_page' => [
            'title' => 'Profile Page', 'blueprint' => true, 'page' => 'blueprints', 'panel' => 'Site Pages',
            'description' => 'A player\'s profile page as the site has it, in a group: pick a player and filters at its top and every card in it follows.',
            'asks' => ['player'],
            'cards' => [
                // Placed as the page is in a window 2560 wide (a 4K screen at 150%)
                ['type' => 'background', 'x' => -1280, 'y' => -1553, 'width' => 2560, 'height' => 3275],
                ['type' => 'block_nav', 'x' => -1280, 'y' => -1553],
                // Everything of the player's; other player pages can go in it too
                ['type' => 'group', 'x' => -1000, 'y' => -1475, 'width' => 2000, 'height' => 3189, 'content' => ['text' => '', 'fill' => false]],
                ['type' => 'block_player_top', 'x' => -983, 'y' => -1479],
                ['type' => 'background', 'x' => -950, 'y' => -1289, 'width' => 1901, 'height' => 1008, 'content' => ['look' => 'panel']],
                ['type' => 'profile_overview_panel', 'x' => -926, 'y' => -1264, 'width' => 762, 'height' => 959, 'filters' => $onPage],
                ['type' => 'profile_roles_panel', 'x' => -139, 'y' => -1264, 'width' => 520, 'height' => 461, 'filters' => $onPage],
                ['type' => 'profile_party_panel', 'x' => 405, 'y' => -1264, 'width' => 520, 'height' => 461, 'filters' => $onPage],
                ['type' => 'profile_mmr_panel', 'x' => -139, 'y' => -778, 'width' => 1065, 'height' => 473, 'filters' => $onPage],
                ['type' => 'background', 'x' => -950, 'y' => -248, 'width' => 938, 'height' => 679, 'content' => ['look' => 'panel']],
                ['type' => 'profile_sl_rank_panel', 'x' => -926, 'y' => -223, 'width' => 889, 'height' => 630, 'filters' => $onPage],
                ['type' => 'background', 'x' => 12, 'y' => -248, 'width' => 938, 'height' => 679, 'content' => ['look' => 'panel']],
                ['type' => 'profile_weekday_panel', 'x' => 37, 'y' => -223, 'width' => 889, 'height' => 630, 'filters' => $onPage],
                ['type' => 'profile_matches_panel', 'x' => -950, 'y' => 464, 'width' => 1901, 'filters' => $onPage],
            ],
            // The group passes on the player and filters
            'arrows' => [],
        ],
        'profile_workflow' => [
            'title' => 'Profile Page Workflow', 'blueprint' => true, 'page' => 'blueprints', 'panel' => 'Site Pages',
            'description' => 'The profile page as a workflow: pick a player and filters once, and arrows pass them to every card.',
            'asks' => ['player'],
            'cards' => [
                // The picker over one row of cards, so no arrow runs behind one and its top is level with the other pages'
                ['type' => 'block_player_top', 'x' => -983, 'y' => -820],
                ['type' => 'note', 'x' => -1300, 'y' => -840, 'content' => ['text' => 'Pick a player and filters here. The arrows pass them to every card.', 'size' => 'sm']],
                ['type' => 'profile_overview_panel', 'x' => -3633, 'y' => -460, 'width' => 762, 'height' => 959, 'filters' => $onPage],
                ['type' => 'profile_mmr_panel', 'x' => -2751, 'y' => -460, 'width' => 1065, 'height' => 473, 'filters' => $onPage],
                ['type' => 'profile_roles_panel', 'x' => -1566, 'y' => -460, 'width' => 520, 'height' => 461, 'filters' => $onPage],
                ['type' => 'profile_matches_panel', 'x' => -926, 'y' => -460, 'width' => 1901, 'filters' => $onPage],
                ['type' => 'profile_party_panel', 'x' => 1095, 'y' => -460, 'width' => 520, 'height' => 461, 'filters' => $onPage],
                ['type' => 'profile_sl_rank_panel', 'x' => 1735, 'y' => -460, 'width' => 889, 'height' => 630, 'filters' => $onPage],
                ['type' => 'profile_weekday_panel', 'x' => 2744, 'y' => -460, 'width' => 889, 'height' => 630, 'filters' => $onPage],
                // The page they make up, behind them; last, as the arrows go by the cards' order
                ['type' => 'background', 'x' => -3693, 'y' => -880, 'width' => 7386, 'height' => 1760],
            ],
            'arrows' => array_map(fn ($to) => [0, $to, 'group', ['bottom', 'top'], ['color' => 'teal', 'width' => 'lg']], range(2, 8)),
        ],
        // player_heroes_page, player_heroes_workflow and so on
        ...array_merge(...array_map(fn ($item, $page) => [
            "{$page}_page" => $playerPage($page, ...$item),
            "{$page}_workflow" => $playerFlow($page, ...[...array_slice($item, 0, 3), $item[3] + 60]),
        ], $playerPageList, array_keys($playerPageList))),
        // global_hero_stats_page, global_hero_stats_workflow and so on
        ...array_merge(...array_map(fn ($item, $page) => [
            "{$page}_page" => $globalPage($page, ...$item),
            "{$page}_workflow" => $globalFlow($page, ...[...array_slice($item, 0, 2), $item[2] + 190]),
        ], $globalPageList, array_keys($globalPageList))),
        'analytics_workflow' => $sectionsFlow('analytics', 'Analytics', 'Every Analytics section side by side. Arrows pass the filters, and the match picked, from its top to each one.',
            ['deaths', 'map', 'positioning', 'objectives', 'timelines', 'activity', 'sessions', 'coaching', 'stacks', 'games'], 6900, 1080),
        // esports_ngs_page, esports_ngs_workflow and so on
        ...array_merge(...array_map(fn ($item, $page) => [
            "{$page}_page" => $globalPage($page, $item[0], $item[1], $item[2], $item[4] ?? false),
            "{$page}_workflow" => empty($esportsPages[$page]['sections']) ? $globalFlow($page, $item[0], $item[1], $item[3], $item[4] ?? false)
                : $sectionsFlow($page, $item[0], $item[1].' Every section side by side; arrows pass them the filters.', $esportsPages[$page]['sections'], $item[3]),
        ], $esportsPageList, array_keys($esportsPageList))),
        // drafter_page, drafter_workflow and so on
        ...array_merge(...array_map(fn ($item, $page) => [
            "{$page}_page" => $globalPage($page, $item[0], $item[1], $item[2], $item[4] ?? false),
            "{$page}_workflow" => $globalFlow($page, $item[0], $item[1], $item[3], $item[4] ?? false),
        ], $toolPageList, array_keys($toolPageList))),
        'drafter_workflow' => $drafterFlow(2000),
        'heroes_index_page' => $globalPage('heroes_index', 'Heroes', 'Every hero by role, to open their page.', 1293),
        'heroes_index_workflow' => $globalFlow('heroes_index', 'Heroes', 'Every hero by role, to open their page.', 1483),
        'hero_page' => $globalPage('hero', 'Hero', 'A hero\'s abilities, talents, stats and lore.', 1800),
        'hero_workflow' => $heroFlow(2100),
        // Single Match has no top of its own: its card takes the player, and is as wide as the page, for the map's art
        'single_match_page' => [
            'title' => 'Single Match Page', 'blueprint' => true, 'page' => 'blueprints', 'panel' => 'Site Pages',
            'description' => 'A player\'s latest match, with every player\'s numbers. In a bigger group it takes the player from there.',
            'asks' => ['player'],
            'cards' => [
                ['type' => 'background', 'x' => -1280, 'y' => -2475, 'width' => 2560, 'height' => 4950],
                ['type' => 'single_match_page', 'x' => -1280, 'y' => -2401, 'width' => 2560, 'filters' => $onPage],
                ['type' => 'block_nav', 'x' => -1280, 'y' => -2475],
            ],
            'arrows' => [],
        ],
        'single_match_workflow' => [
            'title' => 'Single Match Page Workflow', 'blueprint' => true, 'page' => 'blueprints', 'panel' => 'Site Pages',
            'description' => 'A player\'s latest match. An arrow into it passes the player.',
            'asks' => ['player'],
            'cards' => [
                ['type' => 'single_match_page', 'x' => -983, 'y' => -2445, 'width' => 1966, 'filters' => $onPage],
                ['type' => 'background', 'x' => -1040, 'y' => -2505, 'width' => 2080, 'height' => 5010],
            ],
            'arrows' => [],
        ],
        // End of Single Match
        'home_page' => [
            'title' => 'Home Page', 'blueprint' => true, 'page' => 'blueprints', 'panel' => 'Site Pages',
            'description' => 'The home page: the title, replays uploaded and a card for each part of the site.',
            'asks' => [],
            'cards' => [
                // Placed as the home page is in a window 2560 wide (a 4K screen at 150%)
                ['type' => 'background', 'x' => -1280, 'y' => -683, 'width' => 2560, 'height' => 1293],
                ['type' => 'background', 'x' => -1280, 'y' => 512, 'width' => 2560, 'height' => 98, 'content' => ['look' => 'strip']],
                ['type' => 'block_nav', 'x' => -1280, 'y' => -683],
                ['type' => 'block_title', 'x' => -541, 'y' => -436],
                ['type' => 'block_ticker', 'x' => -250, 'y' => -265],
                ['type' => 'block_feature', 'x' => -950, 'y' => 60, 'content' => [
                    'icon' => 'address-card', 'title' => 'Player Profiles',
                    'body' => 'See all player stats in one place.  See data for individual maps or heroes played, match history, real in-game Storm League rank and comparisons all from within a streamlined profile.',
                    'buttons' => [],
                ]],
                // Its Find Player button, which turns into the search
                ['type' => 'block_search', 'x' => -950, 'y' => 375, 'height' => 49, 'content' => ['button' => true]],
                ['type' => 'block_feature', 'x' => -561, 'y' => 60, 'content' => [
                    'icon' => 'chart-line', 'title' => 'Player Analytics',
                    'body' => 'Deep analysis of your season replays: where and how you die, time spent, performance ahead or behind, habit coaching, and a replay viewer for every game. Alpha: try it free, then keep it with Patreon or any paid API plan.',
                    'buttons' => [['text' => 'Open Analytics', 'href' => '/Analytics']],
                ]],
                ['type' => 'block_feature', 'x' => -173, 'y' => 60, 'content' => [
                    'icon' => 'globe', 'title' => 'Global Stats',
                    'body' => 'Variety of Heroes of the Storm stats, including global stats for heroes, talent stats, overall stats, builds, compositions, draft, matchups, and more.',
                    'buttons' => [['text' => 'Hero Stats', 'href' => '/Global/Hero'], ['text' => 'Talent Stats', 'href' => '/Global/Talents']],
                ]],
                ['type' => 'block_feature', 'x' => 216, 'y' => 60, 'content' => [
                    'icon' => 'grip', 'title' => 'Drafter',
                    'body' => 'Get ban and pick suggestions at every step of a Storm League draft, based on how often heroes are taken at that point, their win rates and bans, and the team compositions they fit into.',
                    'buttons' => [['text' => 'Drafter', 'href' => '/Drafter']],
                ]],
                ['type' => 'block_feature', 'x' => 605, 'y' => 60, 'content' => [
                    'icon' => 'list-ol', 'title' => 'Leaderboards',
                    'body' => 'View leaderboards based on Player, Hero, or Role using Heroes Profile Rating, real in-game Storm League ranks, and the Match Prediction game. Get talent builds, and navigate directly to player\'s profiles.',
                    'buttons' => [['text' => 'View Leaderboards', 'href' => '/Global/Leaderboard']],
                ]],
                ['type' => 'text', 'x' => -954, 'y' => 520, 'width' => 1910, 'height' => 42, 'content' => [
                    'text' => 'Heroes Profile uses data from the Heroes Profile API, a Heroes of the Storm replay database built from user-uploaded replays. So far, Heroes Profile has pulled {Total replays} replays into its dataset, up to and including patch {Latest patch} and games played through {Latest game}.',
                    'values' => [['name' => 'Total replays', 'site' => 'replays'], ['name' => 'Latest patch', 'site' => 'patch'], ['name' => 'Latest game', 'site' => 'last_game']],
                    'color' => 'white', 'size' => 'sm',
                ]],
                ['type' => 'text', 'x' => -954, 'y' => 564, 'width' => 1910, 'height' => 26, 'content' => [
                    'text' => 'For more information on the Heroes Profile API, visit https://www.heroesprofile.com/Api', 'color' => 'white', 'size' => 'sm',
                ]],
            ],
            'arrows' => [],
        ],
        'home_workflow' => [
            'title' => 'Home Page Workflow', 'blueprint' => true, 'page' => 'blueprints', 'panel' => 'Site Pages',
            'description' => 'The home page: the title, replays uploaded and a card for each part of the site, for a board of workflow pages.',
            'asks' => [],
            'cards' => [
                ['type' => 'block_title', 'x' => -541, 'y' => -503],
                ['type' => 'block_ticker', 'x' => -250, 'y' => -293],
                ['type' => 'block_feature', 'x' => -1053, 'y' => 17, 'content' => [
                    'icon' => 'address-card', 'title' => 'Player Profiles',
                    'body' => 'See all player stats in one place.  See data for individual maps or heroes played, match history, real in-game Storm League rank and comparisons all from within a streamlined profile.',
                    'buttons' => [],
                ]],
                ['type' => 'block_feature', 'x' => -613, 'y' => 17, 'content' => [
                    'icon' => 'chart-line', 'title' => 'Player Analytics',
                    'body' => 'Deep analysis of your season replays: where and how you die, time spent, performance ahead or behind, habit coaching, and a replay viewer for every game. Alpha: try it free, then keep it with Patreon or any paid API plan.',
                    'buttons' => [['text' => 'Open Analytics', 'href' => '/Analytics']],
                ]],
                ['type' => 'block_feature', 'x' => -173, 'y' => 17, 'content' => [
                    'icon' => 'globe', 'title' => 'Global Stats',
                    'body' => 'Variety of Heroes of the Storm stats, including global stats for heroes, talent stats, overall stats, builds, compositions, draft, matchups, and more.',
                    'buttons' => [['text' => 'Hero Stats', 'href' => '/Global/Hero'], ['text' => 'Talent Stats', 'href' => '/Global/Talents']],
                ]],
                ['type' => 'block_feature', 'x' => 267, 'y' => 17, 'content' => [
                    'icon' => 'grip', 'title' => 'Drafter',
                    'body' => 'Get ban and pick suggestions at every step of a Storm League draft, based on how often heroes are taken at that point, their win rates and bans, and the team compositions they fit into.',
                    'buttons' => [['text' => 'Drafter', 'href' => '/Drafter']],
                ]],
                ['type' => 'block_feature', 'x' => 707, 'y' => 17, 'content' => [
                    'icon' => 'list-ol', 'title' => 'Leaderboards',
                    'body' => 'View leaderboards based on Player, Hero, or Role using Heroes Profile Rating, real in-game Storm League ranks, and the Match Prediction game. Get talent builds, and navigate directly to player\'s profiles.',
                    'buttons' => [['text' => 'View Leaderboards', 'href' => '/Global/Leaderboard']],
                ]],
                ['type' => 'block_search', 'x' => -1053, 'y' => 332, 'height' => 49, 'content' => ['button' => true]],
                ['type' => 'text', 'x' => -954, 'y' => 507, 'width' => 1910, 'height' => 42, 'content' => [
                    'text' => 'Heroes Profile uses data from the Heroes Profile API, a Heroes of the Storm replay database built from user-uploaded replays. So far, Heroes Profile has pulled {Total replays} replays into its dataset, up to and including patch {Latest patch} and games played through {Latest game}.',
                    'values' => [['name' => 'Total replays', 'site' => 'replays'], ['name' => 'Latest patch', 'site' => 'patch'], ['name' => 'Latest game', 'site' => 'last_game']],
                    'color' => 'white', 'size' => 'sm',
                ]],
                ['type' => 'background', 'x' => -1113, 'y' => -593, 'width' => 2226, 'height' => 1186],
            ],
            // Nothing here has a pick to pass on
            'arrows' => [],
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

    // The site's own values a note's text can hold; the rest come from recipe cards on the board
    'note_values' => ['replays' => 'Total replays', 'patch' => 'Latest patch', 'last_game' => 'Latest game'],

    // A feature card's icons (fa-*)
    'feature_icons' => ['address-card', 'chart-line', 'globe', 'grip', 'list-ol', 'users', 'user', 'star', 'map', 'house', 'location-dot', 'question'],

    // Text sizes in canvas px
    'text_sizes' => ['sm' => 14, 'md' => 18, 'lg' => 24, 'xl' => 32],

    'shapes' => ['rect', 'circle', 'diamond'],

    // A background's looks: the page's blue glow, a panel, or the strip under a page
    'backgrounds' => ['page' => 'Page', 'panel' => 'Panel', 'strip' => 'Strip'],

    // Arrows: path, line width in canvas px, and the look a new one starts with
    'arrows' => [
        'paths' => ['bezier', 'straight', 'step'],
        'widths' => ['sm' => 1.5, 'md' => 2.5, 'lg' => 4],
        'heads' => ['none', 'end', 'both'],
        'style' => ['path' => 'bezier', 'color' => 'white', 'width' => 'md', 'dashed' => false, 'heads' => 'end', 'dot' => false],
    ],

    'items' => [
        'note' => [
            'title' => 'Sticky note', 'page' => 'site_blocks', 'panel' => 'Board Items',
            'width' => 200,
            'height' => 200,
            'content' => ['text' => '', 'color' => 'lyellow', 'size' => 'md', 'bold' => false, 'italic' => false, 'align' => 'left'],
        ],
        'text' => [
            'title' => 'Text', 'page' => 'site_blocks', 'panel' => 'Board Items',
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
            'content' => ['text' => 'Group', 'fill' => true, 'color' => 'teal', 'size' => 'md', 'bold' => true, 'italic' => false, 'align' => 'left'],
        ],
        // Always behind the cards, and takes the ones on it along
        'background' => [
            'title' => 'Background', 'page' => 'site_blocks', 'panel' => 'Layout',
            'description' => 'The site\'s background to lay a page out on. Pick cards first to put it behind them.',
            'width' => 1200,
            'height' => 700,
            'content' => ['look' => 'page'],
        ],
        // Keeps the gap between the cards linked to its top and its bottom (utils/spacers.js); only seen in Customize
        'spacer' => [
            'title' => 'Spacer', 'page' => 'site_blocks', 'panel' => 'Layout',
            'description' => 'Keeps the gap between cards the same when they grow or shrink. Link the cards above to its top and the ones below to its bottom: they and everything under them move together.',
            'width' => 400,
            'height' => 40,
            'content' => [],
        ],
        'shape' => [
            'title' => 'Shape', 'page' => 'site_blocks', 'panel' => 'Board Items',
            'width' => 200,
            'height' => 140,
            'content' => ['text' => '', 'color' => 'teal', 'size' => 'md', 'bold' => false, 'italic' => false, 'align' => 'center', 'shape' => 'rect'],
        ],
        'pin' => [
            'title' => 'Pin', 'page' => 'site_blocks', 'panel' => 'Board Items',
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
        // The home page's pieces
        'block_nav' => [
            'title' => 'Site Nav', 'block' => true, 'page' => 'site_blocks', 'panel' => 'Layout', 'width' => 2560, 'height' => null,
            'content' => [],
        ],
        'block_title' => [
            'title' => 'Heroes Profile Title', 'block' => true, 'page' => 'site_blocks', 'panel' => 'Home Page', 'width' => 1082, 'height' => null,
            'content' => [],
        ],
        'block_ticker' => [
            'title' => 'Replays Uploaded', 'block' => true, 'page' => 'site_blocks', 'panel' => 'Home Page', 'width' => 500, 'height' => null,
            'content' => [],
        ],
        'block_search' => [
            'title' => 'Player Search', 'block' => true, 'page' => 'site_blocks', 'panel' => 'Home Page', 'width' => 345, 'height' => null,
            'content' => ['button' => false],
        ],
        'block_feature' => [
            // All one height, so a row of them has its buttons level
            'title' => 'Feature Card', 'block' => true, 'page' => 'site_blocks', 'panel' => 'Home Page', 'width' => 345, 'height' => 364,
            'content' => ['icon' => 'globe', 'title' => 'Title', 'body' => 'Text', 'buttons' => [['text' => 'Button', 'href' => '']]],
        ],
        // The player pages' top: a player and their filters, all passed on by one arrow
        'block_player_top' => [
            'title' => 'Player Page Top', 'block' => true, 'page' => 'site_blocks', 'panel' => 'Player Pages', 'width' => 1966, 'height' => null,
            'outputs' => ['player', 'game_type', 'season', 'dates', 'page_filters'],
            // From another top, for a page of its own. Game types from one picker
            'takes' => ['player', 'game_type'],
            // No game type: the ones the player pages start on
            // page: which player page it's the top of (player_pages), none for the profile; more: that page's other filters
            'content' => ['title' => 'Profile Data', 'player' => null, 'game_type' => null, 'season' => [], 'start_date' => null, 'end_date' => null, 'page' => null, 'more' => []],
        ],
        // The same for the global pages
        'block_global_top' => [
            'title' => 'Global Page Top', 'block' => true, 'page' => 'site_blocks', 'panel' => 'Global Pages', 'width' => 1966, 'height' => null,
            'outputs' => ['hero', 'timeframe', 'game_type', 'page_filters'],
            // page: which one (global_pages); query: its filters, as the page's URL has them
            'content' => ['page' => 'global_hero_stats', 'query' => '', 'hero' => null, 'ally_enemy' => null],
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
        // Picks nothing of its own: the team is in the report's top, which then leaves it out of its filters
        'block_ngs_team' => [
            'title' => 'NGS Team Picker', 'block' => true, 'page' => 'workflow_pickers', 'panel' => 'Pickers', 'width' => 520, 'height' => null,
            'description' => 'The team an NGS Scouting Report is about. Draw an arrow from it to the top of the report, or put it in a group with one.',
            'outputs' => ['ngs_team'], 'content' => [],
        ],
        'block_timeframe' => [
            'title' => 'Timeframe Picker', 'block' => true, 'page' => 'workflow_pickers', 'panel' => 'Pickers', 'width' => 360, 'height' => null,
            'outputs' => ['timeframe'], 'content' => ['timeframe' => [], 'timeframe_type' => null],
        ],
        'block_game_type' => [
            'title' => 'Game Type Picker', 'block' => true, 'page' => 'workflow_pickers', 'panel' => 'Pickers', 'width' => 360, 'height' => null,
            'outputs' => ['game_type'], 'content' => ['game_type' => ['sl']],
        ],
        // Its game types also start a page top's filter, by an arrow or in the same group, until some are picked there
        'block_old_league' => [
            'title' => 'Starting League', 'block' => true, 'page' => 'workflow_pickers', 'panel' => 'Pickers', 'width' => 520, 'height' => null,
            'description' => 'Which league a player\'s Storm League MMR started from: Hero League or Team League, whichever they played more. Passes it on as a game type, with Storm League or alone.',
            'outputs' => ['game_type'], 'takes' => ['player'], 'content' => ['storm' => true],
        ],
        // A row dragged onto a Player Picker or page top is picked there. friend: the one clicked, for its arrows
        'block_friends' => [
            'title' => 'Friends', 'block' => true, 'page' => 'workflow_pickers', 'panel' => 'Pickers', 'width' => 520, 'height' => null,
            'description' => 'The 50 players someone has been on a team with the most, with their games and win rate together. Drag one onto a Player Picker to pick them there, or click one to pass them on.',
            'outputs' => ['player'], 'takes' => ['player'], 'content' => ['friend' => null],
        ],
        // replay_id: the match typed in or clicked in a Match History card, none for the player's latest
        'block_match_players' => [
            'title' => 'Match Players', 'block' => true, 'page' => 'workflow_pickers', 'panel' => 'Keep Track of Players', 'width' => 640, 'height' => null,
            'description' => 'Everyone in a match: a player\'s latest, one by its replay ID, or one clicked in a Match History card on the board. Drag someone onto Tracked Players to keep track of them, or onto a Player Picker.',
            'takes' => ['player'], 'content' => ['replay_id' => null],
        ],
        // The viewer's own list, kept with their account: a shared or published board has nothing of it
        'block_tracked' => [
            'title' => 'Tracked Players', 'block' => true, 'page' => 'workflow_pickers', 'panel' => 'Keep Track of Players', 'width' => 720, 'height' => null,
            'description' => 'Your private list of players, with upvotes and downvotes, your comments, and how many games you\'ve seen each of them in. Drag them here from Match Players or Friends. It\'s on every board you add this to, and nobody else sees it.',
            'content' => [],
        ],
        'block_map' => [
            'title' => 'Map Picker', 'block' => true, 'page' => 'workflow_pickers', 'panel' => 'Pickers', 'width' => 360, 'height' => null,
            'outputs' => ['map'], 'content' => ['maps' => []],
        ],
        'block_role' => [
            'title' => 'Role Picker', 'block' => true, 'page' => 'workflow_pickers', 'panel' => 'Pickers', 'width' => 360, 'height' => null,
            'outputs' => ['role'], 'content' => ['roles' => []],
        ],
        // Passes on what its arrows bring: heroes, maps or roles, as the first of them does
        'block_combine' => [
            'title' => 'Combine', 'block' => true, 'page' => 'workflow_pickers', 'panel' => 'Lists', 'width' => 520, 'height' => null,
            'description' => 'Two or more lists of heroes, maps or roles in, one out: what\'s in all of them, in any of them, or only in the top one.',
            'takes' => ['hero', 'map', 'role'], 'content' => ['how' => 'all'],
        ],
        // Stat cards' and recipes' numbers in one table or chart. inputs: each card's letter; its columns are <letter>_<column>
        'block_mix' => [
            'title' => 'Mix', 'block' => true, 'page' => 'recipes', 'panel' => 'Several cards together', 'width' => 900, 'height' => null,
            'description' => 'Any stats from other cards, side by side: draw arrows into it from stat cards and recipes, calculate your own numbers, and show it all as a table or chart.',
            'takes' => ['numbers'], 'content' => ['name' => '', 'inputs' => [], 'steps' => [], 'hidden' => [], 'show' => 'table', 'up' => [], 'across' => null],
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
        // Splits: a quarter and half of the players with 100 games or more (all games, 2026-12-30)
        'profile_first_to_ten' => $profileStat('Overview', 'First To Ten Win Rate', 'first_to_ten_win_rate', 'percent') + ['split' => [63.2, 65.4]],
        'profile_second_to_ten' => $profileStat('Overview', 'Second To Ten Win Rate', 'second_to_ten_win_rate', 'percent') + ['split' => [31.2, 33.9]],
        'profile_kdr' => $profileStat('Overview', 'KDR', 'kdr'),
        'profile_kda' => $profileStat('Overview', 'KDA', 'kda'),
        'profile_mvp_rate' => $profileStat('Overview', 'MVP Rate', 'mvp_rate', 'percent') + ['split' => [5.8, 8.3]],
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

// The example boards' manual versions (config/site_dashboard.php): the same cards laid out like a page of the site, where
// groups share the picks. No arrows, so a picker does what clicking a row does in the workflow. A group in a group has the
// bigger one's picks too. Without a 'page' they aren't in the card list.

// A page's cards with a spacer between each row and the one under it, so a short list leaves no gap: [cards, arrows].
// $passes are its own arrows, which need more room to be seen
$withSpacers = function (array $cards, array $passes = []) use ($dashboard): array {
    // Or a background: what's on one is apart from what's on the next
    $isGroup = fn ($card) => in_array($card['type'], ['group', 'background'], true);
    $typeOf = fn ($card) => $dashboard['items'][$card['type']] ?? $dashboard['cards'][$card['type']];
    $boxes = array_map(fn ($card) => $card + ['width' => $typeOf($card)['width'] ?? $typeOf($card)['default_width'], 'height' => 0], $cards);
    $groups = array_keys(array_filter($cards, $isGroup));
    $size = fn ($index) => $boxes[$index]['width'] * $boxes[$index]['height'];
    usort($groups, fn ($a, $b) => $size($a) <=> $size($b));
    // The smallest group around a card
    $homeOf = function (int $index) use ($boxes, $groups, $cards, $isGroup, $size): int {
        $x = $boxes[$index]['x'] + $boxes[$index]['width'] / 2;
        $y = $boxes[$index]['y'] + 30;
        foreach ($groups as $group) {
            $box = $boxes[$group];
            if ($group !== $index && (! $isGroup($cards[$index]) || $size($group) > $size($index))
                && $x >= $box['x'] && $x <= $box['x'] + $box['width'] && $y >= $box['y'] && $y <= $box['y'] + $box['height']) {
                return $group;
            }
        }

        return -1;
    };
    $homes = [];
    foreach (array_keys($cards) as $index) {
        $homes[$homeOf($index)][] = $index;
    }

    $beside = fn ($a, $b) => $boxes[$a]['x'] < $boxes[$b]['x'] + $boxes[$b]['width'] && $boxes[$b]['x'] < $boxes[$a]['x'] + $boxes[$a]['width'];
    // The row a card is in, when it sits lower than the rest of it (row)
    $rowOf = fn ($index) => $cards[$index]['row'] ?? $boxes[$index]['y'];
    $arrows = [];
    foreach ($homes as $inside) {
        // What's right above each card; cards under the same ones share a spacer
        $rows = [];
        foreach ($inside as $index) {
            $over = array_filter($inside, fn ($other) => $boxes[$other]['y'] < $rowOf($index) - 20 && $beside($other, $index));
            $over = array_values(array_filter($over, fn ($other) => ! array_filter($over, fn ($near) => $boxes[$near]['y'] > $boxes[$other]['y'] + 20 && $beside($near, $other))));
            if ($over) {
                $rows[$rowOf($index)]['over'] = array_unique([...($rows[$rowOf($index)]['over'] ?? []), ...$over]);
                $rows[$rowOf($index)]['under'][] = $index;
            }
        }
        // Text and pickers don't change height. A row moves as one, so what's over any of it counts
        $rows = array_filter($rows, fn ($row) => array_filter($row['over'], fn ($other) => $isGroup($cards[$other]) || isset($dashboard['cards'][$cards[$other]['type']])));
        foreach ($rows as $y => ['over' => $over, 'under' => $under]) {
            $left = min(array_map(fn ($index) => $boxes[$index]['x'], $under));
            $right = max(array_map(fn ($index) => $boxes[$index]['x'] + $boxes[$index]['width'], $under));
            // More room before a heading
            $gap = array_filter($under, fn ($index) => $cards[$index]['type'] === 'text' || $isGroup($cards[$index])) ? 48 : ($passes ? 40 : 24);
            if (array_filter($passes, fn ($arrow) => in_array($arrow[0], $over, true) && in_array($arrow[1], $under, true))) {
                $gap = 100;
            }
            $spacer = count($cards);
            $cards[] = ['type' => 'spacer', 'x' => $left, 'y' => $y - $gap, 'width' => $right - $left, 'height' => $gap];
            $style = ['color' => 'soft', 'dashed' => true, 'heads' => 'none'];
            foreach ($over as $index) {
                $arrows[] = [$index, $spacer, null, ['bottom', 'top'], $style];
            }
            foreach ($under as $index) {
                $arrows[] = [$spacer, $index, null, ['bottom', 'top'], $style];
            }
        }
    }

    return [$cards, $arrows];
};

// From the top of the page's column, $width wide, to the board: with a background just wider than its cards, its middle at 0,0. Its cards'
// places leave 60 for the site's nav, which it doesn't have
$examplePage = function (string $title, int $height, array $cards, int $width = 1966) use ($withSpacers): array {
    [$cards, $arrows] = $withSpacers($cards);
    $height -= 60;
    [$left, $top, $wide] = [-intdiv($width, 2), -intdiv($height, 2), $width + 82];

    return [
        'title' => $title, 'blueprint' => true, 'width' => $wide + 60, 'height' => $height + 60,
        'cards' => [
            ['type' => 'background', 'x' => -intdiv($wide, 2), 'y' => $top, 'width' => $wide, 'height' => $height],
            ...array_map(fn ($card) => ['x' => $left + $card['x'], 'y' => $top - 60 + $card['y']] + $card, $cards),
        ],
        // The background is first
        'arrows' => array_map(fn ($arrow) => [$arrow[0] + 1, $arrow[1] + 1] + $arrow, $arrows),
    ];
};
// A workflow example's recipe by its name, in a new place
$recipeFrom = function (string $example, string $name, int $x, int $y, int $width, array $filters = []) use ($dashboard): array {
    foreach ($dashboard['blueprints'][$example]['cards'] as $card) {
        if (($card['filters']['recipe']['name'] ?? null) === $name) {
            return ['type' => $card['type'], 'x' => $x, 'y' => $y, 'width' => $width, 'filters' => $filters + $card['filters']];
        }
    }

    throw new LogicException("No recipe {$name} in {$example}.");
};
$heading = fn (string $text, int $x, int $y, int $width = 971) => ['type' => 'text', 'x' => $x, 'y' => $y, 'width' => $width, 'height' => 50, 'content' => ['text' => $text, 'size' => 'xl', 'bold' => true]];
$words = fn (string $text, int $x, int $y, int $width = 1966, int $height = 110) => ['type' => 'text', 'x' => $x, 'y' => $y, 'width' => $width, 'height' => $height, 'content' => ['text' => $text, 'color' => 'soft']];
// Around the whole page, just past its cards
$around = fn (int $height, int $x = -17, int $width = 2000) => ['type' => 'group', 'x' => $x, 'y' => 264, 'width' => $width, 'height' => $height, 'content' => ['text' => '', 'fill' => false]];
$groupOf = fn (string $text, int $x, int $y, int $width, int $height) => ['type' => 'group', 'x' => $x, 'y' => $y, 'width' => $width, 'height' => $height, 'content' => ['text' => $text, 'fill' => false]];
$heroPicker = fn (string $hero, int $x, int $y) => ['type' => 'block_hero', 'x' => $x, 'y' => $y, 'content' => ['hero' => $hero]];
$friendsList = fn (int $x = 1990) => ['type' => 'block_friends', 'x' => $x, 'y' => 274];
$mapPicker = fn (int $x, int $y) => ['type' => 'block_map', 'x' => $x, 'y' => $y, 'content' => ['maps' => ['Infernal Shrines']]];
$playerTop = fn (string $title, int $width = 1966, array $content = []) => ['type' => 'block_player_top', 'x' => 0, 'y' => 274, 'width' => $width, 'content' => ['title' => $title] + $content];
$friendPicker = fn (int $x, int $y) => ['type' => 'block_player', 'x' => $x, 'y' => $y, 'fill' => false];
// Stat cards in a row, all the same size
$statRow = fn (array $types, int $x, int $y, int $width, array $waits, array $filters = []) => array_map(
    fn ($type, $index) => ['type' => $type, 'x' => $x + $index * ($width + 24), 'y' => $y, 'width' => $width, 'filters' => ['arrow' => $waits] + $filters], $types, array_keys($types),
);

$dashboard['blueprints'] += [
    'bad_map_analysis_manual' => $examplePage('Player Bad Map Analysis', 10326, [
        $heading('Which map do you lose the most on, and what can you do to improve?', 0, 100, 1966),
        $words('Pick a player at the top. The table lists your worst maps, where your win rate is lowest next to everyone\'s. Pick one in the Map Picker under it, then a hero for its builds. The game types picked here go to every card; a season or dates only to the player\'s own games. Everyone\'s are from the latest patch.', 0, 155),
        $around(10026),
        $playerTop('Player Bad Map Analysis'),
        $recipeFrom('bad_map_analysis', 'Your Worst Maps', 0, 504, 1966),
        // The map: outside the table's, which is about every map
        $groupOf('Pick the map', 0, 1190, 1966, 9066),
        $mapPicker(20, 1250),
        $recipeFrom('bad_map_analysis', 'Best Heroes on This Map', 20, 1436, 951),
        $recipeFrom('bad_map_analysis', 'Your Heroes on This Map', 995, 1436, 951),
        // The hero: outside the two lists', which are about every hero
        $groupOf('Pick a hero from either list', 20, 2316, 1926, 730),
        $heroPicker('Lúcio', 40, 2376),
        $recipeFrom('bad_map_analysis', 'Builds to Play', 430, 2376, 1496),
        $heading('Why do you lose there?', 20, 3086, 1926),
        $words('Your own Analytics games on the map picked above, beside everyone\'s. They follow its game types, but not a season or dates.', 20, 3141, 1926, 60),
        ...$statRow(['analytics_deaths_first', 'analytics_deaths_enemy_half', 'analytics_deaths_ganked'], 20, 3231, 626, ['game_map']),
        ...$statRow(['analytics_positioning_objective_presence', 'analytics_timelines_first_ten', 'analytics_timelines_first_objective'], 20, 3501, 626, ['game_map']),
        ...$statRow(['analytics_deaths_section', 'analytics_positioning_section'], 20, 3771, 951, ['game_map']),
        // Not quite level, so they aren't a row: each goes up under its own column's card
        ...$statRow(['analytics_objectives_section'], 20, 6371, 951, ['game_map']),
        ...$statRow(['analytics_coaching_section'], 995, 6401, 951, ['game_map']),
    ]),

    'hero_on_map_manual' => $examplePage('Should I Play This Hero on This Map?', 2815, [
        $heading('Is this hero good on this map, and are you good on it there?', 0, 100, 1966),
        $words('Pick a map at the top right and a hero under it. The game types picked here go to every card; a season or dates only to the player\'s own games. Everyone\'s are from the latest patch. Your own games on one hero and map can be few, so look at the games beside the win rate.', 0, 155),
        $around(2515),
        $playerTop('Should I Play This Hero on This Map?', 1566),
        $mapPicker(1606, 274),
        // The heroes: outside the lists under it, which are about every hero
        $groupOf('Your hero first, then the enemies in your draft', 0, 494, 1966, 1385),
        ...array_map($heroPicker, ['Lúcio', 'Valla', 'Muradin', 'Malfurion'], [20, 575, 1080, 1586], array_fill(0, 4, 554)),
        $recipeFrom('hero_on_map', 'This Hero on This Map', 20, 739, 951),
        $recipeFrom('hero_on_map', 'You on This Hero and Map', 995, 739, 951),
        $recipeFrom('hero_on_map', 'Builds to Play', 20, 1219, 1296),
        // Its rows are the enemies
        ['type' => 'global_matchups_enemy', 'x' => 1340, 'y' => 1219, 'width' => 606, 'filters' => ['arrow' => ['hero', 'game_map']]],
        $recipeFrom('hero_on_map', 'Best Heroes on This Map', 0, 1919, 971),
        $recipeFrom('hero_on_map', 'Your Best Heroes on This Map', 995, 1919, 971),
    ]),

    'patch_changes_manual' => $examplePage('What Changed This Patch', 3860, [
        $heading('Who went up, who went down, and what are people playing now?', 0, 100, 1966),
        $words('The latest patch beside the one before it, both named on each list. Every game on each counts, so their game totals differ, for heroes with at least 50 games in both. Risers and fallers are only listed when the change is too big to be luck: Change vs Luck is about 1 for an ordinary wobble, and 7 or more gets a hero listed. In a patch\'s first days those lists can be short or empty. Pick any hero further down for its win rate patch by patch.', 0, 145, 1966, 130),
        $around(3560),
        ['type' => 'block_game_type', 'x' => 0, 'y' => 274],
        $recipeFrom('patch_changes', 'Biggest Risers', 0, 464, 971),
        $recipeFrom('patch_changes', 'Biggest Fallers', 995, 464, 971),
        $recipeFrom('patch_changes', 'Played More Now', 0, 1464, 1966),
        // The hero: outside the lists, which are about every hero
        $groupOf('Pick a hero from any list', 0, 2324, 1966, 1460),
        $heroPicker('Lúcio', 20, 2384),
        $recipeFrom('patch_changes', 'Win Rate by Patch', 410, 2384, 1536),
        $recipeFrom('patch_changes', 'Popular Builds This Patch', 20, 3104, 1926),
    ]),

    'build_lab_manual' => $examplePage('Build Lab', 6726, [
        $heading('Which build is best, and when should you change it?', 0, 100, 3200),
        $words('Pick a hero, and each list on the left finds its best builds its own way. A build that does well in several lists is a safer pick than one that tops a single list. Level by Level and Underused Builds show win rate and the other three win chance, so compare those builds, not their numbers. The right side shows when a build should change: by map, by game length, in Master and since the last patch. If a list is short, pick more timeframes.', 0, 155, 2400),
        // The hero and game types go to every card, the timeframes to all but the last patch's, which has the newest one
        $around(6426, -17, 3234),
        $heroPicker('Lúcio', 0, 274),
        ['type' => 'block_game_type', 'x' => 400, 'y' => 274],
        $groupOf('', 0, 464, 3200, 5056),
        ['type' => 'block_timeframe', 'x' => 20, 'y' => 484, 'content' => ['timeframe' => '@major']],
        // The lists, one under the other
        $words('The most played build for each set of talents at 1, 4 and 7, by win chance.', 20, 674, 1280, 60),
        $recipeFrom('build_lab', 'HP Algorithm Builds', 20, 734, 1280),
        $words('From each level 1 talent, the best talent at each level after it. A build stops early where too few games are left.', 20, 1496, 1280, 68),
        ['type' => 'recipe_level_by_level', 'x' => 20, 'y' => 1564, 'width' => 1280, 'filters' => ['arrow' => ['hero']]],
        $words('The builds people play most, by win chance.', 20, 2334, 1280, 60),
        $recipeFrom('build_lab', 'Popular Builds', 20, 2394, 1280),
        $words('The most played build for each level 10 talent, by win chance.', 20, 3164, 1280, 60),
        $recipeFrom('build_lab', 'Builds by Level 10 Talent', 20, 3224, 1280),
        // Beside them, when to change it
        $words('Which level 10 talent? Read across a map\'s row, or see which line is on top in long games.', 1340, 674, 1840, 60),
        $recipeFrom('build_lab', 'Level 10 Talents by Map', 1340, 734, 908),
        $recipeFrom('build_lab', 'Level 10 Talents by Game Length', 2272, 734, 908),
        $words('What do Master players pick differently? Share of Games is how often each talent is picked. The ones they pick most over the other ranks are first.', 1340, 1592, 1840, 68),
        ...$masterTalents(1340, 1660, 1840, 0, 500),
        $words('Builds that win, but that at most 2% of players pick. Few games can be luck, so the lowest likely win rate decides the order.', 1340, 2626, 1840, 68),
        $recipeFrom('build_lab', 'Underused Builds', 1340, 2694, 1840),
        $words('Every build at once. Wide lines are played a lot, teal ones win more and red ones less. Click talents to see only the builds through them, or see what Master players pick.', 1340, 3486, 1840, 68),
        ['type' => 'global_talent_builder_paths', 'x' => 1340, 'y' => 3554, 'width' => 1840, 'filters' => ['arrow' => ['hero']]],
        $heading('Make your own builds', 20, 4428, 3160),
        $words('Decide what makes a build good. Drag the sliders, and the list follows.', 20, 4483, 3160, 60),
        ['type' => 'recipe_own_builds', 'x' => 20, 'y' => 4543, 'width' => 3160, 'filters' => ['arrow' => ['hero']]],
        $heading('What changed this patch?', 0, 5568, 1200),
        $words('The latest patch beside the one before it, whatever timeframes are picked above.', 0, 5623, 1200, 60),
        ...$patchTalents(0, 5683, 1200, 0, 500),
        // In place of clicking a build: the site's own page, which has filters of its own
        $heading('Put one together yourself', 1234, 5568, 1966),
        ['type' => 'global_talent_builder_body', 'x' => 1234, 'y' => 5638, 'width' => 1966, 'filters' => ['bare' => true, 'arrow' => ['hero']]],
    ], 3200),

    'rank_gap_manual' => $examplePage('Low Ranks Against Master', 4265, [
        $heading('Which heroes win in low ranks but not in Master?', 0, 100, 1966),
        $words('Bronze and Silver beside Master, for heroes with at least 50 games in both, when the gap is too big to be luck: Gap vs Luck is about 1 for an ordinary wobble, and 7 or more gets a hero listed. Pick a hero under the lists to see what each rank plays on it. It starts on the latest four patches, as Master has the fewest games. Ranks are Heroes Profile\'s own.', 0, 155),
        $around(3965),
        ['type' => 'block_game_type', 'x' => 0, 'y' => 274],
        ['type' => 'block_timeframe', 'x' => 400, 'y' => 274, 'content' => ['timeframe' => '@recent:4']],
        $recipeFrom('rank_gap', 'Better in Bronze and Silver', 0, 464, 971),
        $recipeFrom('rank_gap', 'Better in Master', 995, 464, 971),
        $groupOf('Pick a hero from either list', 0, 1470, 1966, 1585),
        $heroPicker('Lúcio', 20, 1530),
        $recipeFrom('rank_gap', 'Builds in Bronze and Silver', 20, 1715, 1926),
        $recipeFrom('rank_gap', 'Builds in Master', 20, 2395, 1926),
        $groupOf('Pick a role', 0, 3095, 1966, 1100),
        ['type' => 'block_role', 'x' => 20, 'y' => 3155, 'content' => ['roles' => ['Healer']]],
        $recipeFrom('rank_gap', 'Win Rate by Rank', 410, 3155, 1536),
    ]),

    'fair_matchmaking_manual' => $examplePage('Is Matchmaking Fair?', 10210, [
        $heading('Is matchmaking fair, and do solos get five-stacks?', 0, 70, 1966),
        $words('Each number is about the team on the left, playing against the team at the top. If parties were kept apart, five solos would only ever meet five solos. Win rates near 50% mean neither side had the edge. Teams are often rated differently, such as five solos rated higher than the team of 5 they meet, so the evenly rated games have a table of their own. Match Evenness is how close to a coin flip the teams\' ratings made the game: 100% is as even as it gets. It uses Heroes Profile\'s own MMR, not Blizzard\'s, and doesn\'t say who was ahead. A game counts once for each player in it.', 0, 114, 1966, 160),
        $around(7957),
        ['type' => 'block_game_type', 'x' => 0, 'y' => 274],
        ['type' => 'block_timeframe', 'x' => 400, 'y' => 274, 'content' => ['timeframe' => ['2.57'], 'timeframe_type' => 'major']],
        $recipeFrom('fair_matchmaking', 'How Often They Meet', 0, 464, 1966),
        $recipeFrom('fair_matchmaking', 'How Often the Left Team Wins', 0, 1064, 1966),
        $recipeFrom('fair_matchmaking', 'How Often the Left Team Wins, Evenly Rated Games', 0, 1664, 1966),
        $recipeFrom('fair_matchmaking', 'How Close the Ratings Were', 0, 2264, 1966),
        $heading('If you queue alone', 0, 2864, 1966),
        $words($aboutSolos, 0, 2930),
        $recipeFrom('fair_matchmaking', 'Who You Face, by Party Size', 0, 3060, 971),
        $recipeFrom('fair_matchmaking', 'How Often a Solo Player Meets a Big Party, by Their Own Team', 995, 3060, 971),
        $recipeFrom('fair_matchmaking', 'How Often a Solo Player Wins', 0, 3710, 971),
        $recipeFrom('fair_matchmaking', 'How Often a Solo Player Meets a Big Party, by Rank', 995, 3710, 971),
        $recipeFrom('fair_matchmaking', 'How Common Each Team Setup Is', 0, 4364, 971),
        $recipeFrom('fair_matchmaking', 'Even and Uneven Games by Rank', 995, 4364, 971),
        $recipeFrom('fair_matchmaking', 'Do Uneven Games End Sooner?', 0, 5064, 971),
        $recipeFrom('fair_matchmaking', 'Win Rate by Rank and Party Size', 995, 5064, 971),
        $recipeFrom('fair_matchmaking', 'Games per Matchup', 0, 5764, 1966),
        $groupOf('And in your own games?', 0, 6724, 1966, 1515),
        ['type' => 'block_player', 'x' => 20, 'y' => 6784],
        $recipeFrom('fair_matchmaking', 'Who You Play Against', 20, 7009, 951),
        $recipeFrom('fair_matchmaking', 'Your Party Against Theirs', 995, 7009, 951),
        $recipeFrom('fair_matchmaking', 'Who You Face, by Your Party Size', 20, 7569, 951),
        $heading('A longer look: since December 2024', 0, 8280, 1966),
        ['type' => 'group', 'x' => -17, 'y' => 8350, 'width' => 2000, 'height' => 1790, 'content' => ['text' => '', 'fill' => false]],
        ['type' => 'block_game_type', 'x' => 0, 'y' => 8360],
        ['type' => 'block_timeframe', 'x' => 400, 'y' => 8360, 'content' => $longLook],
        $words($aboutRatings, 0, 8550, 971, 196),
        ['content' => ['text' => $conjecture, 'color' => 'yellow']] + $words($conjecture, 995, 8550, 971, 256),
        $recipeFrom('fair_matchmaking', 'How Often a Team of 5 Beats 5 Solo, by MMR', 0, 8820, 971),
        $recipeFrom('fair_matchmaking', 'Did Matchmaking Change?', 995, 8820, 971),
        $recipeFrom('fair_matchmaking', 'Solo Players That Met a Team of 5, by Patch', 0, 9470, 1966),
    ]),

    'worth_learning_manual' => $examplePage('Is This Hero Worth Learning?', 3100, [
        $heading('How much does practice pay off, and does it hold at your rank?', 0, 100, 1966),
        $words('Pick two heroes to compare. A line that climbs with hero level is a hero that rewards practice; a flat one plays much the same from the start. People also keep playing the heroes they\'re good at, so not all of a climb is practice.', 0, 155),
        $around(2800),
        ['type' => 'block_game_type', 'x' => 0, 'y' => 274],
        ['type' => 'block_timeframe', 'x' => 400, 'y' => 274, 'content' => ['timeframe' => '@recent:4']],
        ...array_merge(...array_map(fn ($name, $hero, $x) => [
            $groupOf($name, $x, 464, 971, 2560),
            $heroPicker($hero, $x + 20, 524),
            $recipeFrom('worth_learning', 'Win Rate by Hero Level', $x + 20, 714, 931),
            $recipeFrom('worth_learning', 'Win Rate by Rank and Hero Level', $x + 20, 1474, 931),
            $recipeFrom('worth_learning', 'Win Rate by Party Size', $x + 20, 2234, 931),
        ], ['One hero', 'Another'], ['Medivh', 'D.Va'], [0, 995])),
    ]),

    // Wider than the others, for a column for every season there's been
    'mmr_rank_overview_manual' => $examplePage('Player MMR and Rank Overview', 13690, [
        $heading('Are you climbing, and what helps or hurts?', 0, 100, 3200),
        $words('Pick a player and the game types they play. It starts on Storm League with Hero League or Team League, whichever they played more, as that\'s where their Storm League MMR started. Leave the season empty to see every season; pick one and all of this is about that season. The MMR graph at the end shows one game type, the first one picked. MMR here is Heroes Profile\'s own, not the in-game rank. Week days only show on your own account, or for players who made theirs public.', 0, 155, 3200),
        $around(13390, -17, 3234),
        // Beside the Starting League, level with its bottom and still in the middle of the page
        ['x' => 543, 'y' => 657] + $playerTop('Player MMR and Rank Overview', 2114),
        // In the group with the top, which starts on its game types
        ['type' => 'block_old_league', 'x' => 0, 'y' => 504],
        $recipeFrom('mmr_rank_overview', 'Your Heroes by Season', 0, 864, 3200),
        $recipeFrom('mmr_rank_overview', 'Win Rate by Season', 0, 4864, 3200),
        ['type' => 'profile_mmr_panel', 'x' => 0, 'y' => 5814, 'width' => 1066, 'filters' => ['arrow' => ['players']]],
        ['type' => 'profile_sl_rank_panel', 'x' => 1090, 'y' => 5814, 'width' => 876, 'filters' => ['arrow' => ['players']]],
        ['type' => 'profile_weekday_panel', 'x' => 1990, 'y' => 5814, 'width' => 1210, 'filters' => ['arrow' => ['players']]],
        $recipeFrom('mmr_rank_overview', 'Your Worst Maps', 0, 6634, 1588),
        $recipeFrom('mmr_rank_overview', 'Your Worst Heroes', 1612, 6634, 1588),
        $recipeFrom('mmr_rank_overview', 'MMR Over Time', 0, 7494, 3200),
        // MMR after every game, with the games under it: last, as it's as long as they are many
        ['type' => 'player_mmr_page', 'x' => 617, 'y' => 8444, 'filters' => ['arrow' => ['players']]],
    ], 3200),

    'scout_team_manual' => $examplePage('Scout a Team', 6045, [
        $heading('Who are these five, and what do you ban?', 0, 100, 1966),
        $words('Search for each of their players in a Player Picker. Further down, for each: the heroes they play most, and the ones they win more on than everyone does, which are the ones to ban. These are from the last two seasons, in the game types picked here. The MMR is for the first game type picked. A private profile shows nothing.', 0, 155),
        $around(5745),
        ['type' => 'block_game_type', 'x' => 0, 'y' => 274, 'content' => ['game_type' => ['sl', 'ud', 'qm']]],
        // On /Dashboard/Examples the first one opens on the viewer
        ['type' => 'block_player', 'x' => 0, 'y' => 464],
        ...array_map($friendPicker, [401, 803, 1204, 1606], array_fill(0, 4, 464)),
        ['type' => 'player_mmr_current', 'x' => 0, 'y' => 689, 'width' => 971, 'filters' => ['arrow' => ['players', 'game_type'], 'show_options' => true]],
        ['type' => 'profile_mvp_rate', 'x' => 995, 'y' => 689, 'width' => 971, 'filters' => ['arrow' => ['players'], 'season' => '@recent:2']],
        // The map: outside the players' heroes under it, which are from every map
        $groupOf('Pick the map', 0, 1049, 1966, 420),
        $mapPicker(20, 1109),
        ...$statRow(['player_maps_win_rate', 'player_maps_games_played'], 410, 1109, 756, ['players', 'maps'], ['season' => '@recent:2']),
        // A row for each: which of the players above it's about
        ...array_merge(...array_map(fn ($nth) => [
            ['type' => 'recipe_player', 'x' => 0, 'y' => 639 + 870 * $nth, 'width' => 971, 'filters' => ['arrow' => ['player'], 'nth' => $nth, 'season' => '@recent:2', 'recipe' => $mostPlayed]],
            ['type' => 'recipe_player_compared', 'x' => 995, 'y' => 639 + 870 * $nth, 'width' => 971, 'filters' => ['arrow' => ['player'], 'nth' => $nth, 'season' => '@recent:2', 'recipe' => $toBan]],
        ], range(1, 5))),
    ]),

    'tonight_manual' => $examplePage('Who Plays What Tonight?', 3990, [
        $heading('Five of you are on. Who plays what?', 0, 100, 1966),
        $words('You are at the top; add your friends in the four Player Pickers. Each box is a role: who wins most in it, then who wins most on the hero picked there, and on how many games. Change a hero and only its box changes. Pick a season at the top for how you have all been playing lately. Then draft at the bottom; the Drafter takes no picks from here, so click the heroes in yourself.', 0, 155),
        $around(3690, -17, 2544),
        $playerTop('Who Plays What Tonight?'),
        ...array_map($friendPicker, [0, 535, 1071, 1606], array_fill(0, 4, 504)),
        ...array_merge(...array_map(fn ($role, $hero, $y) => [
            $groupOf('', 0, $y, 1966, 370),
            ['type' => "profile_{$role}_win_rate", 'x' => 20, 'y' => $y + 15, 'width' => 480, 'filters' => ['arrow' => ['players']]],
            $heroPicker($hero, 540, $y + 15),
            ...$statRow(['player_heroes_win_rate', 'player_heroes_games_played'], 940, $y + 15, 491, ['players', 'heroes']),
        ], ['tank', 'bruiser', 'healer', 'melee_assassin', 'ranged_assassin'], ['Muradin', 'Sonya', 'Lúcio', 'Illidan', 'Valla'], range(734, 2294, 390))),
        ['type' => 'tools_drafter_page', 'x' => 0, 'y' => 2704, 'width' => 1966],
        $friendsList(),
    ], 2510),

    'player_hero_loss_review_manual' => $examplePage('Player Hero Loss Review', 11460, [
        $heading('Which hero do you lose the most games on, and why?', 0, 100, 1966),
        $words('Games Lost is how many more games you\'d have won on a hero at everyone\'s win rate. A hero you play a lot and lose a little on can add up to more than one you rarely play. Pick the top one in the Hero Picker under the table, and everything after it is about that hero. Everyone\'s games are from the latest patch.', 0, 155),
        $around(11160),
        $playerTop('Player Hero Loss Review'),
        $recipeFrom('player_hero_loss_review', 'Heroes You Lose Most On', 0, 504, 1966),
        $groupOf('Pick the hero', 0, 1374, 1966, 10020),
        $heroPicker('Lúcio', 20, 1434),
        $recipeFrom('player_hero_loss_review', 'Maps You Lose On With It', 410, 1434, 1536),
        $heading('What goes wrong on it?', 20, 2130, 1926),
        $words('Your own Analytics games on the hero picked above, beside everyone\'s. They follow its game types, but not a season or dates.', 20, 2185, 1926, 60),
        ...$statRow(['analytics_deaths_deathless', 'analytics_deaths_first', 'analytics_deaths_ganked'], 20, 2275, 626, ['hero']),
        ...$statRow(['analytics_positioning_front_deaths', 'analytics_positioning_objective_presence', 'analytics_timelines_participation'], 20, 2545, 626, ['hero']),
        ['type' => 'player_talents_builds', 'x' => 20, 'y' => 2815, 'width' => 1926, 'filters' => ['arrow' => ['player', 'hero']]],
        $recipeFrom('player_hero_loss_review', 'Builds That Win', 20, 3515, 1926),
        $recipeFrom('player_hero_loss_review', 'Alone or in a Party', 20, 4215, 951),
        $recipeFrom('player_hero_loss_review', 'Season by Season', 995, 4215, 951),
        ...$statRow(['analytics_deaths_section', 'analytics_positioning_section'], 20, 4925, 951, ['hero']),
        ...$statRow(['analytics_objectives_section', 'analytics_coaching_section'], 20, 7525, 951, ['hero']),
    ]),

    // The hero's own numbers, everyone's, first; the player has a group of their own in it, so their filters stay with their cards
    'hero_skill_review_manual' => $examplePage('Player Hero Skill Review', 15190, [
        $heading('How strong is this hero, how are you on it, and what do the best do differently?', 0, 100, 1966),
        $words('Pick a hero, and everything here is about that hero: first how they do for everyone, then for the player you pick further down. The game types at the top are for everyone\'s numbers, but not the matchups at the end; the player\'s own filters only change the cards in their box, and a season or dates only their own games. Everyone\'s and Master players\' games are from the latest patch. Master is a player\'s overall rank, not their rank on this hero.', 0, 155),
        $around(14890),
        $heroPicker('Lúcio', 0, 274),
        ['type' => 'block_game_type', 'x' => 400, 'y' => 274, 'content' => ['game_type' => ['qm', 'ud', 'hl', 'tl', 'sl', 'ar']]],
        ...$statRow(['global_hero_win_rate', 'global_hero_pick_rate', 'global_hero_ban_rate', 'global_hero_win_rate_change'], 0, 464, 473, ['heroes']),
        $heading('The hero', 0, 704, 1966),
        $recipeFrom('hero_skill_review', 'This Hero', 0, 764, 971),
        $recipeFrom('hero_skill_review', 'Level 10 Talents', 995, 764, 971),
        $recipeFrom('hero_skill_review', 'Its Best Maps', 0, 1464, 971),
        $recipeFrom('hero_skill_review', 'Does Practice Pay Off?', 995, 1464, 971),
        ['type' => 'recipe_popular', 'x' => 0, 'y' => 2264, 'width' => 1966, 'filters' => ['arrow' => ['hero']]],
        $groupOf('You on this hero', 0, 2944, 1966, 9500),
        ['x' => 20, 'y' => 3004] + $playerTop('Player Hero Skill Review', 1926),
        $heading('You and everyone', 20, 3234, 951),
        $heading('You and the best', 995, 3234, 951),
        $recipeFrom('hero_skill_review', 'You and Everyone', 20, 3294, 951),
        $recipeFrom('hero_skill_review', 'You and Master', 995, 3294, 951),
        $recipeFrom('hero_skill_review', 'Your Worst Maps vs Everyone', 20, 3734, 951),
        $recipeFrom('hero_skill_review', 'Your Worst Maps vs Master', 995, 3734, 951),
        $recipeFrom('hero_skill_review', 'Level 10 Talents, You and Everyone', 20, 4574, 951),
        $recipeFrom('hero_skill_review', 'Level 10 Talents, You and Master', 995, 4574, 951),
        ['type' => 'player_talents_builds', 'x' => 20, 'y' => 5214, 'width' => 1926, 'filters' => ['arrow' => ['player', 'hero']]],
        ['type' => 'player_heroes_mmr_panel', 'x' => 20, 'y' => 5924, 'width' => 951, 'filters' => ['arrow' => ['player', 'hero']]],
        ['type' => 'player_heroes_season_panel', 'x' => 995, 'y' => 5924, 'width' => 951, 'filters' => ['arrow' => ['player', 'hero']]],
        $heading('How do you play it?', 20, 6624, 1926),
        $words('Your own Analytics games on this hero, beside everyone\'s. They follow the game types picked here, but not a season or dates. Only you can see them, with Patreon, a paid API plan or a trial.', 20, 6679, 1926, 70),
        ...$statRow(['analytics_deaths_deathless', 'analytics_deaths_first', 'analytics_deaths_ganked'], 20, 6769, 626, ['hero']),
        ...$statRow(['analytics_positioning_front_deaths', 'analytics_positioning_objective_presence', 'analytics_timelines_participation'], 20, 7039, 626, ['hero']),
        ...$statRow(['analytics_deaths_section', 'analytics_positioning_section'], 20, 7309, 951, ['hero']),
        ...$statRow(['analytics_objectives_section', 'analytics_coaching_section'], 20, 9909, 951, ['hero']),
        // Every hero with and against it, so last
        $heading('Who it\'s good with and against', 0, 12504, 1966),
        ['type' => 'global_matchups_body', 'x' => 0, 'y' => 12564, 'filters' => ['bare' => true, 'arrow' => ['hero']]],
    ]),

    'ngs_scouting_manual' => $examplePage('NGS Scouting', 6200, [
        $heading('How do you beat the team you play next?', 0, 100, 1966),
        $words($scoutingWords, 0, 155),
        $around(5900),
        ['type' => 'block_global_top', 'x' => 0, 'y' => 274, 'width' => 1406, 'content' => ['page' => 'ngs_scouting_report', 'query' => $scoutingTeams]],
        ['type' => 'block_ngs_team', 'x' => 1446, 'y' => 274],
        $scoutingCard('glance', 0, 544, 1966),
        $scoutingCard('targets', 0, 1100, 971),
        $scoutingCard('bans', 995, 1100, 971),
        $scoutingCard('draft', 0, 2100, 1966),
        $scoutingCard('players', 0, 3000, 1966),
        $scoutingCard('maps', 0, 4100, 1966),
        $scoutingCard('beat', 0, 5300, 1966),
    ]),

    'rivals_manual' => $examplePage('Who\'s Better?', 4230, [
        $heading('Who\'s better, you or your rival, and at what?', 0, 100, 2296),
        $words('You are at the top; pick your rival beside you. Each card has a row for each of you. Pick a hero and a map to settle those too. Then the heroes and maps each of you does best on against everyone. Game types, seasons and dates picked at the top are for both of you.', 0, 155),
        $around(3930, -17, 2874),
        $playerTop('Who\'s Better?', 1896),
        $friendPicker(1936, 274),
        // Five across, each wide enough for its title on one line
        ['type' => 'player_mmr_current', 'x' => 0, 'y' => 504, 'width' => 440, 'filters' => ['arrow' => ['players', 'game_type'], 'show_options' => true]],
        ...$statRow(['profile_win_rate', 'profile_kda', 'profile_mvp_rate', 'profile_first_to_ten'], 464, 504, 440, ['players']),
        ...$statRow(['profile_tank_win_rate', 'profile_bruiser_win_rate', 'profile_healer_win_rate', 'profile_melee_assassin_win_rate', 'profile_ranged_assassin_win_rate'], 0, 774, 440, ['players']),
        ...$statRow(['profile_solo_win_rate', 'profile_duo_win_rate', 'profile_three_stack_win_rate', 'profile_four_stack_win_rate', 'profile_five_stack_win_rate'], 0, 1044, 440, ['players']),
        // The hero and the map: outside the lists under them, which are about every one
        $groupOf('Pick a hero', 0, 1324, 2296, 350),
        $heroPicker('Lúcio', 20, 1384),
        ...$statRow(['player_heroes_win_rate', 'player_heroes_games_played', 'player_heroes_kda', 'player_heroes_avg_time_spent_dead'], 410, 1384, 448, ['players', 'heroes']),
        $groupOf('Pick a map', 0, 1714, 2296, 350),
        $mapPicker(20, 1774),
        ...$statRow(['player_maps_win_rate', 'player_maps_games_played', 'player_maps_kda', 'player_maps_avg_time_spent_dead'], 410, 1774, 448, ['players', 'maps']),
        $heading('You against everyone', 0, 2104),
        $heading('Your rival against everyone', 1160, 2104),
        ...array_merge(...array_map(fn ($nth, $x) => [
            ['type' => 'recipe_player_compared', 'x' => $x, 'y' => 2164, 'width' => 1136, 'filters' => ['arrow' => ['player'], 'nth' => $nth, 'recipe' => $bestHeroes]],
            ['type' => 'recipe_player_compared', 'x' => $x, 'y' => 3084, 'width' => 1136, 'filters' => ['arrow' => ['player'], 'nth' => $nth, 'recipe' => $bestMaps]],
        ], [1, 2], [0, 1160])),
        $friendsList(2320),
    ], 2840),

    'duo_manual' => $examplePage('What Should We Play Together?', 4110, [
        $heading('What should the two of you play?', 0, 100, 1966),
        $words('You are at the top; pick your friend beside you. Games together are the ones on the same team, in a party or not. Other games are yours without them. Pick a map to see your heroes on it with them, then a hero each to see how often the pair wins in everyone\'s games.', 0, 155),
        $around(3810, -17, 2544),
        $playerTop('What Should We Play Together?', 1566),
        $friendPicker(1606, 274),
        $recipeFrom('duo', 'Together and Apart', 0, 504, 971),
        $recipeFrom('duo', 'By Party Size', 995, 504, 971),
        $recipeFrom('duo', 'Your Maps Together', 0, 954, 971),
        $recipeFrom('duo', 'Season by Season', 995, 1234, 971),
        $recipeFrom('duo', 'Your Best Heroes With Them', 0, 1954, 971),
        // The other way round: their games, with you
        $recipeFrom('duo', 'Their Best Heroes With You', 995, 1954, 971, ['nth' => 2]),
        $groupOf('Pick a map', 0, 2844, 1966, 860),
        $mapPicker(20, 2904),
        $recipeFrom('duo', 'Your Heroes on This Map Together', 410, 2904, 1536),
        $groupOf('Your hero, then theirs', 0, 3734, 1966, 300),
        $heroPicker('Lúcio', 20, 3794),
        $heroPicker('Muradin', 420, 3794),
        ['type' => 'global_matchups_ally', 'x' => 820, 'y' => 3794, 'width' => 1126, 'filters' => ['arrow' => ['hero']]],
        $friendsList(),
    ], 2510),
];

// The workflow versions close up the same way, and so does the one whose maps list can grow past its next row
foreach ($dashboard['blueprints'] as $key => $blueprint) {
    if (($blueprint['panel'] ?? null) === 'Examples' || $key === 'hero_deep_dive') {
        [$cards, $arrows] = $withSpacers($blueprint['cards'], $blueprint['arrows']);
        $dashboard['blueprints'][$key] = ['cards' => $cards, 'arrows' => [...$blueprint['arrows'], ...$arrows]] + $blueprint;
    }
}

return $dashboard;
