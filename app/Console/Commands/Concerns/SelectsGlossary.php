<?php

namespace App\Console\Commands\Concerns;

trait SelectsGlossary
{
    /**
     * The site translations whose English text appears in $text, as whole words.
     * Sending the full lang file with every request costs ~250k tokens per language.
     *
     * @param  array<string, string>  $strings
     * @return array<string, string>
     */
    private function glossaryFor(array $strings, string $text): array
    {
        $text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5);

        return array_filter($strings, fn ($value, $key) => preg_match('/(?<![\p{L}\p{N}])'.preg_quote($key, '/').'(?![\p{L}\p{N}])/iu', $text) === 1, ARRAY_FILTER_USE_BOTH);
    }
}
