<?php

namespace App\Http\Controllers;

use App\Models\BattlenetAccount;
use App\Models\BattlenetPublishedBoard;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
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
            'sort' => $text('sort') === 'name' ? 'name' : 'newest',
        ];
    }

    private function find(Request $request): array
    {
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
            $query->where('style', $picked['style']);
        }
        $query = $picked['sort'] === 'name' ? $query->orderBy('name') : $query->orderByDesc('live_at');

        $page = $query->orderByDesc('published_id')->paginate(self::PER_PAGE, ['published_id', 'battlenet_accounts_id', 'name', 'description', 'tags', 'hero', 'style', 'live_at', 'copied_from']);
        $boards = collect($page->items());
        // What a board was saved from, while that one is still up
        $originals = BattlenetPublishedBoard::listed()->whereIn('published_id', $boards->pluck('copied_from')->filter()->unique())
            ->get(['published_id', 'battlenet_accounts_id', 'name'])->keyBy('published_id');
        // pluck, not get: BattlenetAccount eager-loads Patreon and settings on every model
        $owners = BattlenetAccount::whereIn('battlenet_accounts_id', $boards->concat($originals)->pluck('battlenet_accounts_id')->unique())
            ->pluck('battletag', 'battlenet_accounts_id')->map(fn ($battletag) => explode('#', $battletag)[0]);
        $art = $this->globalDataService->getHeroes()->pluck('short_name', 'name');
        $tags = array_merge(...array_map(fn ($group) => array_map(fn ($tag) => $tag['name'], $group['tags']), config('dashboard.publish.tags')));

        return [
            'boards' => $boards->map(function (BattlenetPublishedBoard $board) use ($originals, $owners, $art, $tags) {
                $original = $originals[$board->copied_from] ?? null;

                return [
                    'id' => $board->published_id,
                    'name' => $board->name,
                    'description' => $board->description,
                    'tags' => array_values(Arr::only($tags, $board->tags ?? [])),
                    'art' => $art[$board->hero] ?? null,
                    'style' => $board->style,
                    'owner' => $owners[$board->battlenet_accounts_id] ?? null,
                    'live_at' => $board->live_at->toDateTimeString(),
                    'copied_from' => $original && $original->battlenet_accounts_id !== $board->battlenet_accounts_id
                        ? ['name' => $original->name, 'owner' => $owners[$original->battlenet_accounts_id] ?? null] : null,
                ];
            })->all(),
            'total' => $page->total(),
            'page' => $page->currentPage(),
            'last' => $page->lastPage(),
        ];
    }
}
