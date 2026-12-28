<?php

namespace App\Http\Controllers\Api\Account;

use App\Http\Controllers\Controller;
use App\Models\Api\ApiAccount;
use App\Models\Api\ApiKey;
use App\Rules\NoHeroesProfileName;
use App\Services\Api\AccountEnforcementService;
use App\Services\Api\PlanService;
use App\Services\Api\UsageService;
use App\Services\Twitch\TwitchAccess;
use App\Services\Twitch\TwitchEntitlementService;
use App\Support\ApiTermsDeadline;
use App\Support\StandingText;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class AccountController extends Controller
{
    public function index(UsageService $usage, TwitchEntitlementService $twitchEntitlements)
    {
        $account = Auth::guard('api_web')->user();

        $keys = ApiKey::where('api_account_id', $account->id)
            ->active()
            ->orderByDesc('created_at')
            ->get()
            ->map(fn (ApiKey $key) => ApiKeyController::present($key))
            ->all();

        // Trimmed rather than the whole model — `users` also holds billing address,
        // stripe ids and entitlement flags that have no business in the page source.
        return view('api.account.index', [
            'account' => [
                'name' => $account->name,
                'email' => $account->email,
                'header_display' => $account->header_display ?? 'email',
                'email_verified' => $account->hasVerifiedEmail(),
                'member_since' => $account->created_at?->toDateString(),
                'plans' => array_map(fn (int $id) => config("api_plans.plans.{$id}.name"), $usage->planIdsFor($account)),
                'migrated' => $account->hasMigrated(),
                'test_mode' => $account->inTestMode(),
                'receives_test_data' => $account->receivesTestData(),
                // Live data needs a plan. Without one the API answers with fixtures
                // whatever `test_mode` says, so offering the choice would be a lie.
                'can_use_live_data' => $usage->planIdsFor($account) !== [],
                'has_legacy_token' => $this->hasLegacyToken($account),
                'website' => $account->website,
                'project_name' => $account->project_name,
                'project_description' => StandingText::html($account->project_description),
                // Held here until it is filled in, once they hold a plan.
                'project_required' => ! $account->hasProjectDetails() && $usage->planIdsFor($account) !== [],
                // The same grace date as the terms. Null once it has passed.
                'project_enforce_from' => ApiTermsDeadline::graceEndsOn(),
                'admin' => $account->isAdmin(),
                'admin_mode' => $account->actingAsAdmin(),
                'patreon_linked' => $account->patreon_accounts_id !== null,
                // The tier the pledge currently earns, or null when it clears no
                // threshold. Resolved live, so a lapsed pledge shows as linked but
                // granting nothing rather than silently keeping the tier.
                'patreon_plan' => ($id = app(PlanService::class)->planIdForPatreonCents($account->patreonPledgeCents())) !== null
                    ? config("api_plans.plans.{$id}.name")
                    : null,
            ],
            'keys' => $keys,
            'usage' => $usage->forAccount($account),
            'standing' => $this->standingFor($account),
            // Null while the extension is ours alone: the section does not render.
            'twitch' => TwitchAccess::visible() ? TwitchController::section($account, $twitchEntitlements) : null,
            'analytics' => AnalyticsLinkController::section($account),
            'changeEmails' => ChangeEmailsController::section($account),
        ]);
    }

    /**
     * What they are building. Name and description are required; the website is
     * optional and clearable by submitting an empty field.
     *
     * The website is stored exactly as typed — no scheme added, no format rejected.
     * It is a note to us about where to look, not a URL we resolve, and an overlay or
     * a bot may not have an address that satisfies a URL validator at all. The
     * console decides for itself what is safe to turn into a link.
     */
    public function setProject(Request $request)
    {
        $account = Auth::guard('api_web')->user();
        // Asked once, with the first project description; the account page's Change emails section changes it after
        $firstProject = ! $account->hasProjectDetails();

        $validated = $request->validate([
            'project_name' => ['required', 'string', 'max:100'],
            // Written in the rich text editor: the length rule counts the text, not the markup
            'project_description' => ['bail', 'required', 'string', 'max:20000', function (string $attribute, mixed $value, \Closure $fail) {
                $length = mb_strlen(StandingText::plain(StandingText::clean($value)));

                if ($length < 50) {
                    $fail(__('Tell us a little more: at least 50 characters on what it does and who uses it.'));
                } elseif ($length > 2000) {
                    $fail(__('Keep the description to 2000 characters or fewer.'));
                }
            }],
            'website' => ['nullable', 'string', 'max:255'],
            'change_emails' => [$firstProject ? 'required' : 'nullable', 'boolean'],
        ], [
            'change_emails.required' => __('Choose whether to get emails about API changes.'),
        ]);

        $website = trim((string) ($validated['website'] ?? ''));

        $account->forceFill([
            'project_name' => trim($validated['project_name']),
            'project_description' => StandingText::clean($validated['project_description']),
            'website' => $website === '' ? null : $website,
            'project_updated_at' => now(),
        ])->save();

        if ($firstProject) {
            $validated['change_emails'] ? ChangeEmailsController::subscribe($account) : ChangeEmailsController::unsubscribe($account);
        }

        return response()->json([
            'project_name' => $account->project_name,
            'project_description' => StandingText::html($account->project_description),
            'website' => $account->website,
            'change_emails' => ChangeEmailsController::section($account),
        ]);
    }

    public function setName(Request $request)
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255', new NoHeroesProfileName],
        ]);

        $account = Auth::guard('api_web')->user();

        $account->forceFill(['name' => trim($validated['name'])])->save();

        return response()->json(['name' => $account->name]);
    }

    public function setHeaderDisplay(Request $request)
    {
        $validated = $request->validate([
            'header_display' => ['required', Rule::in(ApiAccount::HEADER_DISPLAYS)],
        ]);

        $account = Auth::guard('api_web')->user();

        $account->forceFill(['header_display' => $validated['header_display']])->save();

        return response()->json(['header_display' => $account->header_display]);
    }

    /** `users` is shared with the old site, so this changes the password there too. */
    public function changePassword(Request $request)
    {
        $validated = $request->validate([
            'current_password' => ['required', 'string'],
            'password' => ['required', 'confirmed', Password::min(8)],
        ]);

        $account = Auth::guard('api_web')->user();

        if (! Hash::check($validated['current_password'], (string) $account->password)) {
            return response()->json([
                'errors' => ['current_password' => [__('Your current password is not correct.')]],
            ], 422);
        }

        $account->forceFill([
            'password' => Hash::make($validated['password']),
            'remember_token' => Str::random(60),
        ])->save();

        return response()->json(['changed' => true]);
    }

    public function resendVerification()
    {
        $account = Auth::guard('api_web')->user();

        if ($account->hasVerifiedEmail()) {
            return response()->json(['error' => __('Your email address is already verified.')], 409);
        }

        $account->sendEmailVerificationNotification();

        return response()->json(['sent' => true]);
    }

    /** Dismissing the warning banner. The timestamp is the evidence it was read. */
    public function acknowledgeWarning(AccountEnforcementService $enforcement)
    {
        $account = Auth::guard('api_web')->user();

        $enforcement->acknowledgeWarning($account);

        return response()->json(['acknowledged' => true]);
    }

    /**
     * What the account is being told, if anything. At most one: a withdrawal of
     * access outranks a warning, and stacking the two would bury the one that
     * actually stopped their keys working.
     *
     * The wording is the reason an admin typed, shown here exactly as it was sent by
     * email, so the two cannot tell different stories.
     */
    private function standingFor(ApiAccount $account): ?array
    {
        if ($account->isSuspended()) {
            return [
                'type' => $account->isTerminated() ? 'termination' : 'suspension',
                'reason' => StandingText::html($account->suspension_reason),
                'since' => $account->suspended_at?->toDateString(),
                'dismissible' => false,
            ];
        }

        $warning = $account->unacknowledgedWarning();

        if ($warning === null) {
            return null;
        }

        return [
            'type' => 'warning',
            'reason' => StandingText::html($warning->reason),
            'since' => $warning->created_at?->toDateString(),
            'respond_by' => $warning->respond_by?->toDateString(),
            'dismissible' => true,
        ];
    }

    /**
     * Activates live data. One way: it also expires every old-site token the
     * account holds, which is what stops them pulling live data from both sites
     * at once. Spark's TokenGuard already honours `expires_at`, so the old site
     * stops accepting their key with no code change there.
     */
    public function migrate()
    {
        $account = Auth::guard('api_web')->user();

        if ($account->hasMigrated()) {
            return response()->json(['error' => __('This account already uses live data.')], 409);
        }

        // Activating expires their old key, so they would otherwise be left with
        // no working key at all.
        $hasKey = ApiKey::where('api_account_id', $account->id)->active()->exists();

        if (! $hasKey) {
            return response()->json([
                'error' => __('Create an API key first. Activating live data expires your old key immediately.'),
            ], 422);
        }

        DB::connection('heroesprofile_api')->transaction(function () use ($account) {
            $account->forceFill(['migrated' => true])->save();

            DB::connection('heroesprofile_api')
                ->table('api_tokens')
                ->where('user_id', $account->id)
                ->update(['expires_at' => now()]);
        });

        return response()->json([
            'migrated' => $account->hasMigrated(),
            'receives_test_data' => $account->receivesTestData(),
        ]);
    }

    public function setTestMode(Request $request, UsageService $usage)
    {
        $validated = $request->validate([
            'test_mode' => ['required', 'boolean'],
        ]);

        $account = Auth::guard('api_web')->user();

        // Refused rather than accepted-and-ignored. Storing `test_mode = 0` for an
        // account the API will serve fixtures to anyway is how the stored state and
        // the real one drift apart, which is the whole problem here.
        if (! $validated['test_mode'] && $usage->planIdsFor($account) === []) {
            return response()->json([
                'error' => __('Live data needs an active subscription. Until you have one the API returns example data.'),
            ], 422);
        }

        $account->forceFill(['test_mode' => $validated['test_mode']])->save();

        return response()->json([
            'test_mode' => $account->inTestMode(),
            'receives_test_data' => $account->receivesTestData(),
        ]);
    }

    /**
     * Turns the admin grant on or off for this account.
     *
     * Only whether the grant is exercised — never whether it is held. An account
     * that could grant itself admin would not be a permission, so `admin` is set
     * in the database and this refuses anyone who does not already have it.
     */
    public function setAdminMode(Request $request)
    {
        $validated = $request->validate([
            'admin_mode' => ['required', 'boolean'],
        ]);

        $account = Auth::guard('api_web')->user();

        if (! $account->isAdmin()) {
            return response()->json(['error' => __('This account is not an admin.')], 403);
        }

        $account->forceFill(['admin_mode' => $validated['admin_mode']])->save();

        return response()->json([
            'admin_mode' => $account->actingAsAdmin(),
            'receives_test_data' => $account->receivesTestData(),
        ]);
    }

    /**
     * Whether they hold an old-site key. Accounts registered here have nothing to
     * migrate, so their control reads "activate" rather than "migrate".
     */
    private function hasLegacyToken(ApiAccount $account): bool
    {
        return DB::connection('heroesprofile_api')
            ->table('api_tokens')
            ->where('user_id', $account->id)
            ->exists();
    }
}
