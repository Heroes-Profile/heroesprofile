<?php

namespace App\Rules;

use App\Support\AnalyticalDb;
use Illuminate\Contracts\Validation\Rule;

class ReplayIDValidation implements Rule
{
    public function passes($attribute, $value)
    {
        // Check if the value is an integer
        if (! is_numeric($value)) {
            return false;
        }

        return AnalyticalDb::gameValue((int) $value, '1') !== null;
    }

    public function message()
    {
        return 'The replayID is invalid.';
    }
}
