<?php

// View-only example boards at /Dashboard/Examples, which opens on the first; ?board=workflow for another.
// Each is there in two styles, and a switch goes between them: manual looks like the site, with groups round what shares a
// pick; workflow has pickers and arrows, spread out so they can be followed. A user can save a copy of either to their own boards. Each page is one of config/dashboard.php's blueprints.
//   x, y            where the blueprint's middle goes
//   path            its address, if it's one of the site's pages: links to it on the board go to it here. With {battletag}, {blizz_id} and {region}, the
//                   link's player is put on that page too
//                   A list if it has several addresses; {replay_id} is a match to show. With ?tournament=main, only that one
//   top             the blueprint's card links to it are about, by index, for a page with no page top
//   width, height   the area it takes, from the middle; the first page is what the board opens on
//   parts           its cards that are pages of their own (a league's sections, and Analytics'), by index, with their addresses
//   section         the part of the site it's in, for the board's map: it joins Home to each, and each to its pages. The page or
//                   group of the same name stands for it; a page without one joins Home itself
//   view            how far down from its top its spot shows, for a page too tall to read whole
// groups            areas around several pages: the player pages' has them all show the player picked on the first
// follow            pages in a row whose tops each pass their player to the next one's
$boards = [
    'manual' => [
        'name' => 'Heroes Profile',
        'pages' => [
            'home_page' => ['name' => 'Home', 'path' => '/', 'x' => 0, 'y' => 0, 'width' => 2620, 'height' => 1500],
            'profile_page' => ['name' => 'Profile', 'section' => 'Player pages', 'path' => '/Player/{battletag}/{blizz_id}/{region}', 'x' => 3200, 'y' => 870, 'width' => 2620, 'height' => 3336, 'view' => 1330],
            // Tops level with the home page's and the profile's, at -683
            'player_heroes_page' => ['name' => 'Player Heroes', 'section' => 'Player pages', 'path' => '/Player/{battletag}/{blizz_id}/{region}/Hero', 'x' => 5960, 'y' => 2367, 'width' => 2620, 'height' => 6160, 'view' => 1330],
            'player_maps_page' => ['name' => 'Player Maps', 'section' => 'Player pages', 'path' => '/Player/{battletag}/{blizz_id}/{region}/Map', 'x' => 8720, 'y' => 42, 'width' => 2620, 'height' => 1510, 'view' => 1330],
            'player_roles_page' => ['name' => 'Player Roles', 'section' => 'Player pages', 'path' => '/Player/{battletag}/{blizz_id}/{region}/Role', 'x' => 11480, 'y' => -33, 'width' => 2620, 'height' => 1360, 'view' => 1330],
            'single_match_page' => ['name' => 'Single Match', 'section' => 'Player pages', 'path' => ['/Match/Single/{replay_id}', '/Player/{battletag}/{blizz_id}/{region}/Match/Latest'], 'top' => 1, 'x' => 11480, 'y' => 3552, 'width' => 2620, 'height' => 5010, 'view' => 1330],
            'player_party_page' => ['name' => 'Player Party', 'section' => 'Player pages', 'path' => '/Player/{battletag}/{blizz_id}/{region}/Party', 'x' => 14240, 'y' => 447, 'width' => 2620, 'height' => 2320, 'view' => 1330],
            'player_friend_foe_page' => ['name' => 'Friends and Foes', 'section' => 'Player pages', 'path' => '/Player/{battletag}/{blizz_id}/{region}/FriendFoe', 'x' => 17000, 'y' => 967, 'width' => 2620, 'height' => 3360, 'view' => 1330],
            'player_match_history_page' => ['name' => 'Match History', 'section' => 'Player pages', 'path' => '/Player/{battletag}/{blizz_id}/{region}/Match/History', 'x' => 19760, 'y' => 117, 'width' => 2620, 'height' => 1660, 'view' => 1330],
            'player_talents_page' => ['name' => 'Player Talents', 'section' => 'Player pages', 'path' => '/Player/{battletag}/{blizz_id}/{region}/Talents', 'x' => 22520, 'y' => 4242, 'width' => 2620, 'height' => 9910, 'view' => 1330],
            'player_matchups_page' => ['name' => 'Player Matchups', 'section' => 'Player pages', 'path' => '/Player/{battletag}/{blizz_id}/{region}/Matchups', 'x' => 25280, 'y' => 2492, 'width' => 2620, 'height' => 6410, 'view' => 1330],
            'player_mmr_page' => ['name' => 'Player MMR', 'section' => 'Player pages', 'path' => '/Player/{battletag}/{blizz_id}/{region}/MMR', 'x' => 28040, 'y' => 3617, 'width' => 2620, 'height' => 8660, 'view' => 1330],
            'player_awards_page' => ['name' => 'Player Awards', 'section' => 'Player pages', 'path' => '/Player/{battletag}/{blizz_id}/{region}/Awards', 'x' => 30800, 'y' => 367, 'width' => 2620, 'height' => 2160, 'view' => 1330],
            // The global pages, going left from the home page; each has filters of its own
            'global_hero_stats_page' => ['name' => 'Hero Stats', 'section' => 'Global Hero Stats', 'path' => '/Global/Hero', 'x' => -2760, 'y' => 2202, 'width' => 2620, 'height' => 5831, 'view' => 1330],
            'global_talents_page' => ['name' => 'Talent Stats', 'section' => 'Global Hero Stats', 'path' => ['/Global/Talents', '/Global/Talents/{hero}'], 'x' => -5520, 'y' => 885, 'width' => 2620, 'height' => 3196, 'view' => 1330],
            'global_talent_builder_page' => ['name' => 'Talent Builder', 'section' => 'Global Hero Stats', 'path' => ['/Global/Talents/Builder', '/Global/Talents/Builder/{hero}'], 'x' => -8280, 'y' => -37, 'width' => 2620, 'height' => 1353, 'view' => 1330],
            'global_maps_page' => ['name' => 'Map Stats', 'section' => 'Global Hero Stats', 'path' => ['/Global/Hero/Maps', '/Global/Hero/Maps/{hero}'], 'x' => -11040, 'y' => -37, 'width' => 2620, 'height' => 1353, 'view' => 1330],
            'global_matchups_page' => ['name' => 'Matchup Stats', 'section' => 'Global Hero Stats', 'path' => ['/Global/Matchups', '/Global/Matchups/{hero}'], 'x' => -13800, 'y' => -37, 'width' => 2620, 'height' => 1353, 'view' => 1330],
            'global_matchup_talents_page' => ['name' => 'Matchup Talent Stats', 'section' => 'Global Hero Stats', 'path' => ['/Global/Matchups/Talents', '/Global/Matchups/Talents/{hero}/{ally_enemy}'], 'x' => -16560, 'y' => -37, 'width' => 2620, 'height' => 1353, 'view' => 1330],
            'global_compositions_page' => ['name' => 'Compositional Stats', 'section' => 'Global Hero Stats', 'path' => '/Global/Compositions', 'x' => -19320, 'y' => 463, 'width' => 2620, 'height' => 2352, 'view' => 1330],
            'global_party_page' => ['name' => 'Party Stats', 'section' => 'Global Hero Stats', 'path' => '/Global/Party', 'x' => -22080, 'y' => -37, 'width' => 2620, 'height' => 1353, 'view' => 1330],
            'global_draft_page' => ['name' => 'Draft Stats', 'section' => 'Global Hero Stats', 'path' => ['/Global/Draft', '/Global/Draft/{hero}'], 'x' => -24840, 'y' => -37, 'width' => 2620, 'height' => 1353, 'view' => 1330],
            'global_leaderboard_page' => ['name' => 'Leaderboard', 'path' => '/Global/Leaderboard', 'x' => -27600, 'y' => 13878, 'width' => 2620, 'height' => 29183, 'view' => 1330],
            'global_hero_overview_page' => ['name' => 'Hero Overview', 'section' => 'Global Hero Stats', 'path' => '/Global/Hero/{hero}', 'x' => -30360, 'y' => 1750, 'width' => 2620, 'height' => 4927, 'view' => 1330],
            // Analytics, past the global pages: the viewer's own, or the sample
            'analytics_page' => ['name' => 'Analytics', 'path' => ['/Analytics', '/Analytics/{section}', '/Analytics/Match/History', '/Analytics/Match/Single/{replay_id}', '/Analytics/Match/Single/{replay_id}/{section}'], 'x' => -33120, 'y' => 1167, 'width' => 2620, 'height' => 3760, 'view' => 1330],
            // Esports, past Analytics: every league, then one team, division and player, empty until one is clicked
            'esports_home_page' => ['name' => 'Esports', 'section' => 'Esports', 'path' => '/Esports', 'x' => -35880, 'y' => -37, 'width' => 2620, 'height' => 1353, 'view' => 1330],
            'esports_ngs_page' => ['name' => 'NGS', 'section' => 'Esports', 'path' => '/Esports/NGS', 'x' => -38640, 'y' => -37, 'width' => 2620, 'height' => 1353, 'view' => 1330],
            'esports_ccl_page' => ['name' => 'CCL', 'section' => 'Esports', 'path' => '/Esports/CCL', 'x' => -41400, 'y' => -37, 'width' => 2620, 'height' => 1353, 'view' => 1330],
            'esports_masters_clash_page' => ['name' => 'Masters Clash', 'section' => 'Esports', 'path' => '/Esports/MastersClash', 'x' => -44160, 'y' => -37, 'width' => 2620, 'height' => 1353, 'view' => 1330],
            'esports_tournaments_page' => ['name' => 'Heroes International Tournaments', 'section' => 'Esports', 'path' => '/Esports/HeroesInternational', 'x' => -46920, 'y' => -37, 'width' => 2620, 'height' => 1353, 'view' => 1330],
            'esports_heroes_international_page' => ['name' => 'Heroes International', 'section' => 'Esports', 'path' => '/Esports/HeroesInternational?tournament=main', 'x' => -49680, 'y' => -37, 'width' => 2620, 'height' => 1353, 'view' => 1330],
            'esports_nations_cup_page' => ['name' => 'Nations Cup', 'section' => 'Esports', 'path' => '/Esports/HeroesInternational?tournament=nationscup', 'x' => -52440, 'y' => -37, 'width' => 2620, 'height' => 1353, 'view' => 1330],
            'esports_nutcup_page' => ['name' => 'NutCup', 'section' => 'Esports', 'path' => '/Esports/NutCup', 'x' => -55200, 'y' => -37, 'width' => 2620, 'height' => 1353, 'view' => 1330],
            'esports_other_page' => ['name' => 'HGC and More Esports', 'section' => 'Esports', 'path' => '/Esports/Other', 'x' => -57960, 'y' => 1117, 'width' => 2620, 'height' => 3660, 'view' => 1330],
            'esports_series_page' => ['name' => 'Esports Series', 'section' => 'Esports', 'path' => '/Esports/Other/{series}', 'x' => -60720, 'y' => -37, 'width' => 2620, 'height' => 1353, 'view' => 1330],
            'esports_team_page' => ['name' => 'Esports Team', 'section' => 'Esports', 'path' => ['/Esports/{esport}/Team/{team}', '/Esports/{esport}/Organization/{team}', '/Esports/Other/{series}/Team/{team}'], 'x' => -63480, 'y' => -37, 'width' => 2620, 'height' => 1353, 'view' => 1330],
            'esports_division_page' => ['name' => 'NGS Division', 'section' => 'Esports', 'path' => '/Esports/NGS/Division/{division}', 'x' => -66240, 'y' => -37, 'width' => 2620, 'height' => 1353, 'view' => 1330],
            'esports_player_page' => ['name' => 'Esports Player', 'section' => 'Esports', 'path' => ['/Esports/{esport}/Player/{battletag}/{blizz_id}', '/Esports/Other/{series}/Player/{battletag}/{blizz_id}'], 'x' => -69000, 'y' => -37, 'width' => 2620, 'height' => 1353, 'view' => 1330],
            'drafter_page' => ['name' => 'Drafter', 'section' => 'Tools', 'path' => '/Drafter', 'x' => -71760, 'y' => -37, 'width' => 2620, 'height' => 1353, 'view' => 1330],
            'match_search_page' => ['name' => 'Replay Search', 'section' => 'Tools', 'path' => '/Match/Search', 'x' => -74520, 'y' => -37, 'width' => 2620, 'height' => 1353, 'view' => 1330],
            'activity_graphs_page' => ['name' => 'Activity Graphs', 'section' => 'Tools', 'path' => '/Tools/Activity', 'x' => -77280, 'y' => 67, 'width' => 2620, 'height' => 1560, 'view' => 1330],
            'randomize_me_page' => ['name' => 'Randomize Me', 'section' => 'Tools', 'path' => '/Tools/RandomizeMe', 'x' => -80040, 'y' => -37, 'width' => 2620, 'height' => 1353, 'view' => 1330],
            'heroes_index_page' => ['name' => 'Heroes', 'section' => 'Heroes', 'path' => '/Heroes', 'x' => -82800, 'y' => -37, 'width' => 2620, 'height' => 1353, 'view' => 1330],
            'hero_page' => ['name' => 'Hero Page', 'section' => 'Heroes', 'path' => '/Heroes/{hero}', 'x' => -85560, 'y' => 217, 'width' => 2620, 'height' => 1860, 'view' => 1330],
        ],
        'groups' => [
            ['name' => 'Player pages', 'x' => 1860, 'y' => -763, 'width' => 30280, 'height' => 9990],
        ],
    ],
    'workflow' => [
        'name' => 'Heroes Profile',
        'pages' => [
            'home_workflow' => ['name' => 'Home', 'path' => '/', 'x' => -530, 'y' => 312, 'width' => 2280, 'height' => 1246],
            'profile_workflow' => ['name' => 'Profile', 'section' => 'Player pages', 'path' => '/Player/{battletag}/{blizz_id}/{region}', 'x' => 4920, 'y' => 599, 'width' => 7446, 'height' => 1820],
            // Their tops level with the profile's, at -221, so the arrows between them run straight
            'player_heroes_workflow' => ['name' => 'Player Heroes', 'section' => 'Player pages', 'path' => '/Player/{battletag}/{blizz_id}/{region}/Hero', 'x' => 10330, 'y' => 2799, 'width' => 2140, 'height' => 6220, 'view' => 1330],
            'player_maps_workflow' => ['name' => 'Player Maps', 'section' => 'Player pages', 'path' => '/Player/{battletag}/{blizz_id}/{region}/Map', 'x' => 13090, 'y' => 474, 'width' => 2140, 'height' => 1570, 'view' => 1330],
            'player_roles_workflow' => ['name' => 'Player Roles', 'section' => 'Player pages', 'path' => '/Player/{battletag}/{blizz_id}/{region}/Role', 'x' => 15850, 'y' => 399, 'width' => 2140, 'height' => 1420, 'view' => 1330],
            'player_party_workflow' => ['name' => 'Player Party', 'section' => 'Player pages', 'path' => '/Player/{battletag}/{blizz_id}/{region}/Party', 'x' => 18610, 'y' => 879, 'width' => 2140, 'height' => 2380, 'view' => 1330],
            'player_friend_foe_workflow' => ['name' => 'Friends and Foes', 'section' => 'Player pages', 'path' => '/Player/{battletag}/{blizz_id}/{region}/FriendFoe', 'x' => 21370, 'y' => 1399, 'width' => 2140, 'height' => 3420, 'view' => 1330],
            'player_match_history_workflow' => ['name' => 'Match History', 'section' => 'Player pages', 'path' => '/Player/{battletag}/{blizz_id}/{region}/Match/History', 'x' => 24130, 'y' => 549, 'width' => 2140, 'height' => 1720, 'view' => 1330],
            'player_talents_workflow' => ['name' => 'Player Talents', 'section' => 'Player pages', 'path' => '/Player/{battletag}/{blizz_id}/{region}/Talents', 'x' => 26890, 'y' => 4674, 'width' => 2140, 'height' => 9970, 'view' => 1330],
            'player_matchups_workflow' => ['name' => 'Player Matchups', 'section' => 'Player pages', 'path' => '/Player/{battletag}/{blizz_id}/{region}/Matchups', 'x' => 29650, 'y' => 2924, 'width' => 2140, 'height' => 6470, 'view' => 1330],
            'player_mmr_workflow' => ['name' => 'Player MMR', 'section' => 'Player pages', 'path' => '/Player/{battletag}/{blizz_id}/{region}/MMR', 'x' => 32410, 'y' => 4049, 'width' => 2140, 'height' => 8720, 'view' => 1330],
            'player_awards_workflow' => ['name' => 'Player Awards', 'section' => 'Player pages', 'path' => '/Player/{battletag}/{blizz_id}/{region}/Awards', 'x' => 35170, 'y' => 799, 'width' => 2140, 'height' => 2220, 'view' => 1330],
            'single_match_workflow' => ['name' => 'Single Match', 'section' => 'Player pages', 'path' => ['/Match/Single/{replay_id}', '/Player/{battletag}/{blizz_id}/{region}/Match/Latest'], 'top' => 0, 'x' => 37930, 'y' => 2224, 'width' => 2140, 'height' => 5070, 'view' => 1330],
            // The global pages, going left from the profile; each has filters of its own
            'global_hero_stats_workflow' => ['name' => 'Hero Stats', 'section' => 'Global Hero Stats', 'path' => '/Global/Hero', 'x' => -3360, 'y' => 2699, 'width' => 2140, 'height' => 6021, 'view' => 1330],
            'global_talents_workflow' => ['name' => 'Talent Stats', 'section' => 'Global Hero Stats', 'path' => ['/Global/Talents', '/Global/Talents/{hero}'], 'x' => -6120, 'y' => 1382, 'width' => 2140, 'height' => 3386, 'view' => 1330],
            'global_talent_builder_workflow' => ['name' => 'Talent Builder', 'section' => 'Global Hero Stats', 'path' => ['/Global/Talents/Builder', '/Global/Talents/Builder/{hero}'], 'x' => -8880, 'y' => 460, 'width' => 2140, 'height' => 1543, 'view' => 1330],
            'global_maps_workflow' => ['name' => 'Map Stats', 'section' => 'Global Hero Stats', 'path' => ['/Global/Hero/Maps', '/Global/Hero/Maps/{hero}'], 'x' => -11640, 'y' => 460, 'width' => 2140, 'height' => 1543, 'view' => 1330],
            'global_matchups_workflow' => ['name' => 'Matchup Stats', 'section' => 'Global Hero Stats', 'path' => ['/Global/Matchups', '/Global/Matchups/{hero}'], 'x' => -14400, 'y' => 460, 'width' => 2140, 'height' => 1543, 'view' => 1330],
            'global_matchup_talents_workflow' => ['name' => 'Matchup Talent Stats', 'section' => 'Global Hero Stats', 'path' => ['/Global/Matchups/Talents', '/Global/Matchups/Talents/{hero}/{ally_enemy}'], 'x' => -17160, 'y' => 460, 'width' => 2140, 'height' => 1543, 'view' => 1330],
            'global_compositions_workflow' => ['name' => 'Compositional Stats', 'section' => 'Global Hero Stats', 'path' => '/Global/Compositions', 'x' => -19920, 'y' => 960, 'width' => 2140, 'height' => 2542, 'view' => 1330],
            'global_party_workflow' => ['name' => 'Party Stats', 'section' => 'Global Hero Stats', 'path' => '/Global/Party', 'x' => -22680, 'y' => 460, 'width' => 2140, 'height' => 1543, 'view' => 1330],
            'global_draft_workflow' => ['name' => 'Draft Stats', 'section' => 'Global Hero Stats', 'path' => ['/Global/Draft', '/Global/Draft/{hero}'], 'x' => -25440, 'y' => 460, 'width' => 2140, 'height' => 1543, 'view' => 1330],
            'global_leaderboard_workflow' => ['name' => 'Leaderboard', 'path' => '/Global/Leaderboard', 'x' => -28200, 'y' => 14375, 'width' => 2140, 'height' => 29373, 'view' => 1330],
            'global_hero_overview_workflow' => ['name' => 'Hero Overview', 'section' => 'Global Hero Stats', 'path' => '/Global/Hero/{hero}', 'x' => -30960, 'y' => 2247, 'width' => 2140, 'height' => 5117, 'view' => 1330],
            // Analytics, past the global pages: every section at once
            'analytics_workflow' => ['name' => 'Analytics', 'path' => ['/Analytics', '/Analytics/Match/Single/{replay_id}'], 'x' => -43050, 'y' => 3169, 'width' => 2620, 'height' => 6960, 'view' => 1330, 'parts' => [
                1 => ['name' => 'Analytics: Deaths', 'path' => ['/Analytics/Deaths', '/Analytics/Match/Single/{replay_id}/Deaths']],
                2 => ['name' => 'Analytics: Map & Positions', 'path' => ['/Analytics/Map', '/Analytics/Match/Single/{replay_id}/Map']],
                3 => ['name' => 'Analytics: Positioning', 'path' => ['/Analytics/Positioning', '/Analytics/Match/Single/{replay_id}/Positioning']],
                4 => ['name' => 'Analytics: Objectives & Bosses', 'path' => ['/Analytics/Objectives', '/Analytics/Match/Single/{replay_id}/Objectives']],
                5 => ['name' => 'Analytics: Timelines & Objectives', 'path' => ['/Analytics/Timelines', '/Analytics/Match/Single/{replay_id}/Timelines']],
                6 => ['name' => 'Analytics: Activity', 'path' => ['/Analytics/Activity', '/Analytics/Match/Single/{replay_id}/Activity']],
                7 => ['name' => 'Analytics: Sessions', 'path' => '/Analytics/Sessions'],
                8 => ['name' => 'Analytics: Coaching', 'path' => ['/Analytics/Coaching', '/Analytics/Match/Single/{replay_id}/Coaching']],
                9 => ['name' => 'Analytics: Party', 'path' => '/Analytics/Stacks'],
                10 => ['name' => 'Analytics: Match History', 'path' => '/Analytics/Match/History'],
            ]],
            // Esports, past Analytics: each league with every section at once
            'esports_home_workflow' => ['name' => 'Esports', 'section' => 'Esports', 'path' => '/Esports', 'x' => -55110, 'y' => 460, 'width' => 2140, 'height' => 1543, 'view' => 1330],
            'esports_ngs_workflow' => ['name' => 'NGS', 'section' => 'Esports', 'path' => '/Esports/NGS', 'x' => -64050, 'y' => 2969, 'width' => 2620, 'height' => 6560, 'view' => 1330, 'parts' => [
                1 => ['name' => 'NGS: Standings', 'path' => '/Esports/NGS?tab=standings'],
                2 => ['name' => 'NGS: Divisions', 'path' => '/Esports/NGS?tab=divisions'],
                3 => ['name' => 'NGS: Teams', 'path' => '/Esports/NGS?tab=teams'],
                4 => ['name' => 'NGS: Player Search', 'path' => '/Esports/NGS?tab=playerSearch'],
                5 => ['name' => 'NGS: Recent Matches', 'path' => '/Esports/NGS?tab=recentMatches'],
                6 => ['name' => 'NGS: Overall Hero Stats', 'path' => '/Esports/NGS?tab=overallHeroStats'],
                7 => ['name' => 'NGS: Overall Talent Stats', 'path' => '/Esports/NGS?tab=overallTalentStats'],
            ]],
            'esports_ccl_workflow' => ['name' => 'CCL', 'section' => 'Esports', 'path' => '/Esports/CCL', 'x' => -76110, 'y' => 2969, 'width' => 2620, 'height' => 6560, 'view' => 1330, 'parts' => [
                1 => ['name' => 'CCL: Organizations', 'path' => '/Esports/CCL?tab=organizations'],
                2 => ['name' => 'CCL: Recent Matches', 'path' => '/Esports/CCL?tab=recentMatches'],
                3 => ['name' => 'CCL: Overall Hero Stats', 'path' => '/Esports/CCL?tab=overallHeroStats'],
                4 => ['name' => 'CCL: Overall Talent Stats', 'path' => '/Esports/CCL?tab=overallTalentStats'],
            ]],
            'esports_masters_clash_workflow' => ['name' => 'Masters Clash', 'section' => 'Esports', 'path' => '/Esports/MastersClash', 'x' => -85050, 'y' => 2969, 'width' => 2620, 'height' => 6560, 'view' => 1330, 'parts' => [
                1 => ['name' => 'Masters Clash: Teams', 'path' => '/Esports/MastersClash?tab=teams'],
                2 => ['name' => 'Masters Clash: Recent Matches', 'path' => '/Esports/MastersClash?tab=recentMatches'],
                3 => ['name' => 'Masters Clash: Overall Hero Stats', 'path' => '/Esports/MastersClash?tab=overallHeroStats'],
                4 => ['name' => 'Masters Clash: Overall Talent Stats', 'path' => '/Esports/MastersClash?tab=overallTalentStats'],
            ]],
            'esports_tournaments_workflow' => ['name' => 'Heroes International Tournaments', 'section' => 'Esports', 'path' => '/Esports/HeroesInternational', 'x' => -90870, 'y' => 460, 'width' => 2140, 'height' => 1543, 'view' => 1330],
            'esports_heroes_international_workflow' => ['name' => 'Heroes International', 'section' => 'Esports', 'path' => '/Esports/HeroesInternational?tournament=main', 'x' => -96690, 'y' => 2969, 'width' => 2620, 'height' => 6560, 'view' => 1330, 'parts' => [
                1 => ['name' => 'Heroes International: Teams', 'path' => '/Esports/HeroesInternational?tournament=main&tab=teams'],
                2 => ['name' => 'Heroes International: Recent Matches', 'path' => '/Esports/HeroesInternational?tournament=main&tab=recentMatches'],
                3 => ['name' => 'Heroes International: Overall Hero Stats', 'path' => '/Esports/HeroesInternational?tournament=main&tab=overallHeroStats'],
                4 => ['name' => 'Heroes International: Overall Talent Stats', 'path' => '/Esports/HeroesInternational?tournament=main&tab=overallTalentStats'],
            ]],
            'esports_nations_cup_workflow' => ['name' => 'Nations Cup', 'section' => 'Esports', 'path' => '/Esports/HeroesInternational?tournament=nationscup', 'x' => -105630, 'y' => 2969, 'width' => 2620, 'height' => 6560, 'view' => 1330, 'parts' => [
                1 => ['name' => 'Nations Cup: Teams', 'path' => '/Esports/HeroesInternational?tournament=nationscup&tab=teams'],
                2 => ['name' => 'Nations Cup: Recent Matches', 'path' => '/Esports/HeroesInternational?tournament=nationscup&tab=recentMatches'],
                3 => ['name' => 'Nations Cup: Overall Hero Stats', 'path' => '/Esports/HeroesInternational?tournament=nationscup&tab=overallHeroStats'],
                4 => ['name' => 'Nations Cup: Overall Talent Stats', 'path' => '/Esports/HeroesInternational?tournament=nationscup&tab=overallTalentStats'],
            ]],
            'esports_nutcup_workflow' => ['name' => 'NutCup', 'section' => 'Esports', 'path' => '/Esports/NutCup', 'x' => -112490, 'y' => 2969, 'width' => 2620, 'height' => 6560, 'view' => 1330, 'parts' => [
                1 => ['name' => 'NutCup: Overall Hero Stats', 'path' => '/Esports/NutCup?tab=overallHeroStats'],
                2 => ['name' => 'NutCup: Overall Talent Stats', 'path' => '/Esports/NutCup?tab=overallTalentStats'],
            ]],
            'esports_other_workflow' => ['name' => 'HGC and More Esports', 'section' => 'Esports', 'path' => '/Esports/Other', 'x' => -116230, 'y' => 1614, 'width' => 2140, 'height' => 3850, 'view' => 1330],
            'esports_series_workflow' => ['name' => 'Esports Series', 'section' => 'Esports', 'path' => '/Esports/Other/{series}', 'x' => -123090, 'y' => 2969, 'width' => 2620, 'height' => 6560, 'view' => 1330, 'parts' => [
                1 => ['name' => 'Esports Series: Teams', 'path' => '/Esports/Other/{series}?tab=teams'],
                2 => ['name' => 'Esports Series: Recent Matches', 'path' => '/Esports/Other/{series}?tab=recentMatches'],
                3 => ['name' => 'Esports Series: Players', 'path' => '/Esports/Other/{series}?tab=players'],
                4 => ['name' => 'Esports Series: Overall Hero Stats', 'path' => '/Esports/Other/{series}?tab=overallHeroStats'],
                5 => ['name' => 'Esports Series: Overall Talent Stats', 'path' => '/Esports/Other/{series}?tab=overallTalentStats'],
            ]],
            'esports_team_workflow' => ['name' => 'Esports Team', 'section' => 'Esports', 'path' => ['/Esports/{esport}/Team/{team}', '/Esports/{esport}/Organization/{team}', '/Esports/Other/{series}/Team/{team}'], 'x' => -129950, 'y' => 460, 'width' => 2140, 'height' => 1543, 'view' => 1330],
            'esports_division_workflow' => ['name' => 'NGS Division', 'section' => 'Esports', 'path' => '/Esports/NGS/Division/{division}', 'x' => -132650, 'y' => 460, 'width' => 2140, 'height' => 1543, 'view' => 1330],
            'esports_player_workflow' => ['name' => 'Esports Player', 'section' => 'Esports', 'path' => ['/Esports/{esport}/Player/{battletag}/{blizz_id}', '/Esports/Other/{series}/Player/{battletag}/{blizz_id}'], 'x' => -135350, 'y' => 460, 'width' => 2140, 'height' => 1543, 'view' => 1330],
            'drafter_workflow' => ['name' => 'Drafter', 'section' => 'Tools', 'path' => '/Drafter', 'x' => -138050, 'y' => 719, 'width' => 2340, 'height' => 2060, 'view' => 1330],
            'match_search_workflow' => ['name' => 'Replay Search', 'section' => 'Tools', 'path' => '/Match/Search', 'x' => -140850, 'y' => 460, 'width' => 2140, 'height' => 1543, 'view' => 1330],
            'activity_graphs_workflow' => ['name' => 'Activity Graphs', 'section' => 'Tools', 'path' => '/Tools/Activity', 'x' => -143550, 'y' => 564, 'width' => 2140, 'height' => 1750, 'view' => 1330],
            'randomize_me_workflow' => ['name' => 'Randomize Me', 'section' => 'Tools', 'path' => '/Tools/RandomizeMe', 'x' => -146250, 'y' => 460, 'width' => 2140, 'height' => 1543, 'view' => 1330],
            'heroes_index_workflow' => ['name' => 'Heroes', 'section' => 'Heroes', 'path' => '/Heroes', 'x' => -148950, 'y' => 460, 'width' => 2140, 'height' => 1543, 'view' => 1330],
            'hero_workflow' => ['name' => 'Hero Page', 'section' => 'Heroes', 'path' => '/Heroes/{hero}', 'x' => -152700, 'y' => 769, 'width' => 2620, 'height' => 2160, 'view' => 1330, 'parts' => [
                1 => ['name' => 'Hero Page: About', 'path' => '/Heroes/{hero}?tab=about'],
                2 => ['name' => 'Hero Page: Abilities', 'path' => '/Heroes/{hero}?tab=abilities'],
                3 => ['name' => 'Hero Page: Talents', 'path' => '/Heroes/{hero}?tab=talents'],
            ]],
        ],
        'follow' => ['profile_workflow', 'player_heroes_workflow', 'player_maps_workflow', 'player_roles_workflow', 'player_party_workflow', 'player_friend_foe_workflow', 'player_match_history_workflow', 'player_talents_workflow', 'player_matchups_workflow', 'player_mmr_workflow', 'player_awards_workflow', 'single_match_workflow'],
    ],
    // Shows both ways side by side, so it has no second style
    'link-cards' => [
        'name' => 'Two Ways to Link Cards',
        'one_style' => true,
        'pages' => [
            'link_cards' => ['name' => 'Two Ways to Link Cards', 'x' => 0, 'y' => 0, 'width' => 3440, 'height' => 3300, 'view' => 1540],
        ],
    ],
    'bad-map-analysis' => [
        'name' => 'Player Bad Map Analysis',
        'pages' => [
            'bad_map_analysis' => ['name' => 'Player Bad Map Analysis', 'x' => 0, 'y' => 0, 'width' => 3640, 'height' => 2450],
        ],
    ],
    'hero-on-map' => [
        'name' => 'Should I Play This Hero on This Map?',
        'pages' => [
            'hero_on_map' => ['name' => 'Should I Play This Hero on This Map?', 'x' => 0, 'y' => 0, 'width' => 2860, 'height' => 3240],
        ],
    ],
    'patch-changes' => [
        'name' => 'What Changed This Patch',
        'pages' => [
            'patch_changes' => ['name' => 'What Changed This Patch', 'x' => 0, 'y' => 0, 'width' => 3180, 'height' => 3060],
        ],
    ],
    'build-lab' => [
        'name' => 'Build Lab',
        'pages' => [
            'build_lab' => ['name' => 'Build Lab', 'x' => 0, 'y' => 0, 'width' => 6200, 'height' => 5425, 'view' => 3000],
        ],
    ],
    'rank-gap' => [
        'name' => 'Low Ranks Against Master',
        'pages' => [
            'rank_gap' => ['name' => 'Low Ranks Against Master', 'x' => 0, 'y' => 0, 'width' => 4470, 'height' => 3180],
        ],
    ],
    'fair-matchmaking' => [
        'name' => 'Is Matchmaking Fair?',
        'pages' => [
            'fair_matchmaking' => ['name' => 'Is Matchmaking Fair?', 'x' => 0, 'y' => 0, 'width' => 4260, 'height' => 8265, 'view' => 2000],
        ],
    ],
    'worth-learning' => [
        'name' => 'Is This Hero Worth Learning?',
        'pages' => [
            'worth_learning' => ['name' => 'Is This Hero Worth Learning?', 'x' => 0, 'y' => 0, 'width' => 2940, 'height' => 2800],
        ],
    ],
    'mmr-rank-overview' => [
        'name' => 'Player MMR and Rank Overview',
        'pages' => [
            'mmr_rank_overview' => ['name' => 'Player MMR and Rank Overview', 'x' => 0, 'y' => 0, 'width' => 4130, 'height' => 13280, 'view' => 3100],
        ],
    ],
    'scout-team' => [
        'name' => 'Scout a Team',
        'pages' => [
            'scout_team' => ['name' => 'Scout a Team', 'x' => 0, 'y' => 0, 'width' => 5440, 'height' => 3030],
        ],
    ],
    'tonight' => [
        'name' => 'Who Plays What Tonight?',
        'pages' => [
            'tonight' => ['name' => 'Who Plays What Tonight?', 'x' => 0, 'y' => 0, 'width' => 4950, 'height' => 2660],
        ],
    ],
    'player-hero-loss-review' => [
        'name' => 'Player Hero Loss Review',
        'pages' => [
            'player_hero_loss_review' => ['name' => 'Player Hero Loss Review', 'x' => 0, 'y' => 0, 'width' => 2900, 'height' => 1820],
        ],
    ],
    'hero-skill-review' => [
        'name' => 'Player Hero Skill Review',
        'pages' => [
            'hero_skill_review' => ['name' => 'Player Hero Skill Review', 'x' => 0, 'y' => 0, 'width' => 5220, 'height' => 4780, 'view' => 2500],
        ],
    ],
    'ngs-scouting' => [
        'name' => 'NGS Scouting',
        'pages' => [
            'ngs_scouting' => ['name' => 'NGS Scouting', 'x' => 0, 'y' => 0, 'width' => 4640, 'height' => 3000],
        ],
    ],
    'rivals' => [
        'name' => 'Who\'s Better?',
        'pages' => [
            'rivals' => ['name' => 'Who\'s Better?', 'x' => 0, 'y' => 0, 'width' => 5760, 'height' => 2280],
        ],
    ],
    // Nothing in it is passed on by arrows, so it has one style
    'friend-tracker' => [
        'name' => 'Friend Tracker',
        'one_style' => true,
        'pages' => [
            'friend_tracker' => ['name' => 'Friend Tracker', 'x' => 0, 'y' => 0, 'width' => 3860, 'height' => 2120, 'view' => 1700],
        ],
    ],
    'duo' => [
        'name' => 'What Should We Play Together?',
        'pages' => [
            'duo' => ['name' => 'What Should We Play Together?', 'x' => 0, 'y' => 0, 'width' => 4620, 'height' => 3120, 'view' => 1960],
        ],
    ],
];

