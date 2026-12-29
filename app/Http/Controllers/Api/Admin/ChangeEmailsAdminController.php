<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Api\ApiAccount;
use App\Models\Api\ApiChangelogSend;
use App\Services\Api\ChangeEmailSender;
use App\Support\ApiChangelog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Throwable;

/** The admin console's Change Emails card: what's unsent, who'd get it, a test copy, and Send. */
class ChangeEmailsAdminController extends Controller
{
    public function index(ChangeEmailSender $sender): JsonResponse
    {
        return response()->json($this->state($sender));
    }

    public function test(ChangeEmailSender $sender): JsonResponse
    {
        $entries = ApiChangelog::unsent();

        if ($entries === []) {
            return response()->json(['error' => __('There are no unsent changes.')], 422);
        }

        $admin = Auth::guard('api_web')->user();
        $sender->sendTest($admin, $entries);

        return response()->json(['sent_to' => $admin->email]);
    }

    /** The mailing runs in a Cloud Task, so the button returns at once. */
    public function send(ChangeEmailSender $sender): JsonResponse
    {
        $entries = ApiChangelog::unsent();

        if ($entries === []) {
            return response()->json(['error' => __('There are no unsent changes.')], 422);
        }

        try {
            $send = $sender->start(array_column($entries, 'id'), Auth::guard('api_web')->id());
        } catch (Throwable) {
            return response()->json(['error' => __('Could not start the send. Nothing was sent.')], 500);
        }

        if ($send === null) {
            return response()->json(['error' => __('There are no unsent changes.')], 422);
        }

        return response()->json($this->state($sender));
    }

    /** The launch announcement, to the admin only. */
    public function announcementTest(ChangeEmailSender $sender): JsonResponse
    {
        $admin = Auth::guard('api_web')->user();
        $sender->sendAnnouncementTest($admin);

        return response()->json(['sent_to' => $admin->email]);
    }

    /** The launch announcement to every account with plan access. Once only. */
    public function announcementSend(ChangeEmailSender $sender): JsonResponse
    {
        if (ChangeEmailSender::announcementSent()) {
            return response()->json(['error' => __('The announcement has already been sent.')], 422);
        }

        try {
            $send = $sender->start(ChangeEmailSender::announcementCovers(), Auth::guard('api_web')->id(), ApiChangelogSend::ANNOUNCEMENT);
        } catch (Throwable) {
            return response()->json(['error' => __('Could not start the send. Nothing was sent.')], 500);
        }

        if ($send === null) {
            return response()->json(['error' => __('The announcement has already been sent.')], 422);
        }

        return response()->json($this->state($sender));
    }

    /**
     * The Send now button in the admin's ready email: no login, the signed link (7 days) is the proof. Opening it
     * shows a confirm button, so a mail scanner opening the link sends nothing. Sends only the entries the email
     * offered that are still unsent.
     */
    public function sendFromEmail(Request $request, ChangeEmailSender $sender)
    {
        if (! $request->hasValidSignature()) {
            return redirect('/Api/Login')->withErrors(['email' => __('That send link has expired. Log in and send from the admin console.')]);
        }

        $ids = array_flip(array_map('intval', explode(',', (string) $request->query('ids'))));
        $entries = array_values(array_filter(ApiChangelog::unsent(), fn (array $entry) => isset($ids[$entry['id']])));

        $state = 'confirm';

        if ($entries === []) {
            $state = 'nothing';
        } elseif ($request->isMethod('post')) {
            try {
                $state = $sender->start(array_column($entries, 'id'), null) === null ? 'nothing' : 'started';
            } catch (Throwable) {
                $state = 'failed';
            }
        }

        return view('api.change-emails-send', [
            'state' => $state,
            'changes' => count($entries),
            'recipients' => $state === 'confirm' ? count($sender->plan($entries)['recipients']) : 0,
            'action' => $request->fullUrl(),
        ]);
    }

    /** @return array<string, mixed> */
    private function state(ChangeEmailSender $sender): array
    {
        $entries = ApiChangelog::unsent();
        $plan = $sender->plan($entries);
        $announced = ChangeEmailSender::announcementSent();

        return [
            'announcement' => [
                'sent' => $announced,
                'entries' => ChangeEmailSender::announcementEntries(),
                'recipients' => $announced ? 0 : count($sender->announcementRecipients()),
                'covers' => (int) config('api_changelog.announcement.covers'),
            ],
            'unsent' => $entries,
            'recipients' => count($plan['recipients']),
            'nothing_matching' => count($plan['nothing_matching']),
            'no_plan' => count($plan['no_plan']),
            'sends' => ApiChangelogSend::orderByDesc('id')->limit(10)->get()->map(fn (ApiChangelogSend $send) => [
                'id' => $send->id,
                'kind' => $send->kind,
                'entries' => count($send->entry_ids),
                'recipients' => $send->recipients,
                'sent_at' => $send->sent_at?->toIso8601String(),
                'created_at' => $send->created_at?->toIso8601String(),
                'by' => $send->performed_by ? ApiAccount::find($send->performed_by)?->email : 'Email link',
            ])->all(),
        ];
    }
}
