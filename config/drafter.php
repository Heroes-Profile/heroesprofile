<?php

return [

    /*
    |--------------------------------------------------------------------------
    | In-browser suggestions on /Drafter
    |--------------------------------------------------------------------------
    |
    | The Drafter page's suggestions come from a search that runs in the
    | visitor's browser (resources/js/draft-ai, models in public/draft-ai).
    | With DRAFTER_AI_ENABLED=false the page is the HP Draft Value drafter
    | again (Drafter.vue, suggestions from the server). The uploader's Draft
    | tab always uses the server's suggestions.
    |
    | log_decisions stores each ban and pick made on that page with the list
    | shown (heroesprofile_logs.drafter_ai_decisions). No account, IP or
    | BattleTag.
    |
    */

    'ai_enabled' => env('DRAFTER_AI_ENABLED', true),

    'log_decisions' => env('DRAFTER_LOG_DECISIONS', true),

    /*
    |--------------------------------------------------------------------------
    | Hero playstyle overrides
    |--------------------------------------------------------------------------
    |
    | The uploader's Draft tab says what a team is missing from the game's own
    | playstyle tags (heroes_metadata.playstyles), which are written for its
    | A.I. players and miss some heroes. Corrections go here, by short name, so
    | a game data update doesn't undo them.
    |
    | WaveClearer: clears minion waves well. Diver: jumps on the back line; not
    | a tag of the game's, but every hero tagged both Ganker and Escaper.
    |
    */

    'playstyles' => [
        'add' => [
            'WaveClearer' => ['chromie', 'hanzo', 'liming', 'zuljin'],
            'Diver' => ['diablo', 'greymane', 'kerrigan', 'maiev', 'thebutcher', 'valeera'],
        ],
        'remove' => [
            'WaveClearer' => ['abathur', 'murky'],
            'Diver' => ['cho', 'falstad', 'fenix', 'murky', 'orphea'],
        ],
    ],

];
