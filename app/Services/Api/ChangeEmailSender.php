<?php

namespace App\Services\Api;

use App\Models\Api\ApiAccount;
use App\Models\Api\ApiChangelogSend;
use App\Models\Api\ApiChangelogSubscription;
use App\Models\Api\CashierSubscription;
use App\Notifications\Api\ApiChanges;
use App\Services\CloudTasksDispatcher;
use App\Support\ApiChangelog;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Who gets the change email and with which entries; the admin test copy; the send itself. */
class ChangeEmailSender
{
    public function __construct(
        private readonly UsageService $usage,
        private readonly CloudTasksDispatcher $tasks,
    ) {}

    /**
     * Records a send (so its entries stop counting as unsent and a second click finds nothing), then hands the
     * mailing to a Cloud Task. The row is removed again if the task can't be queued.
     *
     * @param  array<int, int>  $entryIds
     *
     * @throws Throwable
     */
    public function start(array $entryIds, ?int $performedBy, string $kind = ApiChangelogSend::DIGEST): ApiChangelogSend
    {
        $send = ApiChangelogSend::create([
            'kind' => $kind,
            'entry_ids' => $entryIds,
            'performed_by' => $performedBy,
        ]);

        try {
            $handler = parse_url((string) config('global.cloud_tasks.handler_url'));
            $this->tasks->dispatchHttp(
                url: ($handler['scheme'] ?? 'https').'://'.($handler['host'] ?? '').'/api/v1/internal/api-changelog/send',
                body: ['send_id' => $send->id],
                queue: (string) config('global.cloud_tasks.queue'),
            );
        } catch (Throwable $e) {
            $send->delete();
            Log::error('API change email send could not be queued', ['error' => $e->getMessage()]);

            throw $e;
        }

        return $send;
    }

    /**
     * Every subscription sorted into who would get mail, with their own entries.
     *
     * @param  array<int, array{id: int, date: string, endpoints: array<int, string>, text: string}>  $entries
     * @return array{recipients: array<int, array{account: ApiAccount, entries: array<int, array<string, mixed>>}>, nothing_matching: array<int, ApiAccount>, no_plan: array<int, ApiAccount>}
     */
    public function plan(array $entries): array
    {
        $recipients = [];
        $nothingMatching = [];
        $noPlan = [];

        $subscriptions = ApiChangelogSubscription::with('account')->get();

        foreach ($subscriptions as $subscription) {
            $account = $subscription->account;

            if ($account === null) {
                continue;
            }

            if ($this->usage->planIdsFor($account) === []) {
                $noPlan[] = $account;

                continue;
            }

            $own = ApiChangelog::forSubscription($subscription, $entries);

            if ($own === []) {
                $nothingMatching[] = $account;

                continue;
            }

            $recipients[] = ['account' => $account, 'entries' => $own];
        }

        return ['recipients' => $recipients, 'nothing_matching' => $nothingMatching, 'no_plan' => $noPlan];
    }

    /**
     * The email as subscribers get it, with every entry, plus who gets what at the bottom.
     *
     * @param  array<int, array{id: int, date: string, endpoints: array<int, string>, text: string}>  $entries
     */
    public function sendTest(ApiAccount $admin, array $entries): void
    {
        $plan = $this->plan($entries);

        $info = [count($plan['recipients']).' '.(count($plan['recipients']) === 1 ? 'account gets' : 'accounts get').' this email.'];

        foreach ($plan['recipients'] as $recipient) {
            $ids = array_column($recipient['entries'], 'id');
            $info[] = $recipient['account']->email.': '.(count($ids) === count($entries) ? 'every change' : 'changes '.implode(', ', $ids));
        }

        if ($plan['nothing_matching'] !== []) {
            $info[] = 'Nothing for them (none of their endpoints changed): '.implode(', ', array_map(fn (ApiAccount $a) => $a->email, $plan['nothing_matching']));
        }

        if ($plan['no_plan'] !== []) {
            $info[] = 'Opted in, skipped for having no plan: '.implode(', ', array_map(fn (ApiAccount $a) => $a->email, $plan['no_plan']));
        }

        $info[] = 'Change ids in this send: '.implode(', ', array_column($entries, 'id')).'. Nothing is recorded as sent by this test.';

        $admin->notify(new ApiChanges($entries, adminInfo: $info));
    }

