<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Api\Account\ApiKeyController;
use App\Http\Controllers\Controller;
use App\Models\Api\ApiAccount;
use App\Models\Api\ApiAccountAction;
use App\Models\Api\ApiAccountApproval;
use App\Models\Api\ApiKey;
use App\Models\Api\ApiPoisonLog;
use App\Models\Api\ApiRequestLogging;
use App\Models\Api\ApiUsage;
use App\Models\Api\CashierSubscription;
use App\Models\PatreonAccount;
use App\Services\Api\AccountEnforcementService;
use App\Services\Api\ApiKeyResolver;
use App\Services\Api\PlanService;
use App\Services\Api\PoisonPill;
use App\Services\Api\UsageService;
use App\Support\ApiCost;
use App\Support\StandingText;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Laravel\Cashier\Cashier;

class AdminConsoleController extends Controller
{
    private const SEARCH_LIMIT = 25;

    private const ACTIVITY_LIMIT = 50;

    private const HISTORY_LIMIT = 50;

    private const REQUEST_LOG_DAYS = 30;

    private const POISON_LOG_LIMIT = 200;

    /** Raw editor HTML, so well above what anyone would actually write. */
    private const REASON_MAX = 10000;

    public function show()
    {
        return view('api.admin.console');
    }

    /**
     * Email or name, substring, case-insensitive, or an exact account id when the
     * term is all digits. Deliberately not paginated: an admin looking someone up
     * knows roughly who they want, and an unbounded list of every customer is not
     * a feature.
     */
    public function search(Request $request)
    {
        // An id can be a single digit; a name or email that short matches everyone.
        $isId = ctype_digit(trim((string) $request->input('term')));

        $validated = $request->validate([
            'term' => ['required', 'string', $isId ? 'min:1' : 'min:2', 'max:255'],
        ]);

        $raw = trim($validated['term']);

        // Escaped, or a term containing % matches every account.
        $term = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], $raw).'%';

        $accounts = ApiAccount::where('email', 'like', $term)
            ->orWhere('name', 'like', $term)
            ->when($isId, fn ($query) => $query->orWhere('id', (int) $raw)
                ->orderByRaw('id = ? DESC', [(int) $raw]))
            ->orderBy('email')
            ->limit(self::SEARCH_LIMIT)
            ->get();

        return response()->json([
            'accounts' => $accounts->map(fn (ApiAccount $account) => [
                'id' => $account->id,
                'name' => $account->name,
                'email' => $account->email,
                'migrated' => $account->hasMigrated(),
                'admin' => $account->isAdmin(),
            ])->all(),
            'truncated' => $accounts->count() === self::SEARCH_LIMIT,
        ]);
    }

    /** Everything the admin needs about one account, in one call. */
    public function account(int $id, PlanService $plans, UsageService $usage, ApiKeyResolver $keys)
    {
        $account = ApiAccount::find($id);

        if ($account === null) {
            return response()->json(['error' => __('No such account.')], 404);
        }

        $subscription = $account->subscription(ApiAccount::SUBSCRIPTION);
        $context = $keys->resolveForAccount($account->id);

        return response()->json([
            'account' => [
                'id' => $account->id,
                'name' => $account->name,
                'email' => $account->email,
                'email_verified_at' => $account->email_verified_at?->toDateTimeString(),
                // Whatever they typed. The console links it only if it already looks
                // like an http(s) address, and shows it as text otherwise.
                'website' => $account->website,
                'project_name' => $account->project_name,
                'project_description' => StandingText::html($account->project_description),
                'project_updated_at' => $account->project_updated_at?->toDateTimeString(),
                'migrated' => $account->hasMigrated(),
                'test_mode' => $account->inTestMode(),
                'receives_test_data' => $account->receivesTestData(),
                'admin' => $account->isAdmin(),
                'terms_accepted_at' => $account->terms_accepted_at?->toDateTimeString(),
                'terms_version_accepted' => $account->terms_version_accepted,
                'stripe_id' => $account->stripe_id,
            ],
            'subscription' => $subscription ? [
                'plan_name' => $this->planName($plans, $subscription->stripe_price),
                'status' => $subscription->stripe_status,
                'on_grace_period' => $subscription->onGracePeriod(),
                'ends_at' => $subscription->ends_at?->toDateString(),
            ] : null,
            // The flags are the reason this page exists: they are granted by hand and
            // have had no UI at all, only direct database edits.
            'flags' => $this->flagsFor($account),
            'approvals' => $this->approvalsFor($account),
            'last_approval' => $this->lastApproval($account),
            'granted' => $plans->present($plans->grantedTo($account)),
            'keys' => ApiKey::where('api_account_id', $account->id)
                ->active()
                ->orderByDesc('created_at')
                ->get()
                ->map(fn (ApiKey $key) => ApiKeyController::present($key))
                ->all(),
            'usage' => $usage->forAccount($account),
            'subscription_issue' => $context?->unresolvedMessage(),
            'poison' => $this->poisonFor($account),
        ] + $this->standing($account));
    }

    /** What their keys have been calling, from the request log. */
    public function accountActivity(int $id)
    {
        $since = now()->subDays(self::REQUEST_LOG_DAYS);
        $logs = fn () => ApiRequestLogging::where('api_account_id', $id)->where('date_time', '>=', $since);
        $errors = 'sum(case when status >= 400 then 1 else 0 end)';

        $totals = $logs()->selectRaw("count(*) as calls, {$errors} as errors")->first();

        $endpoints = $logs()
            ->selectRaw("page, count(*) as calls, {$errors} as errors")
            ->groupBy('page')
            ->orderByDesc('calls')
            ->limit(10)
            ->get();

        $errorStatuses = $logs()
            ->whereIn('page', $endpoints->pluck('page'))
            ->where('status', '>=', 400)
            ->selectRaw('page, status, count(*) as calls')
            ->groupBy('page', 'status')
            ->orderByDesc('calls')
            ->get()
            ->groupBy('page');

        return response()->json([
            'days' => self::REQUEST_LOG_DAYS,
            'calls' => (int) $totals->calls,
            'errors' => (int) $totals->errors,
            'last_call_at' => ApiRequestLogging::where('api_account_id', $id)->max('date_time'),
            'per_day' => $logs()
                ->selectRaw("date(date_time) as day, count(*) as calls, {$errors} as errors")
                ->groupBy('day')
                ->orderByDesc('day')
                ->get()
                ->map(fn ($row) => ['day' => $row->day, 'calls' => (int) $row->calls, 'errors' => (int) $row->errors]),
            'endpoints' => $endpoints->map(fn ($row) => [
                'page' => $row->page,
                'calls' => (int) $row->calls,
                'errors' => (int) $row->errors,
                'error_statuses' => ($errorStatuses[$row->page] ?? collect())
                    ->map(fn ($status) => ['status' => (int) $status->status, 'calls' => (int) $status->calls])
                    ->values(),
            ]),
            'ip_count' => (int) $logs()->distinct()->count('ip'),
            'ips' => $this->topBy($logs(), 'ip'),
            'user_agent_count' => (int) $logs()->distinct()->count('user_agent'),
            'user_agents' => $this->topBy($logs(), 'user_agent'),
            'recent' => ApiRequestLogging::where('api_account_id', $id)
                ->orderByDesc('date_time')
                ->limit(20)
                ->get()
                ->map(fn (ApiRequestLogging $row) => [
                    'id' => $row->api_request_logging_id,
                    'at' => (string) $row->date_time,
                    'method' => $row->method,
                    'page' => $row->page,
                    'params' => $row->parameters ? json_decode($row->parameters, true) : null,
                    'status' => $row->status,
                ]),
        ]);
    }

    private function topBy($query, string $column): array
    {
        return $query->selectRaw("{$column} as value, count(*) as calls, max(date_time) as last_at")
            ->groupBy($column)
            ->orderByDesc('calls')
            ->limit(5)
            ->get()
            ->map(fn ($row) => ['value' => $row->value, 'calls' => (int) $row->calls, 'last_at' => $row->last_at])
            ->all();
    }

    /**
     * Markers in their global stats. Admins are allowed here, unlike the standing
     * actions, so it can be checked against your own key. Nothing is sent.
     */
    public function setPoison(Request $request, int $id)
    {
        $validated = $request->validate([
            'value' => ['required', 'boolean'],
        ]);

        $account = ApiAccount::find($id);

        if ($account === null) {
            return response()->json(['error' => __('No such account.')], 404);
        }

        if ($account->isPoisoned() !== $validated['value']) {
            DB::connection('heroesprofile_api')->transaction(function () use ($account, $validated) {
                $account->forceFill(['poisoned_at' => $validated['value'] ? now() : null])->save();

                ApiAccountAction::create([
                    'api_account_id' => $account->id,
                    'action' => $validated['value'] ? ApiAccountAction::POISON_ON : ApiAccountAction::POISON_OFF,
                    'performed_by' => $this->actorId(),
                ]);
            });
        }

        return response()->json(['poison' => $this->poisonFor($account)] + $this->standing($account->refresh()));
    }

    /**
     * Which poisoned account was sent a value, by row name and optionally the value
     * seen. The value matches to the precision typed, so 57.1 finds 57.11 for a
     * site that rounds to one decimal.
     */
    public function poisonTrace(Request $request)
    {
        $validated = $request->validate([
            'label' => ['required', 'string', 'min:2', 'max:150'],
            'value' => ['nullable', 'numeric', 'between:0,100'],
        ]);

        $term = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], trim($validated['label'])).'%';

        $query = ApiPoisonLog::where('label', 'like', $term);

        if (isset($validated['value'])) {
            $value = trim((string) $request->input('value'));
            $decimals = str_contains($value, '.') ? strlen(substr($value, strpos($value, '.') + 1)) : 0;
            $half = 0.5 / (10 ** $decimals);

            $query->whereBetween('sent_value', [(float) $value - $half, (float) $value + $half - 0.00001]);
        }

        $rows = $query->orderByDesc('last_sent_at')->limit(self::POISON_LOG_LIMIT)->get();

        $accounts = ApiAccount::whereIn('id', $rows->pluck('api_account_id')->unique())->get()->keyBy('id');

        return response()->json([
            'rows' => $rows->map(fn (ApiPoisonLog $row) => $row->present() + [
                'account_id' => $row->api_account_id,
                'email' => $accounts->get($row->api_account_id)?->email,
            ])->all(),
            'truncated' => $rows->count() === self::POISON_LOG_LIMIT,
        ]);
    }

    private function poisonFor(ApiAccount $account): array
    {
        return [
            'on' => $account->isPoisoned(),
            'since' => $account->poisoned_at?->toDateTimeString(),
            'heroes' => app(PoisonPill::class)->heroMarkers($account->id, $this->globalDataService->getHeroes()),
            'log' => ApiPoisonLog::where('api_account_id', $account->id)
                ->orderByDesc('last_sent_at')
                ->limit(self::POISON_LOG_LIMIT)
                ->get()
                ->map(fn (ApiPoisonLog $row) => $row->present())
                ->all(),
        ];
    }

    /**
     * Comped access. One flag per request rather than a whole map, so a stale page
     * cannot silently revoke a grant the admin never looked at.
     */
    public function setFlag(Request $request, int $id, ApiKeyResolver $keys)
    {
        $validated = $request->validate([
            'flag' => ['required', 'string', 'in:'.implode(',', ApiAccount::APPROVAL_COLUMNS)],
            'value' => ['required', 'boolean'],
        ]);

        $account = ApiAccount::find($id);

        if ($account === null) {
            return response()->json(['error' => __('No such account.')], 404);
        }

        $account->forceFill([$validated['flag'] => $validated['value']]);

        if ($account->isDirty($validated['flag'])) {
            DB::connection('heroesprofile_api')->transaction(function () use ($account, $validated) {
                $account->save();

                $this->recordApproval($account, ApiAccountApproval::FLAG, [
                    'flag' => $validated['flag'],
                    'granted' => $validated['value'],
                ]);
            });
        }

        // Entitlement is cached alongside the key, so the grant would not take effect
        // until the entry aged out.
        $keys->forgetAccount($account->id);

        return response()->json([
            'flags' => $this->flagsFor($account),
            'approvals' => $this->approvalsFor($account),
        ]);
    }

    /** Records the approval against the project as it reads now. Access is unchanged and nothing is sent. */
    public function approve(Request $request, int $id)
    {
        $validated = $request->validate([
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $account = $this->target($id);

        if (! $account instanceof ApiAccount) {
            return $account;
        }

        $notes = trim($validated['notes'] ?? '');

        $this->recordApproval($account, ApiAccountApproval::APPROVAL, [
            'notes' => $notes === '' ? null : $notes,
        ]);

        return response()->json([
            'approvals' => $this->approvalsFor($account),
            'last_approval' => $this->lastApproval($account),
        ]);
    }

    public function approvalNotes(Request $request, int $id, int $approvalId)
    {
        $validated = $request->validate([
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $approval = ApiAccountApproval::where('api_account_id', $id)->find($approvalId);

        if ($approval === null) {
            return response()->json(['error' => __('No such approval.')], 404);
        }

        $notes = trim($validated['notes'] ?? '');

        $approval->update(['notes' => $notes === '' ? null : $notes]);

        return response()->json(['approvals' => $this->approvalsFor($approval->account)]);
    }

    /**
     * Notice, not enforcement. Their keys keep working — this is the rung for a
     * licence condition being missed rather than abused, and the row it writes is
     * what makes a later suspension defensible.
     */
    public function warn(Request $request, int $id, AccountEnforcementService $enforcement)
    {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:'.self::REASON_MAX],
            'notes' => ['nullable', 'string', 'max:2000'],
            'respond_by' => ['nullable', 'date', 'after:today'],
        ]);

        $account = $this->target($id);

        if (! $account instanceof ApiAccount) {
            return $account;
        }

        $reason = $this->reason($validated['reason']);

        if ($reason instanceof JsonResponse) {
            return $reason;
        }

        $enforcement->warn(
            $account,
            $reason,
            $validated['notes'] ?? null,
            isset($validated['respond_by']) ? Carbon::parse($validated['respond_by']) : null,
            $this->actorId(),
        );

        return response()->json($this->standing($account->refresh()));
    }

    /** A question by email. No banner, and nothing about their access changes. */
    public function info(Request $request, int $id, AccountEnforcementService $enforcement)
    {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:'.self::REASON_MAX],
            'notes' => ['nullable', 'string', 'max:2000'],
            'respond_by' => ['nullable', 'date', 'after:today'],
        ]);

        $account = $this->target($id);

        if (! $account instanceof ApiAccount) {
            return $account;
        }

        $message = $this->reason($validated['reason']);

        if ($message instanceof JsonResponse) {
            return $message;
        }

        $enforcement->info(
            $account,
            $message,
            $validated['notes'] ?? null,
            isset($validated['respond_by']) ? Carbon::parse($validated['respond_by']) : null,
            $this->actorId(),
        );

        return response()->json($this->standing($account->refresh()));
    }

    /**
     * Reversible. Keys stop working on both sites; the subscription keeps running
     * unless `refund` is set, which cancels it, refunds the unused time and removes
     * the Developer approval.
     */
    public function suspend(Request $request, int $id, AccountEnforcementService $enforcement, ApiKeyResolver $keys)
    {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:'.self::REASON_MAX],
            'notes' => ['nullable', 'string', 'max:2000'],
            'refund' => ['sometimes', 'boolean'],
        ]);

        $account = $this->target($id);

        if (! $account instanceof ApiAccount) {
            return $account;
        }

        $reason = $this->reason($validated['reason']);

        if ($reason instanceof JsonResponse) {
            return $reason;
        }

        if (! ($validated['refund'] ?? false)) {
            $enforcement->suspend($account, $reason, $validated['notes'] ?? null, $this->actorId());

            return response()->json($this->standing($account->refresh()));
        }

        $outcome = $enforcement->suspendWithRefund($account, $reason, $validated['notes'] ?? null, $this->actorId());

        if ($account->d_approved) {
            DB::connection('heroesprofile_api')->transaction(function () use ($account) {
                $account->forceFill(['d_approved' => false])->save();

                $this->recordApproval($account, ApiAccountApproval::FLAG, [
                    'flag' => 'd_approved',
                    'granted' => false,
                ]);
            });

            $keys->forgetAccount($account->id);
        }

        return response()->json($this->standing($account->refresh()) + [
            'refund' => [
                'cancelled' => $outcome['cancelled'],
                'refunded' => $outcome['refunded_cents'] ? Cashier::formatAmount($outcome['refunded_cents']) : null,
                'failed' => $outcome['refund_failed'],
            ],
        ]);
    }

    /**
     * Permanent, and it cancels their subscription. Not reachable by passing a string
     * to the suspend route for exactly that reason.
     */
    public function terminate(Request $request, int $id, AccountEnforcementService $enforcement)
    {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:'.self::REASON_MAX],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $account = $this->target($id);

        if (! $account instanceof ApiAccount) {
            return $account;
        }

        $reason = $this->reason($validated['reason']);

        if ($reason instanceof JsonResponse) {
            return $reason;
        }

        $enforcement->terminate($account, $reason, $validated['notes'] ?? null, $this->actorId());

        return response()->json($this->standing($account->refresh()));
    }

    /** Records a note on the account's history. Nothing is sent and standing is untouched. */
    public function note(Request $request, int $id, AccountEnforcementService $enforcement)
    {
        $validated = $request->validate([
            'notes' => ['required', 'string', 'max:2000'],
        ]);

        $account = $this->target($id);

        if (! $account instanceof ApiAccount) {
            return $account;
        }

        $enforcement->note($account, trim($validated['notes']), $this->actorId());

        return response()->json($this->standing($account->refresh()));
    }

    public function reinstate(Request $request, int $id, AccountEnforcementService $enforcement)
    {
        $validated = $request->validate([
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $account = $this->target($id);

        if (! $account instanceof ApiAccount) {
            return $account;
        }

        if (! $account->isSuspended()) {
            return response()->json(['error' => __('That account is not suspended.')], 409);
        }

        $enforcement->reinstate($account, $validated['notes'] ?? null, $this->actorId());

        return response()->json($this->standing($account->refresh()));
    }

    /**
     * The account an action names, or the response explaining why it cannot be
     * actioned. Admins are refused: suspending one locks the console's own door, and
     * an admin who needs disciplining needs their grant removed, not their key.
     */
    private function target(int $id): ApiAccount|JsonResponse
    {
        $account = ApiAccount::find($id);

        if ($account === null) {
            return response()->json(['error' => __('No such account.')], 404);
        }

        if ($account->isAdmin()) {
            return response()->json(['error' => __('Administrator accounts cannot be actioned here.')], 422);
        }

        return $account;
    }

    /** The editor's HTML, cleaned. An editor left with only empty paragraphs says nothing. */
    private function reason(string $html): string|JsonResponse
    {
        $reason = StandingText::clean($html);

        if (StandingText::plain($reason) === '') {
            return response()->json(['error' => __('Say what they are being told.')], 422);
        }

        return $reason;
    }

    /** The admin pressing the button, recorded on every action. */
    private function actorId(): ?int
    {
        return Auth::guard('api_web')->id();
    }

    /**
     * Where the account stands and how it got there. Returned by every action so the
     * console shows the result without a second fetch.
     */
    private function standing(ApiAccount $account): array
    {
        $history = ApiAccountAction::where('api_account_id', $account->id)
            ->orderByDesc('created_at')
            ->limit(self::HISTORY_LIMIT)
            ->get();

        $actors = ApiAccount::whereIn('id', $history->pluck('performed_by')->filter()->unique())
            ->pluck('name', 'id');

        $warning = $account->unacknowledgedWarning();

        return [
            'enforcement' => [
                'suspended' => $account->isSuspended(),
                'terminated' => $account->isTerminated(),
                'reason' => StandingText::html($account->suspension_reason),
                'since' => $account->suspended_at?->toDateTimeString(),
                // Open means sent and not yet dismissed. Overdue is informational —
                // nothing escalates without someone pressing a button.
                'open_warning' => $warning === null ? null : [
                    'reason' => StandingText::html($warning->reason),
                    'respond_by' => $warning->respond_by?->toDateString(),
                    'overdue' => $warning->isOverdue(),
                    'sent_at' => $warning->created_at?->toDateTimeString(),
                ],
            ],
            'history' => $history->map(fn (ApiAccountAction $row) => [
                'id' => $row->id,
                'action' => $row->action,
                'reason' => StandingText::html($row->reason),
                'notes' => $row->notes,
                'respond_by' => $row->respond_by?->toDateString(),
                'acknowledged_at' => $row->acknowledged_at?->toDateTimeString(),
                'by' => $actors[$row->performed_by] ?? null,
                'at' => $row->created_at?->toDateTimeString(),
            ])->all(),
        ];
    }

    /**
     * Recent subscription movement, read from `cashier_subscriptions` rather than an
     * activity table of its own — the timestamps already say everything a log would.
     */
    public function activity()
    {
        $rows = CashierSubscription::query()
            ->orderByDesc('updated_at')
            ->limit(self::ACTIVITY_LIMIT)
            ->get();

        $accounts = ApiAccount::whereIn('id', $rows->pluck('user_id')->unique())
            ->get()
            ->keyBy('id');

        return response()->json([
            'activity' => $rows->map(function (CashierSubscription $row) use ($accounts) {
                $account = $accounts->get($row->user_id);

                return [
                    'id' => $row->id,
                    'name' => $account?->name,
                    'email' => $account?->email,
                    'status' => $row->stripe_status,
                    'started_at' => $row->created_at?->toDateTimeString(),
                    'changed_at' => $row->updated_at?->toDateTimeString(),
                    'ends_at' => $row->ends_at?->toDateTimeString(),
                ];
            })->all(),
        ]);
    }

    /**
     * Every account with usage in its current window, summed across endpoints. Not
     * limited: the console sorts it client-side, so it needs the whole list.
     *
     * Expired windows are skipped rather than zeroed, matching what UsageService
     * shows the account itself.
     */
    public function usage()
    {
        $rows = DB::connection('heroesprofile_api')->table('api_usage')
            ->where('window_started_at', '>', now()->subDays(ApiUsage::WINDOW_DAYS))
            ->groupBy('api_account_id')
            ->select(
                'api_account_id',
                DB::raw('sum(calls) as calls'),
                DB::raw('sum(egress_bytes) as egress_bytes'),
                DB::raw('sum(compute_ms) as compute_ms'),
                DB::raw('sum(db_ms) as db_ms'),
            )
            ->havingRaw('sum(calls) > 0 or sum(egress_bytes) > 0 or sum(compute_ms) > 0 or sum(db_ms) > 0')
            ->get();

        $accounts = ApiAccount::whereIn('id', $rows->pluck('api_account_id'))
            ->get()
            ->keyBy('id');

        $approved = ApiAccountApproval::whereIn('api_account_id', $rows->pluck('api_account_id'))
            ->where('type', ApiAccountApproval::APPROVAL)
            ->groupBy('api_account_id')
            ->selectRaw('api_account_id, max(created_at) as approved_at')
            ->pluck('approved_at', 'api_account_id');

        return response()->json([
            'usage' => $rows->map(function ($row) use ($accounts, $approved) {
                $account = $accounts->get($row->api_account_id);
                $calls = (int) $row->calls;
                $bytes = (int) $row->egress_bytes;
                $computeMs = (int) $row->compute_ms;
                $dbMs = (int) $row->db_ms;

                return [
                    'id' => (int) $row->api_account_id,
                    'name' => $account?->name,
                    'email' => $account?->email,
                    'calls' => $calls,
                    'egress_bytes' => $bytes,
                    'compute_ms' => $computeMs,
                    'db_ms' => $dbMs,
                    'db_cost_usd' => round(ApiCost::database($dbMs), 6),
                    'cost_usd' => round(ApiCost::total($bytes, $computeMs, $calls, $dbMs), 6),
                    'approved_at' => isset($approved[$row->api_account_id])
                        ? substr((string) $approved[$row->api_account_id], 0, 10)
                        : null,
                ];
            })->values()->all(),
        ]);
    }

    /**
     * Accounts with access today — Stripe, comped flag or Patreon pledge — that have
     * never been approved, or whose project description changed after the last approval.
     */
    public function pendingApprovals(PlanService $plans)
    {
        $ids = $this->entitled()->pluck('user_id')
            ->merge(ApiAccount::where(function (Builder $query) {
                foreach (array_keys(config('api_plans.comped_flags')) as $flag) {
                    $query->orWhere($flag, 1);
                }
            })->pluck('id'));

        // Patreon lives on the main site's connection, so no join.
        $linked = ApiAccount::whereNotNull('patreon_accounts_id')->pluck('patreon_accounts_id', 'id');
        $pledges = PatreonAccount::whereIn('patreon_accounts_id', $linked->values()->unique())
            ->pluck('currently_entitled_amount_cents', 'patreon_accounts_id');

        foreach ($linked as $accountId => $patreonId) {
            if ($plans->planIdForPatreonCents($pledges[$patreonId] ?? null) !== null) {
                $ids->push($accountId);
            }
        }

        $ids = $ids->unique()->values();

        $approved = ApiAccountApproval::whereIn('api_account_id', $ids)
            ->where('type', ApiAccountApproval::APPROVAL)
            ->groupBy('api_account_id')
            ->selectRaw('api_account_id, max(created_at) as approved_at')
            ->pluck('approved_at', 'api_account_id');

        // Latest of anything done with the account: its own row, its keys, its subscriptions.
        $keys = ApiKey::whereIn('api_account_id', $ids)
            ->groupBy('api_account_id')
            ->selectRaw('api_account_id, max(last_used_at) as used, max(created_at) as created, max(updated_at) as updated')
            ->get()
            ->keyBy('api_account_id');

        $subscriptions = CashierSubscription::whereIn('user_id', $ids)
            ->groupBy('user_id')
            ->selectRaw('user_id, max(created_at) as created, max(updated_at) as updated')
            ->get()
            ->keyBy('user_id');

        $pending = ApiAccount::whereIn('id', $ids)->get()
            ->map(function (ApiAccount $account) use ($approved, $keys, $subscriptions) {
                $approvedAt = isset($approved[$account->id]) ? Carbon::parse($approved[$account->id]) : null;

                if ($approvedAt !== null && ($account->project_updated_at === null || $account->project_updated_at->lte($approvedAt))) {
                    return null;
                }

                $key = $keys->get($account->id);
                $subscription = $subscriptions->get($account->id);

                $activity = collect([
                    $account->created_at, $account->updated_at, $account->project_updated_at,
                    $key?->used, $key?->created, $key?->updated,
                    $subscription?->created, $subscription?->updated,
                ])->filter()->map(fn ($at) => Carbon::parse($at))->max();

                return [
                    'id' => $account->id,
                    'email' => $account->email,
                    'project_name' => $account->project_name,
                    'project_updated_at' => $account->project_updated_at?->toDateString(),
                    'approved_at' => $approvedAt?->toDateString(),
                    'last_activity_at' => $activity?->toIso8601String(),
                    'subscribed_at' => $subscription?->created ? Carbon::parse($subscription->created)->toIso8601String() : null,
                ];
            })
            ->filter()
            // Never approved first, then whoever has waited longest.
            ->sortBy(fn (array $row) => [$row['approved_at'] !== null, $row['project_updated_at'] ?? ''])
            ->values()
            ->all();

        return response()->json(['pending' => $pending]);
    }

    /** Headline counts. Cheap aggregates only — nothing here scans a replay table. */
    public function metrics(PlanService $plans)
    {
        $byStatus = CashierSubscription::query()
            ->select('stripe_status', DB::raw('count(*) as total'))
            ->groupBy('stripe_status')
            ->pluck('total', 'stripe_status')
            ->all();

        return response()->json([
            'accounts' => ApiAccount::count(),
            'migrated' => ApiAccount::where('migrated', true)->count(),
            'subscriptions_by_status' => $byStatus,
            'active_keys' => ApiKey::whereNull('revoked_at')->count(),
            'active_subscribers' => $this->activeSubscribers(),
            // Everyone the API serves live data to: Stripe, a Patreon pledge with API access, or comped access
            'plan_access' => app(UsageService::class)->planAccessSources(),
            'mrr' => $this->monthlyRevenue($plans),
        ]);
    }

    /**
     * Accounts entitled to live data right now, cancellations still inside their paid
     * period included.
     *
     * Same rule ApiKeyResolver applies per call, so this figure and what the API
     * actually honours cannot drift apart. Distinct accounts rather than rows: a swap
     * reuses the row, but nothing stops an account holding more than one.
     */
    private function activeSubscribers(): int
    {
        return $this->entitled()->distinct()->count('user_id');
    }

    /**
     * Monthly recurring revenue, whole dollars.
     *
     * Narrower than the subscriber count on purpose — a cancellation riding out its
     * paid period is entitled today but renews nothing, so a set `ends_at` drops it.
     * Trialing stays in: it converts on its own, and no trial is sold here anyway.
     *
     * Amounts come from PlanService, which reads Stripe's own unit_amount and caches
     * it per price. A price we no longer list resolves to no plan and adds nothing.
     */
    private function monthlyRevenue(PlanService $plans): int
    {
        $byPrice = $this->entitled()
            ->whereNull('ends_at')
            ->select('stripe_price', DB::raw('count(distinct user_id) as total'))
            ->groupBy('stripe_price')
            ->pluck('total', 'stripe_price');

        $total = 0;

        foreach ($byPrice as $stripePrice => $subscribers) {
            $planId = $plans->planIdForPrice($stripePrice === '' ? null : (string) $stripePrice);

            if ($planId === null) {
                continue;
            }

            $total += (int) $plans->priceFor($planId) * (int) $subscribers;
        }

        return $total;
    }

    /**
     * What Cashier would call valid: our subscription type, a live status, and an
     * `ends_at` that has not passed. `past_due` is out, matching Cashier's default.
     */
    private function entitled(): Builder
    {
        return CashierSubscription::query()
            ->where('type', ApiAccount::SUBSCRIPTION)
            ->whereIn('stripe_status', ['active', 'trialing'])
            ->where(fn (Builder $query) => $query->whereNull('ends_at')->orWhere('ends_at', '>', now()));
    }

    /** Tier name for a Stripe price, or the raw price when it is one we no longer list. */
    private function planName(PlanService $plans, ?string $stripePrice): ?string
    {
        $planId = $plans->planIdForPrice($stripePrice);

        return $planId === null
            ? $stripePrice
            : ($plans->all()[$planId]['name'] ?? $stripePrice);
    }

    /** @return array<string, bool> */
    private function flagsFor(ApiAccount $account): array
    {
        $flags = [];

        foreach (ApiAccount::APPROVAL_COLUMNS as $column) {
            $flags[$column] = (bool) $account->{$column};
        }

        return $flags;
    }

    private function approvalsFor(ApiAccount $account): array
    {
        $rows = ApiAccountApproval::where('api_account_id', $account->id)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get();

        $actors = ApiAccount::whereIn('id', $rows->pluck('performed_by')->filter()->unique())
            ->pluck('name', 'id');

        return $rows->map(fn (ApiAccountApproval $row) => [
            'id' => $row->id,
            'type' => $row->type,
            'flag' => $row->flag,
            'granted' => $row->granted,
            'project_name' => $row->project_name,
            'project_description' => StandingText::html($row->project_description),
            'project_updated_at' => $row->project_updated_at?->toDateTimeString(),
            'notes' => $row->notes,
            'by' => $actors[$row->performed_by] ?? null,
            'at' => $row->created_at?->toDateTimeString(),
        ])->all();
    }

    private function recordApproval(ApiAccount $account, string $type, array $attributes): ApiAccountApproval
    {
        return ApiAccountApproval::create([
            'api_account_id' => $account->id,
            'type' => $type,
            'project_name' => $account->project_name,
            'project_description' => $account->project_description,
            'project_updated_at' => $account->project_updated_at,
            'performed_by' => $this->actorId(),
        ] + $attributes);
    }

    private function lastApproval(ApiAccount $account): ?array
    {
        $approval = ApiAccountApproval::where('api_account_id', $account->id)
            ->where('type', ApiAccountApproval::APPROVAL)
            ->latest('created_at')
            ->first();

        if ($approval === null) {
            return null;
        }

        return [
            'at' => $approval->created_at?->toDateString(),
            'by' => $approval->performed_by === null ? null : ApiAccount::whereKey($approval->performed_by)->value('name'),
        ];
    }
}
