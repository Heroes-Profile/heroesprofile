<?php

namespace App\Http\Controllers\Api\Account;

use App\Http\Controllers\Api\DocsController;
use App\Http\Controllers\Controller;
use App\Models\Api\ApiAccount;
use App\Models\Api\ApiChangelogSubscription;
use App\Services\Api\UsageService;
use App\Support\ApiChangelog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

/** The API change email opt-in, a section of /Api/Account. */
class ChangeEmailsController extends Controller
{
    /** @return array<string, mixed> */
    public static function section(ApiAccount $account): array
    {
        $subscription = ApiChangelogSubscription::where('api_account_id', $account->id)->first();

        return [
            'subscribed' => $subscription !== null,
            'all_endpoints' => $subscription?->all_endpoints ?? true,
            // Every endpoint's filter, and each chosen endpoint's, with the defaults filled in
            'filter' => ApiChangelog::filter($subscription?->filter),
            'endpoints' => (object) ApiChangelog::endpointFilters($subscription?->endpoints),
            'types' => ApiChangelog::TYPES,
            'endpoint_groups' => self::endpointGroups(),
            // Mail only goes with plan access; without it the section says so
            'plan_access' => app(UsageService::class)->planIdsFor($account) !== [],
        ];
    }

    public function save(Request $request)
    {
        $validated = $request->validate([
            'subscribed' => ['required', 'boolean'],
            'all_endpoints' => ['boolean'],
            'filter' => ['nullable', 'array'],
            'filter.types' => ['array'],
            'filter.types.*' => ['string', Rule::in(ApiChangelog::TYPES)],
            'filter.breaking_only' => ['boolean'],
            'endpoints' => ['array'],
            'endpoints.*.path' => ['required', 'string', Rule::in(self::endpointPaths())],
            'endpoints.*.types' => ['array'],
            'endpoints.*.types.*' => ['string', Rule::in(ApiChangelog::TYPES)],
            'endpoints.*.breaking_only' => ['boolean'],
        ]);

        $account = Auth::guard('api_web')->user();

        if (! $validated['subscribed']) {
            self::unsubscribe($account);

            return response()->json(self::section($account));
        }

        $all = (bool) ($validated['all_endpoints'] ?? true);

        $endpoints = [];
        foreach ($validated['endpoints'] ?? [] as $endpoint) {
            $endpoints[$endpoint['path']] = self::storedFilter($endpoint);
        }

        if (! $all && $endpoints === []) {
            return response()->json(['message' => __('Pick at least one endpoint, or choose every endpoint.')], 422);
        }

        $filters = $all ? [self::storedFilter($validated['filter'] ?? null)] : array_values($endpoints);
        if (collect($filters)->contains(fn (?array $filter) => $filter !== null && $filter['types'] === [])) {
            return response()->json(['message' => __('Tick at least one kind of change.')], 422);
        }

        self::subscribe($account, $all, $all ? null : $endpoints, $all ? self::storedFilter($validated['filter'] ?? null) : null);

        return response()->json(self::section($account));
    }

    /**
     * The link in every change email. Opening it shows a button; posting unsubscribes, which is also what a mail
     * client's own Unsubscribe button does (List-Unsubscribe-Post, RFC 8058), so this is outside the CSRF check.
     * The signature is the proof, as with email verification: no login.
     */
    public function unsubscribeLink(Request $request, int $account)
    {
        if (! $request->hasValidSignature()) {
            return redirect('/Api/Login')->withErrors(['email' => __('That unsubscribe link is not valid. Log in to change your emails on your account page.')]);
        }

        $done = false;

        if ($request->isMethod('post')) {
            ApiChangelogSubscription::where('api_account_id', $account)->delete();
            $done = true;
        }

        return view('api.change-emails-unsubscribe', [
            'done' => $done,
            'action' => $request->fullUrl(),
        ]);
    }

    /**
     * @param  array<string, array<string, mixed>|null>|null  $endpoints  path => filter, null for every change
     * @param  array<string, mixed>|null  $filter  With every endpoint; null for every change
     */
    public static function subscribe(ApiAccount $account, bool $allEndpoints = true, ?array $endpoints = null, ?array $filter = null): void
    {
        ApiChangelogSubscription::updateOrCreate(
            ['api_account_id' => $account->id],
            ['all_endpoints' => $allEndpoints, 'endpoints' => $endpoints, 'filter' => $filter],
        );
    }

    /**
     * Null when it's the default (every type, breaking or not), so most rows store nothing.
     *
     * @return array{types: array<int, string>, breaking_only: bool}|null
     */
    private static function storedFilter(?array $input): ?array
    {
        $filter = ApiChangelog::filter($input === null ? null : ['types' => $input['types'] ?? [], 'breaking_only' => $input['breaking_only'] ?? false]);

        return $filter === ApiChangelog::filter(null) ? null : $filter;
    }

    public static function unsubscribe(ApiAccount $account): void
    {
        ApiChangelogSubscription::where('api_account_id', $account->id)->delete();
    }

    /**
     * The public endpoints in the docs' sections: the spec's tags in its order, then anything untagged,
     * paths alphabetical inside each (as ApiDocs groups them).
     *
     * @return array<int, array{name: string, paths: array<int, string>}>
     */
    public static function endpointGroups(): array
    {
        $path = public_path(DocsController::SPEC);
        $spec = is_file($path) ? json_decode((string) file_get_contents($path), true) : null;

        $grouped = [];
        foreach ($spec['paths'] ?? [] as $endpoint => $operations) {
            $first = reset($operations) ?: [];
            $grouped[$first['tags'][0] ?? 'Other'][] = $endpoint;
        }

        $declared = array_column($spec['tags'] ?? [], 'name');
        $others = array_diff(array_keys($grouped), $declared);
        sort($others);

        $groups = [];
        foreach ([...array_intersect($declared, array_keys($grouped)), ...$others] as $name) {
            $paths = array_values(array_unique($grouped[$name]));
            sort($paths);
            $groups[] = ['name' => $name, 'paths' => $paths];
        }

        return $groups;
    }

    /** @return array<int, string> */
    public static function endpointPaths(): array
    {
        return array_merge([], ...array_column(self::endpointGroups(), 'paths'));
    }
}
