<?php

namespace App\Rules;

use App\Services\GlobalDataService;
use Illuminate\Contracts\Validation\Rule;
use Illuminate\Support\Facades\Auth;

/**
 * Only the timeframes the filter dropdowns offer this user, and no more than two
 * major patches of them unless they're logged in with Battle.net.
 */
class GlobalTimeframeInputValidation implements Rule
{
    protected $timeframeType;

    private bool $tooWide = false;

    /** @param  ?string  $minimumPatch  The page's own floor. Null for the default one. */
    public function __construct($timeframeType, private ?string $minimumPatch = null)
    {
        $this->timeframeType = $timeframeType;
    }

    public function passes($attribute, $value)
    {
        if (! is_array($value)) {
            $value = explode(',', $value);
        }

        $filters = app(GlobalDataService::class)->getFilterData($this->minimumPatch !== null, $this->minimumPatch);

        $options = match ($this->timeframeType) {
            'minor' => $filters->timeframes,
            'major' => $filters->timeframes_grouped,
            'major_grouped' => $filters->timeframes_sub_grouped,
            default => null,
        };

        if ($options === null) {
            return false;
        }

        $allowed = collect($options)->pluck('code')->all();

        if (array_diff($value, $allowed) !== []) {
            return false;
        }

        $this->tooWide = ! Auth::check() && ! self::withinTwoMajorPatches($value);

        return ! $this->tooWide;
    }

    /**
     * Whether the timeframes span at most two major patches, e.g. 2.55 and 2.49. Holds for
     * builds, sub patches and major patches alike.
     *
     * @param  array<int, string>  $timeframes
     */
    public static function withinTwoMajorPatches(array $timeframes): bool
    {
        $majors = [];

        foreach ($timeframes as $timeframe) {
            $majors[implode('.', array_slice(explode('.', trim((string) $timeframe)), 0, 2))] = true;
        }

        return count($majors) <= 2;
    }

    public function message()
    {
        if ($this->tooWide) {
            return 'The selected timeframes can span at most two major patches. Log in with Battle.net to pick more.';
        }

        return 'The selected game versions are invalid.';
    }
}
