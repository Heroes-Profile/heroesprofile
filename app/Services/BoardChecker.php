<?php

namespace App\Services;

use Anthropic\Client;
use App\Http\Controllers\DashboardController;
use App\Models\BattlenetDashboardBoard;
use App\Support\BoardReviewText;
use App\Support\PublishedBoard;
use GuzzleHttp\Client as GuzzleClient;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Throwable;

/** Claude reads a shared board for anything the Board Terms don't allow. Flagged, its link is off until an admin allows it or it's changed and passes */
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

        $text = BoardReviewText::board($copy);
        $answer = mb_strlen($text) > self::MAX_TEXT
            ? ['allowed' => false, 'summary' => 'Too long to check automatically.', 'problems' => []]
            : (RateLimiter::attempt('board-check:'.$board->battlenet_accounts_id, self::PER_DAY, fn () => $this->ask($text) ?? false, 86400) ?: null);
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

    /** A shared board as it is now, as a published one is kept */
    public function copy(BattlenetDashboardBoard $board): array
    {
        $dashboard = app(DashboardController::class);

        return PublishedBoard::copy(
            ['name' => $board->name, 'description' => '', 'tags' => [], 'hero' => '', 'keep_players' => true],
            ['home' => null, 'spots' => $board->spots ?? [], 'instructions' => $board->instructions ?? [], 'cards' => $dashboard->cardsFor($board->board_id), 'arrows' => $dashboard->arrowsFor($board->board_id)],
            [], [],
        );
    }

    public function hash(array $copy): string
    {
        return hash('sha256', json_encode($copy));
    }

    /** { allowed, summary, problems: [{ item, quote, why }] }, or null when it can't be asked */
    public function ask(string $text): ?array
    {
        $apiKey = config('services.boards.anthropic_api_key');
        if (! $apiKey) {
            Log::warning('Shared boards are not checked: no HEROESPROFILE_BOARDS_ANTHROPIC_API_KEY');

            return null;
        }

        try {
            $response = (new Client(apiKey: $apiKey, requestOptions: ['transporter' => new GuzzleClient(['timeout' => self::TIMEOUT]), 'maxRetries' => 0]))->messages->create(
                model: self::MODEL,
                // Thinking counts against this too
                maxTokens: 8000,
                system: BoardReviewText::CHECKS."\n\nThis board is shared by a link. Only stop what clearly breaks these rules, or what you can't tell and a person should look at.",
                messages: [['role' => 'user', 'content' => $text]],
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
