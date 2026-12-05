<?php

namespace App\Support;

/** replay.mmr_ran as pages read it: 0 waits for the MMR calculator, -1 is a game it couldn't rate */
class MmrStatus
{
    public static function of($mmrRan): string
    {
        return match ((int) $mmrRan) {
            0 => 'pending',
            -1 => 'failed',
            default => 'rated',
        };
    }
}
