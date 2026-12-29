<?php

namespace App\Services;

use App\Models\HeroesMetadata;
use Illuminate\Support\Facades\Cache;

/** Each hero's playstyle tags: the game's own, a Diver tag made from them, and the corrections in config/drafter.php. */
class HeroPlaystyles
{
    public function __construct(private GlobalDataService $globalDataService) {}

    /** @return array<int, array<int, string>> hero id => tags */
    public function all(): array
    {
        $tags = Cache::memo('lookups')->remember('hero_playstyles', 3600, fn () => HeroesMetadata::pluck('playstyles', 'hero_id')->all());

        return $this->globalDataService->getHeroes()->mapWithKeys(fn ($hero) => [
            (int) $hero->id => self::corrected($hero->short_name, array_filter(explode(',', $tags[$hero->id] ?? '')), config('drafter.playstyles')),
        ])->all();
    }

    /** @return array<int, string> */
    public static function corrected(string $shortName, array $tags, array $overrides): array
    {
        if (in_array('Ganker', $tags, true) && in_array('Escaper', $tags, true)) {
            $tags[] = 'Diver';
        }
        $listed = fn (string $change) => array_keys(array_filter($overrides[$change] ?? [], fn ($heroes) => in_array($shortName, $heroes, true)));

        return array_values(array_unique([...array_diff($tags, $listed('remove')), ...$listed('add')]));
    }
}
