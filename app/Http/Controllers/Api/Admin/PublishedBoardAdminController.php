<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\BattlenetAccount;
use App\Models\BattlenetDashboardAccount;
use App\Models\BattlenetDashboardBoard;
use App\Models\BattlenetDashboardReport;
use App\Models\BattlenetPublishedBoard;
use App\Services\BoardChecker;
use App\Support\BoardReviewText;
use App\Support\ExampleBoards;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Dashboard boards to look at: sent for approval, shared ones flagged or reported, and accounts banned from dashboards */
class PublishedBoardAdminController extends Controller
{
    public function index(): JsonResponse
    {
        $banned = BattlenetDashboardAccount::whereNotNull('banned_at')->orderByDesc('banned_at')->get();
        $waiting = BattlenetPublishedBoard::toReview()->limit(100)->get();
        // The reported ones first
        $rows = fn ($query) => $query->orderByDesc('live_at')->select(['published_id', 'board_id', 'example', 'battlenet_accounts_id', 'name', 'live_at', 'reported_at'])
            ->selectRaw("JSON_LENGTH(live, '$.list_cards') as list_cards")->selectRaw(BattlenetPublishedBoard::SNAPSHOT_AT)->get();
        $examples = ExampleBoards::all();
        ExampleBoards::sync();
        $live = $rows(BattlenetPublishedBoard::reported())
            ->concat($rows(BattlenetPublishedBoard::listed()->whereNull('example')->limit(100)))->unique('published_id')
            ->concat($rows(BattlenetPublishedBoard::listed()->whereNotNull('example')))->values();
        $reports = BattlenetDashboardReport::open(published: false)->orderBy('created_at')->get()->groupBy('board_id');
        $liveReports = BattlenetDashboardReport::open(published: true)->orderBy('created_at')->get()->groupBy('board_id');
        // And the ones turned off, to turn back on
        $shared = BattlenetDashboardBoard::toReview()->orderByDesc('updated_at')->limit(100)->get()
            ->concat(BattlenetDashboardBoard::whereNotNull('share_token')->where('share_state', 'blocked')->whereNotIn('battlenet_accounts_id', $banned->modelKeys())->orderByDesc('updated_at')->limit(100)->get())
            ->unique('board_id');
        // pluck, not get: BattlenetAccount eager-loads Patreon and settings on every model
        $battletags = BattlenetAccount::whereIn('battlenet_accounts_id', collect([$waiting, $live, $shared, $banned])->flatMap(fn ($rows) => $rows->pluck('battlenet_accounts_id'))->unique())
            ->pluck('battletag', 'battlenet_accounts_id');

        return response()->json([
            'boards' => $waiting->map(fn (BattlenetPublishedBoard $board) => [
                'id' => $board->published_id,
                'url' => "/Dashboard/Boards/{$board->published_id}/waiting",
                'name' => $board->waiting['name'],
                'description' => $board->waiting['description'],
                'owner' => $battletags[$board->battlenet_accounts_id] ?? null,
                'tags' => array_map(fn ($tag) => $this->tags()[$tag] ?? $tag, $board->waiting['tags']),
                'players' => $board->waiting['players'],
                'list_cards' => $this->listTitles($board->waiting),
                'waiting_at' => $board->waiting_at->toDateTimeString(),
                'check' => $board->waiting_check,
                'published_before' => $board->live_at !== null,
            ])->all(),
            'live' => $live->map(fn (BattlenetPublishedBoard $board) => [
                'id' => $board->published_id,
                'url' => '/Dashboard/Boards/'.$board->published_id,
                'name' => $board->name,
                'example' => $board->example !== null,
                'owner' => $board->example ? ExampleBoards::OWNER : $battletags[$board->battlenet_accounts_id] ?? null,
                'cards' => $board->example ? count($examples[$board->example]['cards']) : (int) $board->list_cards,
                'snapshot_at' => $board->snapshot_at,
                'live_at' => $board->live_at->toDateTimeString(),
                'hidden' => $board->reported_at !== null,
                'reports' => ($liveReports[$board->board_id] ?? collect())->pluck('reason')->all(),
            ])->all(),
            'shared' => $shared->values()->map(fn (BattlenetDashboardBoard $board) => [
                'id' => $board->board_id,
                'name' => $board->name,
                'owner' => $battletags[$board->battlenet_accounts_id] ?? null,
                'url' => '/Dashboard/Shared/'.$board->share_token,
                'state' => $board->share_state,
                'summary' => $board->share_state === 'flagged' ? $board->share_check['summary'] ?? null : null,
                'problems' => $board->share_state === 'flagged' ? $board->share_check['problems'] ?? [] : [],
                'reports' => ($reports[$board->board_id] ?? collect())->pluck('reason')->all(),
            ])->all(),
            'banned' => $banned->map(fn (BattlenetDashboardAccount $account) => [
                'battletag' => $battletags[$account->battlenet_accounts_id] ?? null,
                'reason' => $account->ban_reason,
                'banned_at' => $account->banned_at->toDateTimeString(),
            ])->all(),
        ]);
    }

