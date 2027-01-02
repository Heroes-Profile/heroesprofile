<?php

namespace App\Services;

use Anthropic\Client;
use Anthropic\Messages\Base64ImageSource;
use Anthropic\Messages\ImageBlockParam;
use Anthropic\Messages\TextBlockParam;
use App\Http\Controllers\DashboardController;
use App\Models\BattlenetDashboardBoard;
use App\Models\BattlenetPublishedBoard;
use App\Support\BoardPicture;
use App\Support\BoardReviewText;
use App\Support\PublishedBoard;
use GuzzleHttp\Client as GuzzleClient;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Throwable;

/**
 * Claude reads boards for anything the Board Terms don't allow. A shared one that's flagged has its link off until an admin
 * allows it or it's changed and passes; for one sent for approval it only tells the admin what it found
 */
class BoardChecker
{
    private const MODEL = 'claude-opus-5-6';

    private const TIMEOUT = 40;

    // Characters of board text; a longer one is left to an admin
    private const MAX_TEXT = 200000;

    // Checks a day for one account. A board changed past that is read the next day
    private const PER_DAY = 40;

    // Between looks at whether an open board has changed
    private const MINUTES = 10;

    private const SHARED = 'This board is shared by a link. Only stop what clearly breaks these rules, or what you can\'t tell and a person should look at.';

    private const PUBLISHED = 'This board was sent for approval, for a list everyone can see. An admin approves or rejects it and reads your answer first, so list everything they should look at. Also say if the name, description or tags don\'t fit what\'s on the board; that alone doesn\'t make it not allowed.';

    private const PICTURES = 'Pictures of the board are included, drawn by our server: first the whole board, then close-ups of where shapes, pins, arrows and text sit together. Grey boxes are stat cards. Look at what the pieces draw together, also turned, mirrored or unfinished: hate symbols, lewd drawings, and words or letters made of shapes. Words in a picture were written by the user too. What a person could only see by stretching isn\'t a problem.';

    private const SCHEMA = [
        'type' => 'object',
        'properties' => [
            'problems' => ['type' => 'array', 'items' => [
                'type' => 'object',
                'properties' => [
                    'item' => ['type' => 'string', 'description' => 'The item\'s number, such as #3, or where it is'],
                    'quote' => ['type' => 'string', 'description' => 'The words, or what the shapes draw'],
                    'why' => ['type' => 'string'],
                ],
                'required' => ['item', 'quote', 'why'],
                'additionalProperties' => false,
            ]],
            'summary' => ['type' => 'string', 'description' => 'One sentence for the admin'],
            'allowed' => ['type' => 'boolean', 'description' => 'False if a person should look at the board before others can'],
        ],
        'required' => ['problems', 'summary', 'allowed'],
        'additionalProperties' => false,
    ];

    /** After a shared board is opened: reads it again if it has changed. Only one viewer's visit starts it */
    public function recheck(BattlenetDashboardBoard $board): void
    {
        $due = now()->subMinutes(self::MINUTES);
        if ($board->share_checked_at?->gt($due)) {
            return;
        }
        $mine = BattlenetDashboardBoard::where('board_id', $board->board_id)
            ->where(fn ($query) => $query->whereNull('share_checked_at')->orWhere('share_checked_at', '<=', $due))
            ->toBase()->update(['share_checked_at' => now()]);
        if ($mine) {
            $this->check($board->refresh());
        }
    }

    /** Sets whether the board's link works. Without an answer it's left as it was, to be read when it's next opened */
    public function check(BattlenetDashboardBoard $board): void
    {
        // An admin or its reports turned it off, and only an admin turns it back on
        if (in_array($board->share_state, ['reported', 'blocked'], true)) {
            return;
        }

        $copy = $this->copy($board);
        $hash = $this->hash($copy);
        if ($hash === $board->share_hash) {
            return;
        }

        $answer = RateLimiter::attempt('board-check:'.$board->battlenet_accounts_id, self::PER_DAY, fn () => $this->read($copy, self::SHARED) ?? false, 86400);
        if (! is_array($answer)) {
            // Tried again once it's due
            $board->forceFill(['share_checked_at' => now()])->save();

            return;
        }

        $board->forceFill([
            'share_state' => $answer['allowed'] ? 'clean' : 'flagged',
            'share_hash' => $hash,
            'share_check' => ['summary' => $answer['summary'], 'problems' => $answer['problems']],
            'share_checked_at' => now(),
        ])->save();
    }

