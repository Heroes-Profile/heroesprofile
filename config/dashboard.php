<?php

// Card types for /Dashboard, browsed by page in the Add card window. DashboardController only saves these
// types with these filter keys; the endpoint checks the values when the card loads.
//
// Every card:
//   kind            'panel' (a whole panel as its page draws it) or 'stat' (one stat across its subjects)
//                   or 'recipe' (the user's own steps, kept in its filters as recipe: { name, steps, min_games, show, value, across, compare })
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
    'esports_team' => ['draws' => 'esports-single-team', 'title' => 'Esports Team', 'address' => ['esport', 'series', 'team'], 'empty' => 'Click a team on one of the esports pages to show it here.', 'page' => 'esports_ngs'],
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

// The same over one player's games
foreach ([
    'player' => ['Player Recipe', 'One player\'s heroes by games played, to change into anything you like: group, work out, keep and sort.', 'games', []],
    'player_compared' => ['Player and Everyone Recipe', 'One player\'s win rate on their heroes beside everyone\'s, and the difference. Change it to compare with another player, or their own other games.', 'diff_win_rate', ['compare' => ['who' => 'everyone', 'filters' => []]]],
] as $key => [$title, $description, $sort, $compare]) {
    $siteCards["recipe_{$key}"] = [
        'kind' => 'recipe', 'page' => 'recipes', 'panel' => 'Recipes', 'title' => $title, 'description' => $description, 'subject' => 'none',
        'filters' => array_merge(['player', 'hero', 'game_map', 'role'], $profileFilters), 'optional' => ['hero', 'game_map', 'role'],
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
$globalTop = fn (string $page) => ['page' => $page] + ($page === 'global_hero_overview' ? ['hero' => 'Abathur'] : []);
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
            'description' => 'The same cards twice: a group shares one hero pick with everything in it, and arrows pass it from card to card. Change either Hero Picker to see its side follow.',
            'asks' => ['hero'],
            'cards' => [
                ['type' => 'text', 'x' => -1660, 'y' => -820, 'width' => 1240, 'height' => 50, 'content' => ['text' => 'A group shares one pick', 'size' => 'xl', 'bold' => true]],
                ['type' => 'text', 'x' => -1660, 'y' => -765, 'width' => 1240, 'height' => 110, 'content' => ['text' => 'Drop a picker and some cards in a group, and every card in it follows the picker. Best when all the cards are about the same hero or player.', 'color' => 'soft']],
                ['type' => 'group', 'x' => -1660, 'y' => -640, 'width' => 1240, 'height' => 1420, 'content' => ['text' => 'Pick a hero here']],
                ['type' => 'block_hero', 'x' => -1640, 'y' => -580, 'content' => ['hero' => 'Jaina']],
                ['type' => 'global_hero_win_rate', 'x' => -1160, 'y' => -580, 'width' => 720, 'filters' => ['arrow' => ['heroes']]],
                ['type' => 'global_hero_pick_rate', 'x' => -1160, 'y' => -350, 'width' => 720, 'filters' => ['arrow' => ['heroes']]],
                ['type' => 'global_talents_builds', 'x' => -1640, 'y' => -110, 'width' => 1200, 'filters' => ['arrow' => ['hero']]],

                ['type' => 'text', 'x' => -240, 'y' => -820, 'width' => 1900, 'height' => 50, 'content' => ['text' => 'Arrows pass a pick, or a result', 'size' => 'xl', 'bold' => true]],
                ['type' => 'text', 'x' => -240, 'y' => -765, 'width' => 1900, 'height' => 110, 'content' => ['text' => 'Draw an arrow from the picker to each card. A card can pass on its own result too: click another build in the list, and Selected Build follows. A group only shares its pickers.', 'color' => 'soft']],
                ['type' => 'block_hero', 'x' => -240, 'y' => -580, 'content' => ['hero' => 'Jaina']],
                ['type' => 'global_hero_win_rate', 'x' => 240, 'y' => -580, 'width' => 720, 'filters' => ['arrow' => ['heroes']]],
                ['type' => 'global_hero_pick_rate', 'x' => 240, 'y' => -350, 'width' => 720, 'filters' => ['arrow' => ['heroes']]],
                ['type' => 'global_talents_builds', 'x' => -240, 'y' => -110, 'width' => 1200, 'filters' => ['arrow' => ['hero']]],
                ['type' => 'global_talent_builder_selected', 'x' => 1100, 'y' => -110],
            ],
            'arrows' => [[9, 10, 'hero'], [9, 11, 'hero'], [9, 12, 'hero', ['bottom', 'top']], [12, 13, 'build']],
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
                // The picker in the middle and the cards above and below it, so no arrow runs behind one
                ['type' => 'block_player_top', 'x' => -983, 'y' => -221],
                ['type' => 'note', 'x' => -1300, 'y' => -241, 'content' => ['text' => 'Pick a player and filters here. The arrows pass them to every card.', 'size' => 'sm']],
                ['type' => 'profile_overview_panel', 'x' => -1613, 'y' => -1480, 'width' => 762, 'height' => 959, 'filters' => $onPage],
                ['type' => 'profile_mmr_panel', 'x' => -731, 'y' => -994, 'width' => 1065, 'height' => 473, 'filters' => $onPage],
                ['type' => 'profile_roles_panel', 'x' => 454, 'y' => -982, 'width' => 520, 'height' => 461, 'filters' => $onPage],
                ['type' => 'profile_party_panel', 'x' => 1094, 'y' => -982, 'width' => 520, 'height' => 461, 'filters' => $onPage],
                ['type' => 'profile_sl_rank_panel', 'x' => -1960, 'y' => 249, 'width' => 889, 'height' => 630, 'filters' => $onPage],
                ['type' => 'profile_matches_panel', 'x' => -951, 'y' => 249, 'width' => 1901, 'filters' => $onPage],
                ['type' => 'profile_weekday_panel', 'x' => 1070, 'y' => 249, 'width' => 889, 'height' => 630, 'filters' => $onPage],
                // The page they make up, behind them; last, as the arrows go by the cards' order
                ['type' => 'background', 'x' => -2020, 'y' => -1540, 'width' => 4040, 'height' => 3081],
            ],
            'arrows' => array_map(fn ($to) => [0, $to, 'group', $to < 6 ? ['top', 'bottom'] : ['bottom', 'top'], ['color' => 'teal', 'width' => 'lg']], range(2, 8)),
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
                ['type' => 'text', 'x' => -954, 'y' => 532, 'width' => 1910, 'height' => 26, 'content' => [
                    'text' => 'Heroes Profile uses data from the Heroes Profile API, a Heroes of the Storm replay database built from user-uploaded replays. So far, Heroes Profile has pulled {Total replays} replays into its dataset, up to and including patch {Latest patch} and games played through {Latest game}.',
                    'values' => [['name' => 'Total replays', 'site' => 'replays'], ['name' => 'Latest patch', 'site' => 'patch'], ['name' => 'Latest game', 'site' => 'last_game']],
                    'color' => 'white', 'size' => 'sm',
                ]],
                ['type' => 'text', 'x' => -954, 'y' => 561, 'width' => 1910, 'height' => 26, 'content' => [
                    'text' => 'For more information on the Heroes Profile API, visit https://www.heroesprofile.com/Api', 'color' => 'white', 'size' => 'sm',
                ]],
            ],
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
            // From another top, for a page of its own
            'takes' => ['player'],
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