    /** The waiting board as text, with what to check, to paste to Claude */
    public function text(int $id): JsonResponse
    {
        $board = BattlenetPublishedBoard::whereNotNull('waiting')->findOrFail($id);

        return $this->reviewText($board->waiting, $board->battlenet_accounts_id);
    }

    /** Ask Claude: the automatic check of a waiting board, again or for the first time */
    public function check(int $id, BoardChecker $checker): JsonResponse
    {
        if (! $checker->checkWaiting(BattlenetPublishedBoard::toReview()->where('published_id', $id)->firstOrFail())) {
            return response()->json(['message' => 'Claude gave no answer. Try again in a minute.'], 503);
        }

        return $this->index();
    }

    public function approve(Request $request, int $id): JsonResponse
    {
        $this->waitingBoard($request, $id)->approve();

        return $this->index();
    }

    /** The owner sees the reason in Share, and can change the board and send it again */
    public function reject(Request $request, int $id): JsonResponse
    {
        $reason = $request->validate(['reason' => ['required', 'string', 'max:500']])['reason'];
        $this->waitingBoard($request, $id)->reject($reason);

        return $this->index();
    }

    /** A reported board is fine: it stays on the list, or goes back on it */
    public function keep(int $id): JsonResponse
    {
        BattlenetPublishedBoard::reported()->findOrFail($id)->clearReports();

        return $this->index();
    }

    /** Takes a published board down, with why */
    public function remove(Request $request, int $id): JsonResponse
    {
        $reason = $request->validate(['reason' => ['required', 'string', 'max:500']])['reason'];
        BattlenetPublishedBoard::whereNotNull('live_at')->whereNull('example')->findOrFail($id)->remove($reason);

        return $this->index();
    }

    /** The version the admin looked at: its owner can send another one meanwhile */
    private function waitingBoard(Request $request, int $id): BattlenetPublishedBoard
    {
        $sent = $request->validate(['waiting_at' => ['required', 'string']])['waiting_at'];
        $board = BattlenetPublishedBoard::toReview()->where('published_id', $id)->first();
        abort_unless($board?->waiting_at->toDateTimeString() === $sent, 409, 'This board has changed since you loaded the list. Reload the page and look at it again.');

        return $board;
    }

    /** The same for a shared board, as it is now */
    public function sharedText(int $id, BoardChecker $checker): JsonResponse
    {
        $board = BattlenetDashboardBoard::findOrFail($id);

        return $this->reviewText($checker->copy($board), $board->battlenet_accounts_id);
    }

    /** Lets a shared board's link work, until the board changes, or turns it off for good */
    public function setShared(Request $request, int $id, BoardChecker $checker): JsonResponse
    {
        $validated = $request->validate(['allowed' => ['required', 'boolean']]);

        $board = BattlenetDashboardBoard::findOrFail($id);
        $board->forceFill($validated['allowed']
            ? ['share_state' => 'clean', 'share_hash' => $checker->hash($checker->copy($board)), 'share_checked_at' => now(), 'share_check' => null]
            : ['share_state' => 'blocked']
        )->save();
        BattlenetDashboardReport::resolve($id, published: false);

        return $this->index();
    }

    /** No dashboards for the account until it's unbanned. Nothing is deleted: its links stop while it's banned */
    public function ban(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'battletag' => ['required', 'string', 'max:100'],
            'reason' => ['required', 'string', 'max:500'],
        ]);

        $this->account($validated['battletag'])->forceFill(['banned_at' => now(), 'ban_reason' => $validated['reason']])->save();

        return $this->index();
    }

    public function unban(Request $request): JsonResponse
    {
        $validated = $request->validate(['battletag' => ['required', 'string', 'max:100']]);

        $this->account($validated['battletag'])->forceFill(['banned_at' => null, 'ban_reason' => null])->save();

        return $this->index();
    }

    private function account(string $battletag): BattlenetDashboardAccount
    {
        $id = BattlenetAccount::where('battletag', trim($battletag))->value('battlenet_accounts_id');
        abort_unless((bool) $id, 404, 'No account with that BattleTag has logged in to the site.');

        return BattlenetDashboardAccount::forAccount($id);
    }

    private function reviewText(array $copy, int $accountId): JsonResponse
    {
        $owner = BattlenetAccount::where('battlenet_accounts_id', $accountId)->value('battletag');

        // Without the number: only the name is public
        return response()->json(['text' => BoardReviewText::make($copy, explode('#', (string) $owner)[0])]);
    }

    /** What the cards picked for a waiting board's row are, by their titles */
    private function listTitles(array $copy): array
    {
        $cards = array_column($copy['board']['cards'], null, 'id');

        return array_map(function ($id) use ($cards) {
            $card = $cards[$id];

            return $card['filters']['recipe']['name'] ?? null ?: ($card['content']['name'] ?? null ?: (config('dashboard.cards') + config('dashboard.items'))[$card['card_type']]['title']);
        }, $copy['list_cards'] ?? []);
    }

    private function tags(): array
    {
        return array_merge(...array_map(fn ($group) => array_map(fn ($tag) => $tag['name'], $group['tags']), config('dashboard.publish.tags')));
    }
}
