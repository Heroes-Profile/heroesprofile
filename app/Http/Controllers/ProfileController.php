<?php

namespace App\Http\Controllers;

use App\Models\GameType;
use App\Models\PatreonAccount;
use App\Models\UploaderToken;
use App\Rules\GameTypeInputValidation;
use App\Rules\TalentBuildTypeInputValidation;
use App\Services\GlobalDataService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class ProfileController extends Controller
{
    public function showSettings(Request $request)
    {
        $user = Auth::user();

        return view('Profile.profileSettings')->with([
            'bladeGlobals' => $this->globalDataService->getBladeGlobals(),
            'user' => $user,
            'filters' => $this->globalDataService->getFilterData(),
            'availableFlair' => $this->globalDataService->getAvailableFlair($user),
            // Shown under Connections; hidden from the user JSON, so passed on its own
            'patreonEmail' => $user->patreonAccount?->email,
            // Uploaders signed in with this account (its overlay's optional sign-in), shown under Connections
            'uploaders' => $user->battlenet_accounts_id
                ? UploaderToken::where('battlenet_accounts_id', $user->battlenet_accounts_id)
                    ->orderByDesc('last_used_at')
                    ->get(['uploader_token_id', 'device_name', 'created_at', 'last_used_at'])
                : [],
            // Avatar borders this account can pick from; the flags come from CheckIfPatreonSupporter on this request
            'availableBorders' => array_keys(array_filter([
                'owner' => $user->blizz_id == 67280 && $user->region == 1,
                // Patreon subscribers only; being ad-free (the eye's time, a $5 pledge alone) doesn't give the border
                'patreon' => session('patreonSubscriberSiteFlair'),
                'void_eye' => session('voidEyeFlair'),
            ])),
        ]);
    }

    public function saveSettings(Request $request)
    {
        // Always the logged-in account; never an id from the request.
        $user = Auth::user();
        if (! $user) {
            return response()->json(['status' => 'unauthenticated'], 401);
        }

        $validationRules = [
            'usergametype' => ['sometimes', 'nullable', new GameTypeInputValidation],
            'playermultigametype' => 'sometimes|nullable|array',
            'talentbuildtype' => ['sometimes', 'nullable', new TalentBuildTypeInputValidation],
            'talentbuilderstyle' => 'nullable|in:vertical,horizontal',
            'talentstatsstyle' => 'nullable|in:vertical,horizontal,table',
            'talentbuilderload' => 'nullable|in:auto,filter',
            'talentbuilderwinrates' => 'nullable|boolean',
            'dashboardhidenav' => 'nullable|boolean',
            'herostatsbanphases' => 'nullable|boolean',
            'talentStatsLayout' => 'nullable|in:table,compact',
            'leaderboardgroupby' => 'nullable|in:rank,games',
            'locale' => ['nullable', Rule::in(array_keys(config('app.supported_locales')))],
            // The classic design's light/dark toggle; the redesign is always dark
            'darkmode' => 'nullable|boolean',
            'playerhistorytable' => 'nullable|boolean',
            'customgames' => 'nullable|boolean',
            'design' => 'nullable|in:new,classic',
            'flair_hide_owner' => 'nullable|boolean',
            'flair_hide_patreon' => 'nullable|boolean',
            'flair_hide_void_eye' => 'nullable|boolean',
            'avatar_border' => 'nullable|in:owner,patreon,void_eye,none',
            // Week day and time of day win rates shown to everyone viewing the profile, not only its owner (redesign)
            'public_weekday' => 'nullable|boolean',
        ];

        $validator = Validator::make($request->all(), $validationRules);

        if ($validator->fails()) {
            return [
                'data' => $request->all(),
                'errors' => $validator->errors()->all(),
                'status' => 'failure to validate inputs',
            ];
        }

        $usergametype = null;

        if (! is_null($request['usergametype'])) {
            $usergametype = $request['usergametype'];

            $user->userSettings()->updateOrCreate(
                ['setting' => 'game_type'],
                ['value' => $usergametype]
            );
        }

        if ($request->has('playermultigametype')) {
            $playerGameTypes = (array) $request['playermultigametype'];

            // Nothing ticked means every game type
            if (empty($playerGameTypes)) {
                $user->userSettings()->where('setting', 'player_multi_game_type')->delete();
            } else {
                $validPlayerGameTypes = GameType::whereIn('short_name', ['qm', 'ud', 'hl', 'tl', 'sl', 'ar'])
                    ->whereIn('short_name', $playerGameTypes)
                    ->pluck('short_name')
                    ->all();

                if (count($validPlayerGameTypes) !== count($playerGameTypes)) {
                    return ['success' => false];
                }

                $user->userSettings()->updateOrCreate(
                    ['setting' => 'player_multi_game_type'],
                    ['value' => implode(',', $playerGameTypes)]
                );
            }
        }

        if (! is_null($request['usermultigametype'])) {
            $userGameTypes = $request['usermultigametype'];
            $existingGameTypes = GameType::whereIn('short_name', $userGameTypes)->pluck('short_name')->all();
            if (count($existingGameTypes) === count($userGameTypes)) {
                $usergametype = $request['usermultigametype'];
            } else {
                return ['success' => false];
            }

            $user->userSettings()->updateOrCreate(
                ['setting' => 'multi_game_type'],
                ['value' => implode(',', $userGameTypes)]
            );
        }

        if (! is_null($request['advancedfiltering'])) {
            $advancedfiltering = $request['advancedfiltering'];

            $user->userSettings()->updateOrCreate(
                ['setting' => 'advancedfiltering'],
                ['value' => $advancedfiltering]
            );
        }

        // Classic sends every page load to old.heroesprofile.com (RedirectToClassicDesign)
        if (! is_null($request['design'])) {
            $user->userSettings()->updateOrCreate(
                ['setting' => 'design'],
                ['value' => $request['design']]
            );
        }

        if (! is_null($request['customgames'])) {
            $customgames = $request['customgames'];

            $user->userSettings()->updateOrCreate(
                ['setting' => 'customgames'],
                ['value' => $customgames]
            );
        }

        if (! is_null($request['talentbuildtype'])) {
            $talentbuildtype = $request['talentbuildtype'];

            $user->userSettings()->updateOrCreate(
                ['setting' => 'talentbuildtype'],
                ['value' => $talentbuildtype]
            );
        }

        if (! is_null($request['talentbuilderstyle'])) {
            $user->userSettings()->updateOrCreate(
                ['setting' => 'talentbuilderstyle'],
                ['value' => $request['talentbuilderstyle']]
            );
        }

        if (! is_null($request['talentstatsstyle'])) {
            $user->userSettings()->updateOrCreate(
                ['setting' => 'talentstatsstyle'],
                ['value' => $request['talentstatsstyle']]
            );
        }

        if (! is_null($request['talentbuilderload'])) {
            $user->userSettings()->updateOrCreate(
                ['setting' => 'talentbuilderload'],
                ['value' => $request['talentbuilderload']]
            );
        }

        if (! is_null($request['herostatsbanphases'])) {
            $user->userSettings()->updateOrCreate(
                ['setting' => 'herostatsbanphases'],
                ['value' => $request->boolean('herostatsbanphases') ? '1' : '0']
            );
        }

        if (! is_null($request['talentbuilderwinrates'])) {
            $user->userSettings()->updateOrCreate(
                ['setting' => 'talentbuilderwinrates'],
                ['value' => $request->boolean('talentbuilderwinrates') ? '1' : '0']
            );
        }

        if (! is_null($request['dashboardhidenav'])) {
            $user->userSettings()->updateOrCreate(
                ['setting' => 'dashboardhidenav'],
                ['value' => $request->boolean('dashboardhidenav') ? '1' : '0']
            );
        }

        if (! is_null($request['leaderboardgroupby'])) {
            $user->userSettings()->updateOrCreate(
                ['setting' => 'leaderboardgroupby'],
                ['value' => $request['leaderboardgroupby']]
            );
        }

        if (! is_null($request['talentStatsLayout'])) {
            $user->userSettings()->updateOrCreate(
                ['setting' => 'talentStatsLayout'],
                ['value' => $request['talentStatsLayout']]
            );
        }

        if (! is_null($request['locale'])) {
            $user->userSettings()->updateOrCreate(
                ['setting' => 'locale'],
                ['value' => $request['locale']]
            );
        }

        if (! is_null($request['darkmode'])) {
            $darkmode = $request['darkmode'];

            $user->userSettings()->updateOrCreate(
                ['setting' => 'darkmode'],
                ['value' => $darkmode]
            );
        }

        if (! is_null($request['playerhistorytable'])) {
            $playerhistorytable = $request['playerhistorytable'];

            $user->userSettings()->updateOrCreate(
                ['setting' => 'playerhistorytable'],
                ['value' => $playerhistorytable]
            );
        }

        if (! is_null($request['playerload'])) {
            $playerload = $request['playerload'];

            $user->userSettings()->updateOrCreate(
                ['setting' => 'playerload'],
                ['value' => $playerload]
            );
        }

        if (! is_null($request['avatar_border'])) {
            $user->userSettings()->updateOrCreate(
                ['setting' => 'avatar_border'],
                ['value' => $request['avatar_border']]
            );
        }

        if (! is_null($request['public_weekday'])) {
            $user->userSettings()->updateOrCreate(
                ['setting' => 'public_weekday'],
                ['value' => $request['public_weekday'] ? 1 : 0]
            );
        }

        $flairChanged = false;
        foreach (GlobalDataService::FLAIR_HIDE_SETTINGS as $setting) {
            if (! is_null($request[$setting])) {
                $user->userSettings()->updateOrCreate(
                    ['setting' => $setting],
                    ['value' => $request[$setting] ? 1 : 0]
                );
                $flairChanged = true;
            }
        }

        if ($flairChanged) {
            // Through the memo, so a later read in this request doesn't serve the old list
            Cache::memo()->forget('global_hidden_flair');
        }

        return ['success' => true];
    }

    public function removePatreon(Request $request)
    {
        $user = Auth::user();
        if (! $user) {
            return response()->json(['status' => 'unauthenticated'], 401);
        }

        try {
            $account = PatreonAccount::where('battlenet_accounts_id', $user->battlenet_accounts_id)->first();
            if ($account) {
                $account->delete();
            }

        } catch (\Exception $e) {
            return ['status' => 'failure'];
        }

        return ['status' => 'success'];
    }

    public function setAccountVisibility(Request $request)
    {
        $user = Auth::user();
        if (! $user) {
            return response()->json(['status' => 'unauthenticated'], 401);
        }

        $validationRules = [
            'accountVisibility' => 'required|in:true,false',
        ];

        $validator = Validator::make($request->all(), $validationRules);

        if ($validator->fails()) {
            return [
                'data' => $request->all(),
                'errors' => $validator->errors()->all(),
                'status' => 'failure to validate inputs',
            ];
        }

        try {
            $accountVisibility = $request['accountVisibility'];
            $value = $accountVisibility == 'true' ? 1 : 0;

            // Only stamp a real change. Saving the same value again would put the
            // account back through the API privacy feed for no reason, and a null
            // `private` is already public, so null -> 0 is not a change either.
            if ((int) $user->private !== $value) {
                $user->private = $value;
                $user->private_changed_at = now();
                $user->save();

                $this->globalDataService->forgetRestrictedAccount($user->blizz_id, $user->region);
            }

        } catch (\Exception $e) {
            return ['status' => 'failure'];
        }

        return ['status' => 'success'];
    }

    // /Design/{new|classic}?to=/Player/... : remembered in a cookie both hosts read and, signed in, on the
    // account, so RedirectToClassicDesign doesn't bounce a "New design" click straight back to old
    public function switchDesign(Request $request, string $design)
    {
        // A browser prefetching the link (Sec-Purpose / Purpose: prefetch) isn't a choice: save nothing
        if (str_contains(strtolower($request->header('Sec-Purpose', '').$request->header('Purpose', '')), 'prefetch')) {
            return response('', 204);
        }

        if (Auth::check()) {
            Auth::user()->userSettings()->updateOrCreate(
                ['setting' => 'design'],
                ['value' => $design]
            );
        }

        Cookie::queue('design', $design, 60 * 24 * 365, '/', config('session.domain'));

        // Same-site paths only
        $to = (string) $request->query('to', '/');
        if (! str_starts_with($to, '/') || str_starts_with($to, '//') || str_starts_with($to, '/\\')) {
            $to = '/';
        }

        // www.heroesprofile.com <-> old.heroesprofile.com; locally localhost <-> old.localhost (an IP has no old.)
        $base = preg_replace('/^(www|old)\./', '', $request->getHost());
        if (filter_var($base, FILTER_VALIDATE_IP)) {
            $base = 'localhost';
        }
        $appHost = (string) parse_url(config('app.url'), PHP_URL_HOST);
        $new = preg_replace('/^www\./', '', $appHost) === $base ? $appHost : $base;
        $host = $design === 'classic' ? 'old.'.$base : $new;
        $port = in_array($request->getPort(), [80, 443], true) ? '' : ':'.$request->getPort();

        return redirect()->away($request->getScheme().'://'.$host.$port.$to);
    }
}