// The two styles: the site's has a board of its own for each, an example's manual one is its blueprint's '_manual'.
// A board with one style has no twin, and is listed with either
$styles = [
    'manual' => $boards['manual'] + ['style' => 'manual', 'twin' => 'workflow'],
    'workflow' => $boards['workflow'] + ['style' => 'workflow', 'twin' => 'manual'],
];
// The sections of the list of boards, in this order; the boards in each go by name
$sections = [
    'Start Here' => ['link-cards'],
    'Improve Your Play' => ['bad-map-analysis', 'player-hero-loss-review', 'hero-skill-review', 'mmr-rank-overview'],
    'Pick a Hero or Build' => ['hero-on-map', 'worth-learning', 'build-lab'],
    'Play With Friends' => ['tonight', 'duo', 'rivals', 'friend-tracker'],
    'Know Your Opponents' => ['scout-team', 'ngs-scouting'],
    'State of the Game' => ['patch-changes', 'rank-gap', 'fair-matchmaking'],
];
// The examples in the public list (App\Support\ExampleBoards), the top one first: its tags (config/dashboard.php's publish), and the
// cards its row shows, as in config/dashboard_steps.php. Each is one row with both styles, which opens on the manual one
$public = [
    'fair-matchmaking' => [['matchmaking', 'party_play', 'data_deep_dive'], ['Who You Face, by Party Size', 'How Often a Solo Player Wins', 'Win Rate by Rank and Party Size']],
    'build-lab' => [['talent_builds', 'build_theorycrafting', 'hero_guide'], ['HP Algorithm Builds', 'Popular Builds']],
    'patch-changes' => [['patch_changes', 'meta', 'balance'], ['Biggest Risers', 'Biggest Fallers']],
    'tonight' => [['party_play', 'team_comps', 'drafting'], ['profile_tank_win_rate', 'profile_bruiser_win_rate', 'profile_healer_win_rate']],
    'mmr-rank-overview' => [['mmr_and_ranks', 'climbing', 'player_review'], ['profile_mmr_panel', 'profile_sl_rank_panel', 'profile_weekday_panel']],
    'bad-map-analysis' => [['player_review', 'map_guide', 'climbing'], ['Best Heroes on This Map', 'Your Heroes on This Map']],
    'player-hero-loss-review' => [['player_review', 'climbing'], ['Heroes You Lose Most On']],
    'hero-skill-review' => [['hero_guide', 'player_review', 'climbing'], ['global_hero_win_rate', 'global_hero_pick_rate', 'Does Practice Pay Off?']],
    'hero-on-map' => [['drafting', 'map_guide', 'counters_and_matchups'], ['This Hero on This Map', 'Best Heroes on This Map']],
    'worth-learning' => [['hero_comparison', 'hero_guide', 'new_players'], ['Win Rate by Hero Level', 'Win Rate by Hero Level#2']],
    // Its other cards wait for a friend to be picked
    'duo' => [['synergies_and_duos', 'friends_and_rivals', 'party_play'], ['global_matchups_ally']],
    'rivals' => [['friends_and_rivals', 'player_review'], ['player_mmr_current', 'profile_win_rate', 'profile_kda']],
    // Its list is the viewer's own, and its matches are a whole page
    'friend-tracker' => [['friends_and_rivals', 'tools'], []],
    'scout-team' => [['scouting', 'bans', 'team'], ['player_mmr_current', 'Most Played Heroes']],
    'ngs-scouting' => [['esports', 'scouting', 'drafting'], ['ngs_scouting_report_body#2', 'ngs_scouting_report_body#3']],
    'rank-gap' => [['mmr_and_ranks', 'meta', 'balance'], ['Better in Bronze and Silver', 'Better in Master']],
    'link-cards' => [['new_players', 'tools'], ['global_hero_win_rate', 'global_hero_pick_rate', 'Highest Win Rates']],
];
foreach ($styles as $key => $board) {
    $styles[$key]['label'] = array_key_first($sections);
}
$labels = [];
foreach ($sections as $label => $keys) {
    $labels += array_fill_keys($keys, $label);
}
foreach (array_replace($labels, array_diff_key($boards, $styles)) as $key => $board) {
    $board['label'] = $labels[$key];
    if (isset($board['one_style'])) {
        $styles[$key] = $board + ['style' => 'manual', 'twin' => null];

        continue;
    }
    $name = array_key_first($board['pages']);
    $page = ['name' => $board['name'], 'view' => 1330];
    // Three pages wide, so it opens on all of it. The player clicked, after the background
    if (isset($board['pages'][$name]['parts'])) {
        unset($page['view']);
        $page['parts'] = [11 => $board['pages'][$name]['parts'][7]];
    }
    $styles["{$key}-manual"] = ['name' => $board['name'], 'label' => $board['label'], 'pages' => ["{$name}_manual" => $page], 'style' => 'manual', 'twin' => $key];
    $styles[$key] = $board + ['style' => 'workflow', 'twin' => "{$key}-manual"];
}

foreach (array_keys($public) as $place => $key) {
    [$tags, $cards] = $public[$key];
    $styles[isset($styles["{$key}-manual"]) ? "{$key}-manual" : $key]['public'] = ['place' => $place, 'tags' => $tags, 'cards' => $cards];
}

return $styles;
