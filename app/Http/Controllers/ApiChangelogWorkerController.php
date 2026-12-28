<?php

namespace App\Http\Controllers;

use App\Mail\Api\ChangesReady;
use App\Models\Api\ApiChangelogSend;
use App\Services\Api\ChangeEmailSender;
use App\Support\ApiChangelog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;

/** Cloud Tasks jobs for the change emails: Send from the admin console, and the check after each prod deploy. */
class ApiChangelogWorkerController extends Controller
{
    /** The highest change log id already reported to the admin. */
    private const REPORTED_KEY = 'api_changelog_ready_reported_id';

    /**
     * Queued by the prod deploy's last Cloud Build step. Tells the admin about unsent entries it hasn't told them
     * about yet; a deploy with none sends nothing.
     */
    public function ready(): JsonResponse
    {
        $cache = Cache::store('database');
        $reported = (int) $cache->get(self::REPORTED_KEY, 0);

        $unsent = ApiChangelog::unsent();
        $new = array_values(array_filter($unsent, fn (array $entry) => $entry['id'] > $reported));

        if ($new === []) {
            return response()->json(['new' => 0]);
        }

        $address = config('mail.admin_address');
        if ($address) {
            // Sends every waiting change, not only this deploy's; the page re-checks what's still unsent
            $sendUrl = URL::temporarySignedRoute('api.change-emails.send', now()->addDays(7), ['ids' => implode(',', array_column($unsent, 'id'))]);
            Mail::to($address)->send(new ChangesReady($new, count($unsent), $sendUrl));
        }

        $cache->forever(self::REPORTED_KEY, max(array_column($new, 'id')));

        return response()->json(['new' => count($new)]);
    }

    public function send(Request $request, ChangeEmailSender $sender): JsonResponse
    {
        set_time_limit(0);

        $send = ApiChangelogSend::find((int) $request->input('send_id'));

        // Gone or already sent: answered 200 so Cloud Tasks doesn't retry it
        if ($send === null) {
            return response()->json(['skipped' => 'unknown send']);
        }

        $sender->deliver($send);

        return response()->json(['send_id' => $send->id, 'recipients' => $send->fresh()->recipients]);
    }
}
