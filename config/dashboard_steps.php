<?php

// The example boards' instructions, by their blueprint in config/dashboard.php: each step's text, and the cards it's about
// (DashboardController's stepCards): a card's type, recipe name or text; '#2' for the second of them, '#all' for all, or a list of these.
// A step about a picker has it in the step. A board with separate parts has a list of steps for each, beside that part.
$filters = 'Pick the player at the top. The game types here go to every card. Seasons and dates are in the filters on the board, and only change the player\'s own games.';
$analytics = 'See what goes wrong in your own Analytics games there, beside everyone\'s.';
$draft = 'Pick the enemies in your draft, to see how your hero does against each.';

return [
    'link_cards' => [
        [
            ['The left side is a group. Pick a hero here, and every card in the group follows.', 'block_hero'],
            ['These cards are only in the group. Nothing else links them.', 'global_talents_builds'],
        ],
        [
            ['The right side uses arrows. This picker sends its hero to the cards its arrows go to.', 'block_hero#2'],
            ['Click another build in this list.', 'global_talents_builds#2'],
            ['The build you clicked shows here. Only an arrow can pass on a card\'s result; a group only shares its pickers.', 'global_talent_builder_selected'],
        ],
    ],
    'link_cards_manual' => [
        ['Pick a hero. Every card in the group follows it.', 'block_hero'],
        ['See its win rate and pick rate.', 'global_hero_win_rate'],
        ['See its builds. Press Workflow at the bottom for the other way to link cards: arrows.', 'global_talents_builds'],
    ],

    'worst_map' => [
        [
            [$filters, 'block_player_top'],
            ['Read which maps you fall furthest behind everyone on. The first one is picked; click another to change it.', 'Your Worst Maps'],
            ['Click a hero that does well on that map.', 'Best Heroes on This Map'],
            ['Or click one of your own heroes there.', 'Your Heroes on This Map'],
            ['Click a build for that hero.', 'Builds to Play'],
            ['Copy the build from here.', 'global_talent_builder_selected'],
        ],
        [
            [$analytics, 'Why do you lose there?'],
        ],
    ],
    'worst_map_manual' => [
        [$filters, 'block_player_top'],
        ['Read which maps you fall furthest behind everyone on.', 'Your Worst Maps'],
        ['Pick the worst one.', 'block_map'],
        ['See who does well there, for everyone.', 'Best Heroes on This Map'],
        ['See how your own heroes do there.', 'Your Heroes on This Map'],
        ['Pick a hero from either list.', 'block_hero'],
        ['Choose a build for it.', 'Builds to Play'],
        [$analytics, 'Why do you lose there?'],
    ],

    'hero_on_map' => [
        [$filters, 'block_player_top'],
        ['Pick the map.', 'block_map'],
        ['Pick the hero you want to play.', 'block_hero'],
        ['Is the hero good on this map?', 'This Hero on This Map'],
        ['Are you good on it there? Look at the games beside the win rate: yours can be few.', 'You on This Hero and Map'],
        ['Click a build to see it in full.', 'Builds to Play'],
        ['If the hero is a bad pick, find a better one here.', 'Best Heroes on This Map'],
        ['Or one of your own.', 'Your Best Heroes on This Map'],
        [$draft, ['block_hero#2', 'block_hero#3', 'block_hero#4']],
        ['How your hero does against them.', 'global_matchups_enemy'],
    ],
    'hero_on_map_manual' => [
        [$filters, 'block_player_top'],
        ['Pick the map.', 'block_map'],
        ['Pick the hero you want to play.', 'block_hero'],
        ['Is the hero good on this map?', 'This Hero on This Map'],
        ['Are you good on it there? Look at the games beside the win rate: yours can be few.', 'You on This Hero and Map'],
        ['Choose a build.', 'Builds to Play'],
        [$draft, ['block_hero#2', 'block_hero#3', 'block_hero#4']],
        ['How your hero does against them.', 'global_matchups_enemy'],
        ['If the hero is a bad pick, find a better one here.', 'Best Heroes on This Map'],
        ['Or one of your own.', 'Your Best Heroes on This Map'],
    ],

    'patch_changes' => [
        ['Pick the game types you play.', 'block_game_type'],
        ['See who wins more since the patch. Click a hero to follow it.', 'Biggest Risers'],
        ['See who wins less.', 'Biggest Fallers'],
        ['See who people play more now.', 'Played More Now'],
        ['See the clicked hero\'s win rate patch by patch, beside the list you clicked it in.', 'Win Rate by Patch'],
        ['Click one of its builds on the new patch to see it in full.', 'Popular Builds This Patch'],
    ],
    'patch_changes_manual' => [
        ['Pick the game types you play.', 'block_game_type'],
        ['See who wins more since the patch.', 'Biggest Risers'],
        ['See who wins less.', 'Biggest Fallers'],
        ['See who people play more now.', 'Played More Now'],
        ['Pick a hero from any of the lists.', 'block_hero'],
        ['See its win rate patch by patch.', 'Win Rate by Patch'],
        ['See its builds on the new patch.', 'Popular Builds This Patch'],
    ],

    'build_lab' => [
        ['Pick a hero and the game types. Add timeframes if a list is short, but older patches can have other talents.', ['block_hero', 'block_game_type', 'block_timeframe']],
        ['The most played build for each set of talents at 1, 4 and 7. Click a build in any list to see it in full beside it.', 'HP Algorithm Builds'],
        ['The best talent at each level, one after the other.', 'recipe_level_by_level'],
        ['What people play most.', 'Popular Builds'],
        ['The most played build for each level 10 talent. A build near the top of several lists is the safest pick.', 'Builds by Level 10 Talent'],
        ['Watch real games with a build.', 'global_talent_builder_replays'],
    ],
    'build_lab_manual' => [
        ['Pick a hero and the game types. Add timeframes if a list is short, but older patches can have other talents.', ['block_hero', 'block_game_type', 'block_timeframe']],
        ['The most played build for each set of talents at 1, 4 and 7.', 'HP Algorithm Builds'],
        ['The best talent at each level, one after the other.', 'recipe_level_by_level'],
        ['What people play most.', 'Popular Builds'],
        ['The most played build for each level 10 talent. A build near the top of several lists is the safest pick.', 'Builds by Level 10 Talent'],
        ['Or put your own together, talent by talent.', 'global_talent_builder_body'],
    ],

    'rank_gap' => [
        ['Pick the game types.', 'block_game_type'],
        ['Pick the timeframes. More of them gives more games.', 'block_timeframe'],
        ['Heroes that win more in Bronze and Silver. Click one to see its builds.', 'Better in Bronze and Silver'],
        ['Heroes that win more in Master. Click one to see its builds.', 'Better in Master'],
        ['Compare the builds low ranks play with the ones Master players do.', 'Builds in Bronze and Silver'],
        ['Pick a role to see its heroes at every rank.', 'block_role'],
        ['Read across a row to see where a hero gets better or worse.', 'Win Rate by Rank'],
    ],
    'rank_gap_manual' => [
        ['Pick the game types and timeframes. More timeframes give more games.', ['block_game_type', 'block_timeframe']],
        ['Heroes that win more in Bronze and Silver.', 'Better in Bronze and Silver'],
        ['Heroes that win more in Master.', 'Better in Master'],
        ['Pick a hero from either list.', 'block_hero'],
        ['See its builds in Bronze and Silver.', 'Builds in Bronze and Silver'],
        ['See its builds in Master.', 'Builds in Master'],
        ['Pick a role to see its heroes at every rank.', 'block_role'],
        ['Read across a row to see where a hero gets better or worse.', 'Win Rate by Rank'],
    ],

    'fair_matchmaking' => $matchmaking = [
        ['Pick the game types.', 'block_game_type'],
        ['Pick the timeframes. More of them gives more games.', 'block_timeframe'],
        ['Find 5 Solo on the left and read across. The last column is how often they get a team of 5.', 'Who Each Team Setup Plays Against'],
        ['Read the same row here to see how often they win those games.', 'Who Wins'],
        ['See if the ratings were still even. A low number means one side was expected to win.', 'How Even the Teams Were'],
        ['Check how common each setup is. A big gap in a rare setup touches few games.', 'How Common Each Team Setup Is'],
        ['See which ranks get the most uneven games.', 'Even and Uneven Games by Rank'],
        ['See if a bigger party helps more at some ranks.', 'Win Rate by Rank and Party Size'],
        ['See if uneven games end sooner.', 'Do Uneven Games End Sooner?'],
        ['Now your own games. Pick a player.', 'block_player'],
        ['See which teams you get, and how you do against each.', 'Who You Play Against'],
        ['See how your own party size does against theirs.', 'Your Party Against Theirs'],
    ],
    'fair_matchmaking_manual' => $matchmaking,

    'worth_learning' => $learning = [
        ['Pick the hero you\'re thinking of learning.', 'block_hero'],
        ['Pick another to compare it with.', 'block_hero#2'],
        ['Pick the game types.', 'block_game_type'],
        ['Pick the timeframes. More of them gives more games.', 'block_timeframe'],
        ['A line that climbs means practice pays off. A flat one plays much the same from the start.', 'Win Rate by Hero Level#all'],
        ['Find your rank, and see if practice pays off there too.', 'Win Rate by Rank and Hero Level#all'],
        ['See if it needs friends to win.', 'Win Rate by Party Size#all'],
    ],
    'worth_learning_manual' => $learning,

    'climb_tracker' => $climb = [
        ['Pick the player and the game types they play. The MMR graph shows the first game type. Leave the season empty on the board to see every season.', 'block_player_top'],
        ['See if the MMR is going up.', 'profile_mmr_panel'],
        ['See how each season went.', 'Win Rate by Season'],
        ['See which heroes the wins came from.', 'Your Heroes by Season'],
        ['See which days go well.', 'profile_weekday_panel'],
        ['Maps to practise or ban.', 'Maps You Fall Behind On'],
        ['Heroes to practise or drop.', 'Heroes You Fall Behind On'],
        ['Look at the MMR game by game.', 'player_mmr_page'],
    ],
    'climb_tracker_manual' => $climb,

    'scout_team' => [
        ['Search for each of their five players.', 'block_player#all'],
        ['Pick the game types.', 'block_game_type'],
        ['See who carries them, by MMR and MVP rate.', 'player_mmr_current'],
        ['Under each player, see the heroes they play most.', 'Most Played Heroes#all'],
        ['Ban from these: heroes they win more on than everyone does.', 'Heroes to Ban#all'],
        ['Pick the map you\'ll play.', 'block_map'],
        ['See who of them does well there.', 'player_maps_win_rate'],
    ],
    'scout_team_manual' => [
        ['Search for each of their five players.', 'block_player#all'],
        ['Pick the game types.', 'block_game_type'],
        ['See who carries them, by MMR and MVP rate.', 'player_mmr_current'],
        ['Pick the map you\'ll play.', 'block_map'],
        ['See who of them does well there.', 'player_maps_win_rate'],
        ['See the heroes the first player plays most. The others are under it.', 'Most Played Heroes'],
        ['Ban from these: heroes they win more on than everyone does.', 'Heroes to Ban'],
    ],

    'tonight' => $tonight = [
        ['Pick yourself. The game types here go to every card but the Drafter.', 'block_player_top'],
        ['Add the friends who are on.', 'block_player#all'],
        ['See who wins most as a tank. The other roles are beside it.', 'profile_tank_win_rate'],
        ['Pick a tank, bruiser, healer, melee assassin and ranged assassin, and see who wins most on each.', ['block_hero', 'block_hero#2', 'block_hero#3', 'block_hero#4', 'block_hero#5']],
        ['When the draft starts, put it in here.', 'tools_drafter_page'],
    ],
    'tonight_manual' => $tonight,

    'costing_games' => [
        [
            [$filters, 'block_player_top'],
            ['See which heroes cost you the most games. The top one is picked; click another to change it.', 'Heroes Costing You Games'],
            ['See which maps you lose on with it.', 'Maps You Lose On With It'],
            ['Look at the builds you play.', 'player_talents_builds'],
            ['Compare them with the ones that win.', 'Builds That Win'],
            ['See if it goes better with friends.', 'Alone or in a Party'],
            ['See if you\'re getting better on it.', 'Season by Season'],
        ],
        [
            ['See what goes wrong on it in your own Analytics games, beside everyone\'s.', 'What goes wrong on it?'],
        ],
    ],
    'costing_games_manual' => [
        [$filters, 'block_player_top'],
        ['See which heroes cost you the most games.', 'Heroes Costing You Games'],
        ['Pick the one at the top.', 'block_hero'],
        ['See which maps you lose on with it.', 'Maps You Lose On With It'],
        ['See what goes wrong on it in your own Analytics games, beside everyone\'s.', 'What goes wrong on it?'],
        ['Look at the builds you play.', 'player_talents_builds'],
        ['Compare them with the ones that win.', 'Builds That Win'],
        ['See if it goes better with friends.', 'Alone or in a Party'],
        ['See if you\'re getting better on it.', 'Season by Season'],
    ],

    'good_on_hero' => $good = [
        [$filters, 'block_player_top'],
        ['Pick the hero.', 'block_hero'],
        ['See how strong the hero is.', 'This Hero'],
        ['See yourself beside everyone on it.', 'You and Everyone'],
        ['See yourself beside Master players.', 'You and Master'],
        ['Maps to practise.', 'Maps You\'re Behind Everyone On'],
        ['Level 10 talents to rethink.', 'Level 10 Talents, You and Everyone'],
        ['Look at the builds you play.', 'player_talents_builds'],
        ['See who it\'s good with and against.', 'global_matchups_body'],
    ],
    'good_on_hero_manual' => $good,

    'ngs_scouting' => $ngs = [
        [
            ['Pick your team.', 'block_global_top'],
            ['See what you play, win with and lose with.', 'esports_team_body'],
        ],
        [
            ['Pick the team you play next.', 'block_global_top#2'],
            ['See their heroes and maps. Click one of their players.', 'esports_team_body#2'],
        ],
        [
            ['The player you clicked shows here.', 'esports_player_body'],
        ],
    ],
    // One background around all three, so one list
    'ngs_scouting_manual' => array_merge(...$ngs),

    'rivals' => $rivals = [
        ['Pick yourself, and the game types to compare.', 'block_player_top'],
        ['Pick your rival.', 'block_player'],
        ['See who has the higher MMR.', 'player_mmr_current'],
        ['See who wins more in each role.', 'profile_tank_win_rate'],
        ['Pick a hero you both play.', 'block_hero'],
        ['Settle who\'s better on it.', 'player_heroes_win_rate'],
        ['Pick a map.', 'block_map'],
        ['Settle that one too.', 'player_maps_win_rate'],
        ['See what each of you does best against everyone.', 'Best Heroes#all'],
    ],
    'rivals_manual' => $rivals,

    'duo' => [
        ['Pick yourself, and the game types you play.', 'block_player_top'],
        ['Pick your friend.', 'block_player'],
        ['See if you win more together.', 'Together and Apart'],
        ['Click a map you\'re about to play.', 'Your Maps Together'],
        ['See your heroes on it with them.', 'Your Heroes on This Map Together'],
        ['Click one of your best heroes with them.', 'Your Best Heroes With Them'],
        ['Click one of theirs.', 'Their Best Heroes With You'],
        ['See how often those two heroes win together.', 'global_matchups_ally'],
    ],
    'duo_manual' => [
        ['Pick yourself, and the game types you play.', 'block_player_top'],
        ['Pick your friend.', 'block_player'],
        ['See if you win more together.', 'Together and Apart'],
        ['See your best heroes with them.', 'Your Best Heroes With Them'],
        ['See theirs with you.', 'Their Best Heroes With You'],
        ['Pick the map you\'re about to play.', 'block_map'],
        ['See your heroes on it with them.', 'Your Heroes on This Map Together'],
        ['Pick your hero.', 'block_hero'],
        ['Pick theirs.', 'block_hero#2'],
        ['See how often those two heroes win together.', 'global_matchups_ally'],
    ],
];
