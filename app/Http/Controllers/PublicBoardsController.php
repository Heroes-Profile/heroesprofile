<?php

namespace App\Http\Controllers;

use App\Models\BattlenetAccount;
use App\Models\BattlenetDashboardReport;
use App\Models\BattlenetDashboardVote;
use App\Models\BattlenetPublishedBoard;
use App\Support\ExampleBoards;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;
use Illuminate\View\View;

/** The list of published dashboard boards, for everyone. Its filters are its URL's, so a filtered list can be linked to */
class PublicBoardsController extends Controller
{
    private const PER_PAGE = 20;

    public function show(Request $request): View
    {
        return view('Dashboard.boards')->with([
            'bladeGlobals' => $this->globalDataService->getBladeGlobals(),
            'found' => $this->find($request),
            'picked' => $this->picked($request),
            'heroes' => $this->globalDataService->getHeroes()->pluck('name')->sort()->values()->all(),
            'maps' => $this->globalDataService->getAllMapsKeyed()->pluck('name')->sort()->values()->all(),
            'tags' => config('dashboard.publish.tags'),
        ]);
    }

    public function search(Request $request): JsonResponse
    {
        return response()->json($this->find($request));
    }

    /** Adds the account's upvote of a board, or takes it back */
    public function vote(Request $request, int $id): JsonResponse
    {
        $accountId = Auth::user()?->battlenet_accounts_id;
        if (! $accountId) {
            return response()->json(['status' => 'unauthenticated'], 401);
        }

        $up = $request->validate(['up' => 'required|boolean'])['up'];
        $board = BattlenetPublishedBoard::listed()->findOrFail($id, ['published_id', 'battlenet_accounts_id']);
        if ($board->battlenet_accounts_id === $accountId) {
            return response()->json(['status' => 'invalid', 'message' => 'You can\'t upvote your own board.'], 422);
        }

        $vote = ['published_id' => $id, 'battlenet_accounts_id' => $accountId];
        if ($up) {
            BattlenetDashboardVote::firstOrCreate($vote);
        } else {
            BattlenetDashboardVote::where($vote)->delete();
        }

        return response()->json(['status' => 'success', 'voted' => (bool) $up, 'votes' => BattlenetDashboardVote::counted()->where('published_id', $id)->count()]);
    }

    /** A viewer's report; enough of them hide the board until an admin has looked at it */
    public function report(Request $request, int $id): JsonResponse
    {
        $accountId = Auth::user()?->battlenet_accounts_id;
        if (! $accountId) {
            return response()->json(['status' => 'unauthenticated'], 401);
        }

        $validator = Validator::make($request->all(), ['reason' => 'required|string|max:500']);
        if ($validator->fails()) {
            return response()->json(['status' => 'invalid', 'message' => 'Say what\'s wrong, in up to 500 characters.'], 422);
        }

        $board = BattlenetPublishedBoard::listed()->whereNull('example')->findOrFail($id, ['published_id', 'board_id']);
        if (BattlenetDashboardReport::add($board->board_id, true, $accountId, trim($request->input('reason')))) {
            $board->forceFill(['reported_at' => now()])->save();
        }

        return response()->json(['status' => 'success']);
    }

    /** What the filters are set to; anything they can't be is left out */
    private function picked(Request $request): array
    {
        $text = fn (string $key) => is_string($request->query($key)) ? mb_substr(trim($request->query($key)), 0, 100) : '';

        return [
            'search' => $text('search'),
            'tag' => $text('tag'),
            'hero' => $text('hero'),
            'map' => $text('map'),
            'style' => in_array($text('style'), ['manual', 'workflow'], true) ? $text('style') : '',
            'sort' => in_array($text('sort'), ['trending', 'top', 'name'], true) ? $text('sort') : 'newest',
        ];
    }

