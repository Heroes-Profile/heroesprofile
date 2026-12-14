<?php

namespace App\Rules;

use Illuminate\Contracts\Validation\Rule;

/**
 * The global pages' stat columns: up to five stat codes, win rate apart (it's always shown).
 */
class StatFiltersInputValidation implements Rule
{
    public const MAX = 5;

    public function passes($attribute, $value)
    {
        if ($value === null) {
            return true;
        }

        if (is_string($value)) {
            $value = explode(',', $value);
        }

        if (! is_array($value) || count($value) > self::MAX) {
            return false;
        }

        $codes = array_diff(StatFilterInputValidation::VALID_STAT_CODES, ['win_rate']);

        return array_diff($value, $codes) === [];
    }

    public function message()
    {
        return 'The :attribute must be up to '.self::MAX.' valid stat codes.';
    }
}