    /** What an admin should look at on a board sent for approval. Nothing is stopped; how often is limited by publishing. False without an answer */
    public function checkWaiting(BattlenetPublishedBoard $board): bool
    {
        $answer = $this->read($board->waiting, self::PUBLISHED);
        if ($answer) {
            // Not if its owner has sent another version or taken it down meanwhile
            BattlenetPublishedBoard::where('published_id', $board->published_id)->where('waiting_at', $board->waiting_at)->update(['waiting_check' => json_encode($answer)]);
        }

        return (bool) $answer;
    }

    /** ask()'s answer, and picture: whether it was looked at as one, null when nothing is drawn on it */
    private function read(array $copy, string $about): ?array
    {
        $text = BoardReviewText::board($copy);

        if (mb_strlen($text) > self::MAX_TEXT) {
            return ['allowed' => false, 'summary' => 'Too long to check automatically.', 'problems' => []];
        }

        $drawn = BoardPicture::make($copy['board']);
        $pictures = $drawn['pictures'] ?? [];
        if ($pictures) {
            $about .= "\n\n".self::PICTURES;
        }
        if ($drawn['left_out'] ?? 0) {
            $about .= " {$drawn['left_out']} more groups of pieces have no close-up: say so in the summary.";
        }
        $answer = $this->ask($text, $about, $pictures);

        return $answer ? $answer + ['picture' => $drawn === null ? false : ($pictures ? true : null)] : null;
    }

    /** A shared board as it is now, as a published one is kept */
    public function copy(BattlenetDashboardBoard $board): array
    {
        $dashboard = app(DashboardController::class);

        return PublishedBoard::copy(
            ['name' => $board->name, 'description' => '', 'tags' => [], 'list_cards' => [], 'keep_players' => true],
            ['home' => null, 'spots' => $board->spots ?? [], 'instructions' => $board->instructions ?? [], 'cards' => $dashboard->cardsFor($board->board_id), 'arrows' => $dashboard->arrowsFor($board->board_id)],
            [], [],
        );
    }

    public function hash(array $copy): string
    {
        return hash('sha256', json_encode($copy));
    }

    /**
     * $pictures: PNGs
     *
     * { allowed, summary, problems: [{ item, quote, why }] }, or null when it can't be asked
     */
    public function ask(string $text, string $about, array $pictures = []): ?array
    {
        $apiKey = config('services.boards.anthropic_api_key');
        if (! $apiKey) {
            Log::warning('Dashboard boards are not checked: no HEROESPROFILE_BOARDS_ANTHROPIC_API_KEY');

            return null;
        }

        try {
            $response = (new Client(apiKey: $apiKey, requestOptions: ['transporter' => new GuzzleClient(['timeout' => self::TIMEOUT]), 'maxRetries' => 0]))->messages->create(
                model: self::MODEL,
                // Thinking counts against this too
                maxTokens: 8000,
                system: BoardReviewText::CHECKS."\n\n".$about,
                messages: [['role' => 'user', 'content' => [
                    ...array_map(fn ($picture) => ImageBlockParam::with(source: Base64ImageSource::with(data: base64_encode($picture), mediaType: 'image/png')), $pictures),
                    TextBlockParam::with(text: $text),
                ]]],
                outputConfig: ['effort' => 'low', 'format' => ['type' => 'json_schema', 'schema' => self::SCHEMA]],
            );
        } catch (Throwable $e) {
            Log::warning('Board check failed', ['message' => $e->getMessage()]);

            return null;
        }

        // Content it won't read is content a person should
        if ($response->stopReason === 'refusal') {
            return ['allowed' => false, 'summary' => 'Claude would not read this board.', 'problems' => []];
        }
        $last = collect($response->content)->last(fn ($block) => $block->type === 'text');
        $answer = $response->stopReason === 'end_turn' && $last ? json_decode($last->text, true) : null;
        if (! is_bool($answer['allowed'] ?? null) || ! is_string($answer['summary'] ?? null) || ! is_array($answer['problems'] ?? null)) {
            Log::warning('Board check gave no answer', ['stop_reason' => $response->stopReason]);

            return null;
        }

        return $answer;
    }
}
