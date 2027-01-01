<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

/** To the admin, at most once a day: dashboard boards are waiting to be looked at. */
class BoardsWaiting extends Mailable
{
    use Queueable, SerializesModels;

    /**
     * @param  array<int, string>  $waiting  names of boards sent for approval
     * @param  array<int, string>  $flagged  names of shared boards flagged or reported, and published ones reported
     */
    public function __construct(
        public array $waiting,
        public array $flagged,
    ) {}

    public function build()
    {
        $count = count($this->waiting) + count($this->flagged);

        return $this->subject($count.($count === 1 ? ' dashboard board' : ' dashboard boards').' to look at')
            ->view('emails.boards-waiting');
    }
}
