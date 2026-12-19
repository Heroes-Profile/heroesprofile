<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\BattlenetAccount;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\RequestException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Str;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\InvalidStateException;
use SocialiteProviders\Manager\Config;

class BattleNetController extends Controller
{
    public function show(Request $request)
    {
        $this->rememberPreviousPage($request);

        return view('Battlenet.authenticate')
            ->with([
                'bladeGlobals' => $this->globalDataService->getBladeGlobals(),
            ]);
    }

    public function redirectToProvider(Request $request)
    {
        // The login popup comes straight here, skipping show()
        $this->rememberPreviousPage($request);

        return Socialite::driver('battlenet')->redirect();
    }

    // Send the user back to the page they clicked Login from; the login page itself is skipped, so show()'s page stands
    private function rememberPreviousPage(Request $request): void
    {
        $previous = $request->headers->get('referer');
        if ($previous && parse_url($previous, PHP_URL_HOST) === $request->getHost()) {
            $path = strtolower(ltrim(parse_url($previous, PHP_URL_PATH) ?? '', '/'));
            if (! str_starts_with($path, 'authenticate/') && ! str_starts_with($path, 'redirect/authenticate/')) {
                $request->session()->put('url.intended', $previous);
            }
        }
    }

    public function handleProviderCallback(Request $request)
    {
        // Blizzard sends error + error_description (no `code`) when the user denies consent
        // or when the authorization step fails — do not call the token endpoint in that case.
        if ($request->filled('error')) {
            return redirect('/Authenticate/Battlenet/Failed')
                ->with('oauth_error', $request->query('error'))
                ->with('oauth_error_description', $request->query('error_description'));
        }

        if (! $request->filled('code')) {
            return redirect('/Authenticate/Battlenet/Failed');
        }

        try {
            $clientId = config('services.battlenet.client_id');
            $clientSecret = config('services.battlenet.client_secret');
            $redirectUrl = config('services.battlenet.redirect');
            $additionalProviderConfig = ['region' => 'us'];
            $config = new Config($clientId, $clientSecret, $redirectUrl, $additionalProviderConfig);

            $user = Socialite::driver('battlenet')->setConfig($config)->user();
        } catch (InvalidStateException $e) {
            // Redirect the user to a custom login failed page
            return redirect('/Authenticate/Battlenet/Failed');
        } catch (RequestException|ConnectException $e) {
            // Battle.net's token endpoint errored or timed out
            report($e);

            return redirect('/Authenticate/Battlenet/Failed');
        }

        $battlenetAccount = BattlenetAccount::updateOrCreate(
            ['battlenet_id' => $user->id],
            [
                'battletag' => $user->nickname,
                'blizz_id' => $this->globalDataService->getBlizzIDGivenFullBattletag($user->nickname, $request->cookie('battlenet_region')),
                'region' => $request->cookie('battlenet_region'),
                'battlenet_access_token' => $user->accessTokenResponseBody['access_token'],
                // Other necessary fields like email, etc.
            ]
        );

        // Only a missing token, or an old one from Battle.net's access token, gets a new short random one. A new token on
        // every login signed the account's other browsers, devices and the dev/redesign sites out of "remember me" (#1607).
        $rememberToken = $battlenetAccount->getRememberToken();
        if (blank($rememberToken) || strlen($rememberToken) > 60) {
            $battlenetAccount->setRememberToken(Str::random(60));
            $battlenetAccount->save();
        }

        Auth::login($battlenetAccount, true);

        // Light/dark toggled while logged out.
        $darkmode = $request->cookie('darkmode');
        if ($request->cookie('darkmode_pending') === '1' && in_array($darkmode, ['0', '1'], true)) {
            $battlenetAccount->userSettings()->updateOrCreate(
                ['setting' => 'darkmode'],
                ['value' => $darkmode]
            );
            Cookie::queue(Cookie::forget('darkmode_pending'));
        }

        return redirect()->intended('/Profile/Settings');
    }

    public function handleProviderCallbackFailed(Request $request)
    {
        return view('Battlenet.authenticationFailed')
            ->with([
                'bladeGlobals' => $this->globalDataService->getBladeGlobals(),
            ]);
    }

    public function logout()
    {
        Auth::logout();
        session()->forget('patreonSubscriberSiteFlair');
        session()->forget('patreonSubscriberAdFree');

        return redirect('/');
    }
}
