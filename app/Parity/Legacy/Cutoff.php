<?php

namespace App\Parity\Legacy;

use Illuminate\Support\Facades\DB;

/** countCutoff without the 5-minute lag: the backend saves each game in one transaction, so nothing is half written */
class Cutoff
{
    public static function newest(): ?string
    {
        return DB::table('replay')->max('date_added');
    }
}
