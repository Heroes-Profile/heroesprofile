<?php

namespace App\Mail\Api;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

/** To the admin after a deploy: new change log entries are waiting to be emailed from the admin console. */
class ChangesReady extends Mailable
{
    use Queueable, SerializesModels;

    /**
     * @param  array<int, array{id: int, date: string, endpoints: array<int, string>, text: string}>  $new
     */
    public function __construct(
        public array $new,
        public int $unsent,
        public string $sendUrl,
    ) {}

    public function build()
    {
        return $this->subject(count($this->new).' API '.(count($this->new) === 1 ? 'change' : 'changes').' ready to email')
            ->markdown('emails.api.changes-ready');
    }
}
