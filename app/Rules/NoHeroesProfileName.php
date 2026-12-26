<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class NoHeroesProfileName implements ValidationRule
{
    // Spaces, dots, dashes etc. are stripped first so "Heroes.Profile" and "heroes-profile" match too.
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $normalized = preg_replace('/[^a-z0-9]/', '', strtolower((string) $value));

        if (str_contains($normalized, 'heroesprofile')) {
            $fail(__('The :attribute may not contain "Heroes Profile".'));
        }
    }
}