    /**
     * The launch announcement's changes: those that may need a change on the user's side.
     *
     * @return array<int, array{id: int, date: string, endpoints: array<int, string>, text: string}>
     */
    public static function announcementEntries(): array
    {
        $breaking = array_flip(config('api_changelog.announcement.breaking', []));

        return array_values(array_filter(ApiChangelog::entries(), fn (array $entry) => isset($breaking[$entry['id']])));
    }

    /**
     * Every id the announcement stands for, recorded as sent with it so none goes out in a change email.
     *
     * @return array<int, int>
     */
    public static function announcementCovers(): array
    {
        $covers = (int) config('api_changelog.announcement.covers', 0);

        return array_values(array_filter(array_column(ApiChangelog::entries(), 'id'), fn (int $id) => $id <= $covers));
    }

    public static function announcementSent(): bool
    {
        return ApiChangelogSend::where('kind', ApiChangelogSend::ANNOUNCEMENT)->exists();
    }

    /**
     * Every account with plan access, opted in or not. Narrowed first to accounts that could hold a plan (a live
     * subscription, a Patreon link or a comped flag), then checked the way the API checks them.
     *
     * @return array<int, ApiAccount>
     */
    public function announcementRecipients(): array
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
            ->filter(fn (ApiAccount $account) => $this->usage->planIdsFor($account) !== [])
            ->values()
            ->all();
    }

    /** The announcement as accounts get it, plus who gets it at the bottom. */
    public function sendAnnouncementTest(ApiAccount $admin): void
    {
        $recipients = $this->announcementRecipients();

        $info = [
            count($recipients).' '.(count($recipients) === 1 ? 'account gets' : 'accounts get').' this announcement (every account with plan access).',
            implode(', ', array_map(fn (ApiAccount $account) => $account->email, $recipients)),
            'Sending it records change ids 1–'.config('api_changelog.announcement.covers').' as sent, so they never go out in a change email. Nothing is recorded by this test.',
        ];

        $admin->notify(new ApiChanges(self::announcementEntries(), announcement: true, adminInfo: $info));
    }

    /**
     * Sends a recorded send once. The row is claimed first, so a Cloud Tasks retry never mails anyone twice;
     * a failure for one account is logged and the rest still go.
     */
    public function deliver(ApiChangelogSend $send): void
    {
        $claimed = ApiChangelogSend::whereKey($send->id)->whereNull('sent_at')->update(['sent_at' => now()]);

        if ($claimed === 0) {
            return;
        }

        if ($send->kind === ApiChangelogSend::ANNOUNCEMENT) {
            $entries = self::announcementEntries();
            $recipients = array_map(fn (ApiAccount $account) => ['account' => $account, 'entries' => $entries], $this->announcementRecipients());
        } else {
            $ids = array_flip($send->entry_ids);
            $entries = array_values(array_filter(ApiChangelog::entries(), fn (array $entry) => isset($ids[$entry['id']])));
            $recipients = $this->plan($entries)['recipients'];
        }

        $announcement = $send->kind === ApiChangelogSend::ANNOUNCEMENT;
        $sent = 0;

        foreach ($recipients as $recipient) {
            try {
                $recipient['account']->notify(new ApiChanges($recipient['entries'], announcement: $announcement));
                $sent++;
            } catch (Throwable $e) {
                Log::error('API change email failed', ['send_id' => $send->id, 'account_id' => $recipient['account']->id, 'error' => $e->getMessage()]);
            }
        }

        $send->forceFill(['recipients' => $sent])->save();

        Log::info('API change emails sent', ['send_id' => $send->id, 'recipients' => $sent]);
    }
}
