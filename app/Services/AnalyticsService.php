<?php

namespace App\Services;

use App\Models\Api\ApiAccount;
use App\Services\Api\PlanService;
use App\Support\AnalyticalDb;
use Carbon\Carbon;
use Carbon\CarbonInterface;

/**
 * Who can use Analytics, and how much of a player's season it covers. Every season game gets its analytics when it's
 * parsed (hp_deep); an account without a subscription sees its newest analytics.free_games of them.
 */
class AnalyticsService
{
    /**
     * Who can use the Analytics pages (not the replay viewer), and why: the allowlist, a current
     * Patreon supporter, a paid plan on a linked API account, or a free trial still running. A supporter is a linked Patreon account
     * with site flair or ad-free on, the same test as Patreon flair elsewhere; both flags drop when
     * a pledge lapses. Each development stage (config analytics.trial_stage) has its own trial;
     * trial_available is true until the account starts the current stage's (a running one from an
     * earlier stage still counts until it ends).
     *
     * @return array{allowed: bool, via: ?string, trial_available: bool, trial_ends_at: ?CarbonInterface, trial_stage: string}
     */
    public function access($user): array
    {
        $stage = (string) config('analytics.trial_stage');
        $thisStage = $user->analytics_trial_started_at !== null && $user->analytics_trial_stage === $stage;
        // A trial still running when the stage changes runs to its end; the new stage's starts after
        $trialEnds = $user->analytics_trial_started_at?->copy()->addDays((int) config('analytics.trial_days'));

        $via = match (true) {
            in_array((int) $user->blizz_id, config('analytics.allowlist'), true) => 'allowlist',
            $this->isSupporter($user) => 'patreon',
            $this->hasPaidApiPlan($user) => 'api',
            $trialEnds !== null && $trialEnds->isFuture() => 'trial',
            default => null,
        };

        return [
            'allowed' => $via !== null,
            'via' => $via,
            'trial_available' => ! $thisStage,
            'trial_ends_at' => $trialEnds,
            'trial_stage' => $stage,
        ];
    }

    public function isAllowed($user): bool
    {
        return $this->access($user)['allowed'];
    }

    /**
     * Starts the account's free trial for the current stage. Nothing happens if it already started
     * this stage's, or already has access another way (a trial then would only be used up for nothing).
     */
    public function startTrial($user): bool
    {
        $access = $this->access($user);
        if (! $access['trial_available'] || $access['allowed']) {
            return false;
        }

        $user->forceFill(['analytics_trial_started_at' => now(), 'analytics_trial_stage' => $access['trial_stage']])->save();

        return true;
    }

    /**
     * How many of the account's newest games Analytics covers without a subscription (trial or not), for the current
     * stage. Null when it has Patreon, a paid API plan or the allowlist: every game.
     */
    public function gameLimit($user, ?array $access = null): ?int
    {
        return $this->isSubscriber($user, $access) ? null : (int) config('analytics.free_games');
    }

    /** Patreon, a paid API plan or the allowlist; a free trial doesn't count. The dashboard's board limit goes by it too. */
    public function isSubscriber($user, ?array $access = null): bool
    {
        $access ??= $this->access($user);

        return in_array($access['via'], ['allowlist', 'patreon', 'api'], true);
    }

    /**
     * A paid plan on an API account that unlocks this Battle.net account: the one linked to it in
     * the API portal's Player Analytics section, or failing that, one whose Twitch extension setup
     * connected it (only while that account has no Player Analytics link of its own).
     */
    private function hasPaidApiPlan($user): bool
    {
        $blizzId = (int) $user->blizz_id;
        $region = (int) $user->region;

        $accounts = ApiAccount::where('analytics_blizz_id', $blizzId)->where('analytics_region', $region)->get();
        if ($accounts->isEmpty()) {
            $accounts = ApiAccount::whereNull('analytics_blizz_id')
                ->whereHas('twitchChannel', fn ($q) => $q->where('blizz_id', $blizzId)->where('region', $region))
                ->get();
        }

        $plans = app(PlanService::class);

        return $accounts->contains(fn (ApiAccount $account) => $plans->holdsPaidPlan($account));
    }

    private function isSupporter($user): bool
    {
        $patreon = $user->patreonAccount;

        return $patreon && ($patreon->site_flair == 1 || $patreon->ad_free == 1);
    }

    /**
     * The player's season games and how many have analytics (rows in hp_deep), up to $limit newest when capped.
     *
     * @return array{total: int, done: int, limit: ?int}
     */
    public function status(int $blizzId, int $region, ?int $limit = null): array
    {
        $row = AnalyticalDb::rows('SELECT count() AS total, countIf('.self::DEEP.") AS deep FROM hp.games
            WHERE blizz_id = $blizzId AND region = $region AND is_duplicate = 0 AND game_date >= ".self::cutover())->first();

        return [
            'total' => (int) $row?->total,
            'done' => $limit === null ? (int) $row?->deep : min($limit, (int) $row?->deep),
            'limit' => $limit,
        ];
    }

    /**
     * The oldest replay ID counted for a capped account: its $limit-th newest game with analytics. 0 when not capped or
     * it has no more than that.
     */
    public function fromReplay(int $blizzId, int $region, ?int $limit): int
    {
        if ($limit === null) {
            return 0;
        }

        return (int) AnalyticalDb::rows("SELECT replay_id FROM hp.games
            WHERE blizz_id = $blizzId AND region = $region AND is_duplicate = 0 AND game_date >= ".self::cutover().' AND '.self::DEEP.'
            ORDER BY replay_id DESC LIMIT 1 OFFSET '.max(0, $limit - 1))->first()?->replay_id;
    }

    private const DEEP = 'replay_id IN (SELECT replay_id FROM hp_deep.games)';

    /** The analytics cutover as a ClickHouse date literal */
    private static function cutover(): string
    {
        return "'".Carbon::parse(config('analytics.cutover'))->toDateTimeString()."'";
    }
}
