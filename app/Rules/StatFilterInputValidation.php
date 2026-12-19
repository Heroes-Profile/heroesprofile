<?php

namespace App\Rules;

use Illuminate\Contracts\Validation\Rule;

class StatFilterInputValidation implements Rule
{
    /**
     * Codes allowed for global stat filters (must match DB column names where used in SUM()).
     */
    public const VALID_STAT_CODES = [
        'win_rate',
        'game_time',
        'kills',
        'takedowns',
        'deaths',
        'siege_damage',
        'hero_damage',
        'healing',
        'damage_taken',
        'experience_contribution',
        'assists',
        'highest_kill_streak',
        'structure_damage',
        'minion_damage',
        'creep_damage',
        'summon_damage',
        'self_healing',
        'town_kills',
        'time_spent_dead',
        'merc_camp_captures',
        'watch_tower_captures',
        'protection_Allies',
        'silencing_enemies',
        'rooting_enemies',
        'stunning_enemies',
        'clutch_heals',
        'escapes',
        'vengeance',
        'outnumbered_deaths',
        'teamfight_escapes',
        'teamfight_healing',
        'teamfight_damage_taken',
        'teamfight_hero_damage',
        'multikill',
        'physical_damage',
        'spell_damage',
        'regen_globes',
    ];

    protected $timeframeType;

    protected $timeframe;

    public function __construct($timeframeType, $timeframe)
    {
        $this->timeframeType = $timeframeType;
        $this->timeframe = $timeframe;

        if (! is_array($this->timeframe)) {
            $this->timeframe = explode(',', $this->timeframe);
        }

    }

    public function passes($attribute, $value)
    {
        if ($value === null) {
            return true;
        }

        if (! is_string($value)) {
            return false;
        }

        // The API's documented rule, from the MySQL tables; the site has none
        if ($value != 'win_rate' && request()->routeIs('api.external.*') && ($this->timeframeType == 'major' || count($this->timeframe) > 5)) {
            return false;
        }

        if (! in_array($value, self::VALID_STAT_CODES, true)) {
            return false;
        }

        return true;
    }

    public function message()
    {
        return 'The :attribute must be a valid stat code.';
    }
}
