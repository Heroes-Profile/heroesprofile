<?php

namespace App\Notifications\Api;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\URL;
use Symfony\Component\Mime\Email;

/**
 * New change log entries for one subscriber, already narrowed to their endpoints (ApiChangelog::forSubscription).
 * Same layout as the standing emails. One-click unsubscribe per RFC 8058.
 */
class ApiChanges extends Notification
{
    use Queueable;

    /**
     * @param  array<int, array{id: int, date: string, endpoints: array<int, string>, text: string}>  $entries
     * @param  array<int, string>|null  $adminInfo  Lines under the email in the admin's test copy
     * @param  string|null  $copyFor  The admin's copy of the email sent to this address: no unsubscribe link or headers,
     *                                so a click in the admin's inbox can't unsubscribe that person
     */
    public function __construct(
        private readonly array $entries,
        private readonly bool $announcement = false,
        private readonly ?array $adminInfo = null,
        private readonly ?string $copyFor = null,
    ) {}

    public function via($notifiable): array
    {
        return ['mail'];
    }

    public function toMail($notifiable): MailMessage
    {
        $subject = $this->announcement ? 'Heroes Profile API: get an email when the API changes' : 'Heroes Profile API: what changed';
        $unsubscribe = $this->copyFor === null ? self::unsubscribeUrl($notifiable->id) : null;

        $message = (new MailMessage)
            ->subject($this->copyFor === null ? $subject : '[Copy for '.$this->copyFor.'] '.$subject)
            ->view('emails.api.changes', [
                'announcement' => $this->announcement,
                'entries' => array_map(fn (array $entry) => [
                    'date' => date('j M Y', strtotime($entry['date'])),
                    'type' => ucfirst($entry['type'] ?? ''),
                    'breaking' => (bool) ($entry['breaking'] ?? false),
                    'endpoints' => $entry['endpoints'],
                    'html' => self::codeHtml($entry['text']),
                ], $this->entries),
                'unsubscribeUrl' => $unsubscribe,
                'adminInfo' => $this->adminInfo,
                'copyFor' => $this->copyFor,
            ]);

        if ($unsubscribe === null) {
            return $message;
        }

        return $message->withSymfonyMessage(function (Email $email) use ($unsubscribe) {
            $email->getHeaders()->addTextHeader('List-Unsubscribe', '<'.$unsubscribe.'>');
            $email->getHeaders()->addTextHeader('List-Unsubscribe-Post', 'List-Unsubscribe=One-Click');
        });
    }

    /** No expiry: an old email's link still has to work. */
    public static function unsubscribeUrl(int $accountId): string
    {
        return URL::signedRoute('api.change-emails.unsubscribe', ['account' => $accountId]);
    }

    /** Escaped, with `backticked` words as code, as the change log shows them */
    private static function codeHtml(string $text): string
    {
        return collect(explode('`', $text))
            ->map(fn (string $piece, int $index) => $index % 2 === 1
                ? '<code style="font-family:Consolas,Menlo,monospace;font-size:13px;background-color:#f1f3f4;padding:1px 4px;border-radius:3px;color:#202124;">'.e($piece).'</code>'
                : e($piece))
            ->implode('');
    }
}
