<?php

return [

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
