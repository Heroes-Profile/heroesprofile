<?php

namespace App\Services\Api;

use App\Models\Api\ApiAccount;
use App\Models\Api\ApiEndpoint;
use App\Models\Api\ApiUsage;
use App\Models\Api\CashierSubscription;
use App\Support\ApiCost;

/**
 * Per-endpoint call usage for an account, reported the same way EnforceApiQuota
 * measures it: highest allowance across the plans held, against a rolling
 * seven-day window per endpoint.
 *
 * Entitlement here comes from Cashier. Enforcement still reads the old Spark
 * `subscriptions` table via ApiKeyResolver until the billing cutover, so the two
 * only agree for accounts that exist in both.
 */
class UsageService
{
    public function __construct(private PlanService $plans) {}

    /**
     * Every registry endpoint, grouped and in registry order. Endpoints the
     * account's plans do not cover are included with a zero limit rather than
     * dropped, so the page shows what a different tier would carry.
     *
     * @return array<int, array<string, mixed>>
     */
    public function forAccount(ApiAccount $account): array
    {
        $planIds = $this->planIdsFor($account);

        $usage = ApiUsage::where('api_account_id', $account->id)
            ->get()
            ->keyBy('endpoint');

        $endpoints = ApiEndpoint::query()
            ->with(['quotas' => fn ($query) => $query->whereIn('subscription_plan', $planIds ?: [0])])
            ->ordered()
            ->get();

        $groups = [];

        foreach ($endpoints as $endpoint) {
            if (($endpoint->endpoint ?? '') === '') {
                continue;
            }

            $group = $endpoint->group_name;

            if (! isset($groups[$group])) {
                $groups[$group] = ['title' => $group, 'endpoints' => []];
            }

            $groups[$group]['endpoints'][] = $this->row($endpoint, $usage->get($endpoint->endpoint));
        }

        return array_values($groups);
    }

    /**
     * Every plan the account holds — a purchased subscription plus any comped
     * grants, the same union ApiKeyResolver builds for enforcement.
     *
     * @return array<int, int>
     */
    /**
     * Every account with plan access right now. Narrowed first to accounts that could hold a plan (a live
     * subscription, a Patreon link or a comped flag), then checked with planIdsFor, as the API checks them.
     *
     * @return array<int, ApiAccount>
     */
    public function accountsWithPlanAccess(): array
    {
        $subscribed = CashierSubscription::query()
            ->where('type', ApiAccount::SUBSCRIPTION)
            ->whereIn('stripe_status', ['active', 'trialing'])
            ->where(fn ($query) => $query->whereNull('ends_at')->orWhere('ends_at', '>', now()))
            ->select('user_id');

        return ApiAccount::query()
            ->where(function ($query) use ($subscribed) {
                $query->whereIn('id', $subscribed)->orWhereNotNull('patreon_accounts_id');

                foreach (array_keys(config('api_plans.comped_flags', [])) as $flag) {
                    $query->orWhere($flag, true);
                }
            })
            ->get()
            ->filter(fn (ApiAccount $account) => $this->planIdsFor($account) !== [])
            ->values()
            ->all();
    }

    /**
     * Where each account with plan access gets it from. An account can count under more than one.
     *
     * @return array{total: int, stripe: int, patreon: int, comped: int}
     */
    public function planAccessSources(): array
    {
        $counts = ['total' => 0, 'stripe' => 0, 'patreon' => 0, 'comped' => 0];
        $compedFlags = array_keys(config('api_plans.comped_flags', []));

        foreach ($this->accountsWithPlanAccess() as $account) {
            $counts['total']++;

            $subscription = $account->subscription(ApiAccount::SUBSCRIPTION);
            if ($subscription !== null && $subscription->valid()) {
                $counts['stripe']++;
            }

            if ($this->plans->planIdForPatreonCents($account->patreonPledgeCents()) !== null) {
                $counts['patreon']++;
            }

            if (collect($compedFlags)->contains(fn (string $flag) => (bool) $account->{$flag})) {
                $counts['comped']++;
            }
        }

        return $counts;
    }

    public function planIdsFor(ApiAccount $account): array
    {
        $planIds = array_keys($this->plans->grantedTo($account));

        $subscription = $account->subscription(ApiAccount::SUBSCRIPTION);

        if ($subscription !== null && $subscription->valid()) {
            $planId = $this->plans->planIdForPrice($subscription->stripe_price);

            if ($planId !== null) {
                $planIds[] = $planId;
            }
        }

        // Additive flags last, under the same condition the resolver applies, or this
        // page would quote a different limit from the one being enforced — and the
        // gap would only show on the endpoint the flag exists to raise.
        $planIds = array_merge($planIds, $this->plans->additiveTo($account, $planIds !== []));

        return array_values(array_unique($planIds));
    }

    /** @return array<string, mixed> */
    private function row(ApiEndpoint $endpoint, ?ApiUsage $usage): array
    {
        $limit = (int) $endpoint->quotas->max('calls_per_week');

        // An aged-out window reads as zero here; the middleware resets the row on
        // the next call rather than on a schedule.
        $counted = $usage !== null && ! $usage->windowHasExpired();
        $used = $counted ? $usage->calls : 0;

        $bytes = $counted ? (int) $usage->egress_bytes : 0;
        $computeMs = $counted ? (int) $usage->compute_ms : 0;
        $dbMs = $counted ? (int) $usage->db_ms : 0;

        return [
            'endpoint' => $endpoint->endpoint,
            'name' => $endpoint->name,
            'included' => $limit > 0,
            'limit' => $limit,
            'used' => $used,
            'remaining' => max(0, $limit - $used),
            'resets_at' => $counted
                ? $usage->window_started_at->copy()->addDays(ApiUsage::WINDOW_DAYS)->toDateString()
                : null,
            // What serving this endpoint cost, over the same window as the calls
            // beside it. Reported per endpoint rather than as one number because
            // almost all of it comes from one of them — the replay download is
            // megabytes a call where the rest are kilobytes.
            'egress_bytes' => $bytes,
            'compute_ms' => $computeMs,
            'db_ms' => $dbMs,
            'cost_usd' => round(ApiCost::total($bytes, $computeMs, $used, $dbMs), 6),
        ];
    }
}