    private function find(Request $request): array
    {
        ExampleBoards::sync();
        $picked = $this->picked($request);
        $query = BattlenetPublishedBoard::listed();
        if ($picked['search'] !== '') {
            $like = '%'.addcslashes($picked['search'], '%_\\').'%';
            $query->where(fn ($query) => $query->where('name', 'like', $like)->orWhere('description', 'like', $like)->orWhere('words', 'like', $like));
        }
        foreach (['tag' => 'tags', 'hero' => 'heroes', 'map' => 'maps'] as $key => $column) {
            if ($picked[$key] !== '') {
                $query->whereJsonContains($column, $picked[$key]);
            }
        }
        if ($picked['style'] !== '') {
            $query->whereIn('style', [$picked['style'], 'both']);
        }
        $votes = fn ($since = null) => BattlenetDashboardVote::counted($since)->selectRaw('count(*)')->whereColumn('battlenet_dashboard_votes.published_id', 'battlenet_published_boards.published_id');
        $query->select(['published_id', 'example', 'battlenet_accounts_id', 'name', 'description', 'tags', 'style', 'live_at', 'copied_from'])->selectRaw(BattlenetPublishedBoard::SNAPSHOT_AT)->selectSub($votes(), 'votes');
        match ($picked['sort']) {
            'name' => $query->orderBy('name'),
            'top' => $query->orderByDesc('votes')->orderByDesc('live_at'),
            'trending' => $query->orderByDesc($votes(now()->subDays(config('dashboard.publish.trending_days'))))->orderByDesc('live_at'),
            default => $query->orderByDesc('live_at'),
        };

        $page = $query->orderByDesc('published_id')->paginate(self::PER_PAGE);
        $boards = $page->getCollection();
        // What a board was saved from, while that one is still up
        $originals = BattlenetPublishedBoard::listed()->whereIn('published_id', $boards->pluck('copied_from')->filter()->unique())
            ->get(['published_id', 'example', 'battlenet_accounts_id', 'name'])->keyBy('published_id');
        // pluck, not get: BattlenetAccount eager-loads Patreon and settings on every model
        $owners = BattlenetAccount::whereIn('battlenet_accounts_id', $boards->concat($originals)->pluck('battlenet_accounts_id')->unique())
            ->pluck('battletag', 'battlenet_accounts_id')->map(fn ($battletag) => explode('#', $battletag)[0]);
        $accountId = Auth::user()?->battlenet_accounts_id;
        $voted = $accountId ? BattlenetDashboardVote::where('battlenet_accounts_id', $accountId)->whereIn('published_id', $boards->modelKeys())->pluck('published_id')->all() : [];
        $owner = fn (BattlenetPublishedBoard $board) => $board->example ? ExampleBoards::OWNER : $owners[$board->battlenet_accounts_id] ?? null;
        // An example is in the viewer's language
        $words = fn (BattlenetPublishedBoard $board, string $field) => $board->example ? __($board->{$field}) : $board->{$field};
        $tags = array_merge(...array_map(fn ($group) => array_map(fn ($tag) => $tag['name'], $group['tags']), config('dashboard.publish.tags')));

        return [
            'boards' => $boards->map(function (BattlenetPublishedBoard $board) use ($originals, $owner, $words, $tags, $accountId, $voted) {
                $original = $originals[$board->copied_from] ?? null;

                return [
                    'id' => $board->published_id,
                    'name' => $words($board, 'name'),
                    'description' => $words($board, 'description'),
                    'tags' => array_values(Arr::only($tags, $board->tags ?? [])),
                    // Whether its row has cards: they come from DashboardController::listed
                    'snapshot_at' => $board->snapshot_at,
                    'style' => $board->style,
                    'votes' => (int) $board->votes,
                    'voted' => in_array($board->published_id, $voted, true),
                    'own' => $board->battlenet_accounts_id === $accountId,
                    'owner' => $owner($board),
                    'live_at' => $board->live_at->toDateTimeString(),
                    'copied_from' => $original && $original->battlenet_accounts_id !== $board->battlenet_accounts_id
                        ? ['name' => $words($original, 'name'), 'owner' => $owner($original)] : null,
                ];
            })->all(),
            'total' => $page->total(),
            'page' => $page->currentPage(),
            'last' => $page->lastPage(),
        ];
    }
}
