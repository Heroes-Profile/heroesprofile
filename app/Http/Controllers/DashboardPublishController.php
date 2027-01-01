<?php

namespace App\Http\Controllers;

use App\Models\BattlenetDashboardAccount;
use App\Models\BattlenetDashboardBoard;
use App\Models\BattlenetPublishedBoard;
use App\Services\BoardChecker;
use App\Support\PublishedBoard;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/** An account's own boards, published for everyone once approved */
class DashboardPublishController extends Controller
{
    /** Sends a copy of the board as it is now for approval. The approved copy stays up until the new one is */
    public function store(Request $request, int $boardId): JsonResponse
    {
        $accountId = Auth::user()?->battlenet_accounts_id;
        if (! $accountId) {
            return response()->json(['status' => 'unauthenticated'], 401);
        }

        $config = config('dashboard.publish');
        $heroes = $this->globalDataService->getHeroes()->pluck('name')->all();
        $validator = Validator::make($request->all(), [
            'description' => 'required|string|max:'.$config['description_length'],
            'tags' => 'required|array|min:1|max:'.$config['max_tags'],
            'tags.*' => ['string', 'distinct', Rule::in(array_merge(...array_map(fn ($group) => array_keys($group['tags']), $config['tags'])))],
            'hero' => ['required', 'string', Rule::in($heroes)],
            'keep_players' => 'required|boolean',
            'accept_terms' => 'sometimes|boolean',
        ]);
        if ($validator->fails()) {
            return response()->json(['status' => 'invalid', 'message' => 'Add a description, a tag and a hero.', 'errors' => $validator->errors()], 422);
        }

        $board = BattlenetDashboardBoard::where('battlenet_accounts_id', $accountId)->where('board_id', $boardId)->firstOrFail();
        $dashboard = app(DashboardController::class);
        $cards = $dashboard->cardsFor($boardId);
        if (! $cards) {
            return response()->json(['status' => 'invalid', 'message' => 'This board is empty. Add something to it first.'], 422);
        }

        $others = BattlenetPublishedBoard::where('battlenet_accounts_id', $accountId)->where('board_id', '<>', $boardId)
            ->where(fn ($query) => $query->whereNotNull('live_at')->orWhere(fn ($query) => $query->whereNotNull('waiting_at')->whereNull('rejected_at')))->count();
        if ($others >= $config['max_boards']) {
            return response()->json(['status' => 'limit', 'message' => "You can have at most {$config['max_boards']} boards published. Take one down first."], 422);
        }
        if (! BattlenetDashboardAccount::agrees($accountId, $request->boolean('accept_terms'))) {
            return response()->json(['status' => 'terms', 'message' => 'Agree to the Board Terms first.'], 422);
        }
        if (! RateLimiter::attempt("dashboard-publish:$accountId", $config['per_day'], fn () => true, 86400)) {
            return response()->json(['status' => 'limit', 'message' => "You can publish {$config['per_day']} times a day. Try again tomorrow."], 429);
        }

        $published = BattlenetPublishedBoard::firstOrNew(['board_id' => $boardId]);
        $published->battlenet_accounts_id = $accountId;
        $published->waiting = PublishedBoard::copy([
            'name' => $board->name,
            'description' => trim($request->input('description')),
            'tags' => array_values($request->input('tags')),
            'hero' => $request->input('hero'),
            'keep_players' => $request->boolean('keep_players'),
        ], [
            'home' => $board->home,
            'spots' => $board->spots ?? [],
            'instructions' => $board->instructions ?? [],
            'cards' => $cards,
            'arrows' => $dashboard->arrowsFor($boardId),
        ], $heroes, $this->globalDataService->getAllMapsKeyed()->pluck('name')->all()) + ['copied_from' => $board->copied_from];
        $published->waiting_at = now();
        $published->waiting_check = null;
        $published->rejected_at = null;
        $published->rejected_reason = null;
        $published->save();
        defer(fn () => app(BoardChecker::class)->checkWaiting($published));

        return response()->json(['status' => 'success', 'published' => $published->state()]);
    }

    public function destroy(int $boardId): JsonResponse
    {
        $accountId = Auth::user()?->battlenet_accounts_id;
        if (! $accountId) {
            return response()->json(['status' => 'unauthenticated'], 401);
        }

        BattlenetPublishedBoard::where('battlenet_accounts_id', $accountId)->where('board_id', $boardId)->firstOrFail()->takeDown();

        return response()->json(['status' => 'success', 'published' => null]);
    }
}
