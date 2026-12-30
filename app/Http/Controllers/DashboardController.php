<?php

namespace App\Http\Controllers;

use App\Models\BattlenetDashboardArrow;
use App\Models\BattlenetDashboardBoard;
use App\Models\BattlenetDashboardCard;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class DashboardController extends Controller
{
    private const MAX_CARDS = 50;

    private const MAX_BOARDS = 20;

    private const MAX_SPOTS = 30;

    private const MAX_ARROWS = 200;

    private const SIDES = ['top', 'right', 'bottom', 'left'];

    // An arrow can also start on one build of a builds list: row-0 is the first (the page's MAX_BUILD_DOTS)
    private const BUILD_SIDE = '/^row-1?\d$/D';

    // Each subject kind's list in a card's filters
    private const SUBJECT_LISTS = ['player' => 'players', 'hero' => 'heroes', 'map' => 'maps', 'role' => 'roles'];

    // Canvas px either way from the origin; well past any real board
    private const MAX_OFFSET = 100000;

    private const MIN_WIDTH = 40;

    private const MIN_HEIGHT = 20;

    private const MAX_TEXT = 5000;

    private const MAX_WIDTH = 4000;

    public function show(Request $request): View
    {
        $accountId = Auth::user()?->battlenet_accounts_id;
        // The local test user has no account row, so no boards or cards
        $boards = $accountId ? $this->boardsFor($accountId) : collect();
        $board = $boards->firstWhere('board_id', (int) $request->query('board')) ?? $boards->first();

        return $this->page($board, $boards, false, Auth::user() ? [
            'battletag' => explode('#', Auth::user()->battletag)[0],
            'blizz_id' => (int) Auth::user()->blizz_id,
            'region' => (int) Auth::user()->region,
        ] : null);
    }

    // A board shared read-only: anyone with the link, no login
    public function shared(string $token): View
    {
        $board = BattlenetDashboardBoard::where('share_token', $token)->firstOrFail();

        // Analytics is its account's own data: shown to the board's owner, to no one else
        $ownerViewing = Auth::user()?->battlenet_accounts_id === $board->battlenet_accounts_id;

        return $this->page($board, collect([$board]), true, null, $ownerViewing);
    }

    private function page(?BattlenetDashboardBoard $board, $boards, bool $readonly, ?array $ownPlayer, bool $showAnalytics = true): View
    {
        return view('Dashboard.dashboard')->with([
            'bladeGlobals' => $this->globalDataService->getBladeGlobals(),
            'board' => $board ? $this->boardData($board, ! $readonly) : null,
            'boards' => $readonly ? [] : $boards->map(fn ($item) => ['id' => $item->board_id, 'name' => $item->name])->values()->all(),
            'readonly' => $readonly,
            'hideNav' => $this->globalDataService->getDashboardHideNav(),
            'showAnalytics' => $showAnalytics,
            'cards' => $board ? $this->cardsFor($board->board_id) : [],
            'cardTypes' => [
                'max_subjects' => config('dashboard.max_subjects'),
                'groups' => config('dashboard.groups'),
                'pages' => config('dashboard.pages'),
                'cards' => config('dashboard.cards'),
                'items' => config('dashboard.items'),
                'colors' => config('dashboard.colors'),
                'text_sizes' => config('dashboard.text_sizes'),
                'shapes' => config('dashboard.shapes'),
                'arrows' => config('dashboard.arrows'),
                'blueprints' => config('dashboard.blueprints'),
            ],
            'arrows' => $board ? BattlenetDashboardArrow::where('board_id', $board->board_id)
                ->orderBy('arrow_id')
                ->get()
                ->map(fn ($arrow) => $this->arrowData($arrow))
                ->all() : [],
            // The settings window's game type, season and hero lists
            'filters' => $this->globalDataService->getFilterData(),
            'regions' => $this->globalDataService->getRegionIDtoString(),
            // Global cards start on the latest patch, as the global pages do; whole-page cards get the props their pages' blades pass
            'pageDefaults' => [
                'timeframe_type' => $this->globalDataService->getDefaultTimeframeType(),
                'timeframe' => [$this->globalDataService->getDefaultTimeframe()],
                'heroes' => $this->globalDataService->getHeroes(),
                'defaultbuildtype' => $this->globalDataService->getDefaultBuildType(),
                'advancedfiltering' => $this->globalDataService->getAdvancedFilterShowDefault(),
            ],
            // Analytics cards draw the Analytics page's own sections, which take these
            'analytics' => [
                'maps' => $this->globalDataService->getAllMapsKeyed()->map(fn ($map) => $map->name),
                'heroList' => $this->globalDataService->getHeroes(),
            ],
            // A new player card starts on the user's own account
            'ownPlayer' => $ownPlayer,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $accountId = $this->accountId();
        if (! $accountId) {
            return response()->json(['status' => 'unauthenticated'], 401);
        }

        $validator = Validator::make($request->all(), [
            'card_type' => ['required', 'string', Rule::in(array_merge(array_keys(config('dashboard.cards')), array_keys(config('dashboard.items'))))],
            'x' => 'nullable|integer|between:-'.self::MAX_OFFSET.','.self::MAX_OFFSET,
            'y' => 'nullable|integer|between:-'.self::MAX_OFFSET.','.self::MAX_OFFSET,
            'width' => 'nullable|integer|between:'.self::MIN_WIDTH.','.self::MAX_WIDTH,
            'height' => 'nullable|integer|between:'.self::MIN_HEIGHT.','.self::MAX_WIDTH,
            'filters' => 'nullable|array',
            'content' => 'nullable|array',
            'board_id' => 'required|integer',
        ]);
        if ($validator->fails()) {
            return response()->json(['status' => 'invalid', 'errors' => $validator->errors()], 422);
        }

        $boardId = $this->ownBoard($accountId, (int) $request->input('board_id'))->board_id;
        $query = BattlenetDashboardCard::where('battlenet_accounts_id', $accountId)->where('board_id', $boardId);
        if ($query->count() >= self::MAX_CARDS) {
            return response()->json(['status' => 'limit', 'message' => 'A board holds at most '.self::MAX_CARDS.' cards.'], 422);
        }

        // A sticky note, text, shape or pin
        if ($item = config('dashboard.items.'.$request->input('card_type'))) {
            $content = array_merge($item['content'], $request->input('content') ?? []);
            if ($error = $this->contentError($request->input('card_type'), $content)) {
                return response()->json(['status' => 'invalid', 'message' => $error], 422);
            }

            $card = new BattlenetDashboardCard([
                'card_type' => $request->input('card_type'),
                'position' => ((int) $query->max('position')) + 1,
                'x' => (int) $request->input('x', 0),
                'y' => (int) $request->input('y', 0),
                'width' => $request->input('width') ?? $item['width'],
                'height' => $request->input('height') ?? $item['height'],
                'opacity' => 100,
                'scale' => 100,
                'content' => $content,
            ]);
            $card->battlenet_accounts_id = $accountId;
            $card->board_id = $boardId;
            $card->save();

            return response()->json(['status' => 'success', 'card' => $this->cardData($card)]);
        }

        $type = config('dashboard.cards.'.$request->input('card_type'));
        $filters = $request->input('filters') ?? [];
        // The type's defaults, but not for what a linked card sets
        $linked = is_array($filters['arrow'] ?? null) ? array_filter($filters['arrow'], 'is_string') : [];
        $filters = array_merge(array_diff_key($type['default_filters'] ?? [], array_flip($linked), ['arrow' => true]), $filters);
        if ($error = $this->filtersError($type, $filters)) {
            return response()->json(['status' => 'invalid', 'message' => $error], 422);
        }

        $width = $request->input('width') ?? $type['default_width'] ?? 400;
        $card = new BattlenetDashboardCard([
            'card_type' => $request->input('card_type'),
            // In front of the others
            'position' => ((int) $query->max('position')) + 1,
            'x' => (int) $request->input('x', 0),
            'y' => (int) $request->input('y', 0),
            'width' => $width,
            'opacity' => 100,
            'scale' => 100,
            'filters' => $filters,
        ]);
        $card->battlenet_accounts_id = $accountId;
        $card->board_id = $boardId;
        $card->save();

        return response()->json(['status' => 'success', 'card' => $this->cardData($card)]);
    }

    public function update(Request $request, int $cardId): JsonResponse
    {
        $accountId = $this->accountId();
        if (! $accountId) {
            return response()->json(['status' => 'unauthenticated'], 401);
        }

        $validator = Validator::make($request->all(), [
            'opacity' => 'sometimes|integer|between:20,100',
            'scale' => 'sometimes|integer|between:50,100',
            'load_mode' => 'sometimes|in:smart,auto,manual',
            'filters' => 'sometimes|nullable|array',
            'content' => 'sometimes|array',
        ]);
        if ($validator->fails()) {
            return response()->json(['status' => 'invalid', 'errors' => $validator->errors()], 422);
        }

        $card = $this->ownCard($accountId, $cardId);

        if ($request->has('content')) {
            $error = config('dashboard.items.'.$card->card_type)
                ? $this->contentError($card->card_type, $request->input('content'))
                : 'Only notes, text, shapes and pins have content.';
            if ($error) {
                return response()->json(['status' => 'invalid', 'message' => $error], 422);
            }
        }

        if ($request->has('filters')) {
            // A type removed from the registry can still be moved or deleted, not re-filtered
            $type = config('dashboard.cards.'.$card->card_type);
            if (! $type) {
                return response()->json(['status' => 'invalid', 'message' => 'This card type is no longer available.'], 422);
            }
            $error = $this->filtersError($type, $request->input('filters') ?? []);
            if ($error) {
                return response()->json(['status' => 'invalid', 'message' => $error], 422);
            }
        }

        $card->fill($request->only(['opacity', 'scale', 'load_mode', 'filters', 'content']));
        $card->save();

        return response()->json(['status' => 'success', 'card' => $this->cardData($card)]);
    }

    // Every card's place and width; the list's order is the stacking order, back to front
    public function layout(Request $request): JsonResponse
    {
        $accountId = $this->accountId();
        if (! $accountId) {
            return response()->json(['status' => 'unauthenticated'], 401);
        }

        $validator = Validator::make($request->all(), [
            'cards' => 'required|array|max:'.self::MAX_CARDS,
            'cards.*.id' => 'required|integer|distinct',
            'cards.*.x' => 'required|integer|between:-'.self::MAX_OFFSET.','.self::MAX_OFFSET,
            'cards.*.y' => 'required|integer|between:-'.self::MAX_OFFSET.','.self::MAX_OFFSET,
            'cards.*.width' => 'required|integer|between:'.self::MIN_WIDTH.','.self::MAX_WIDTH,
            'cards.*.height' => 'nullable|integer|between:'.self::MIN_HEIGHT.','.self::MAX_WIDTH,
            'board_id' => 'required|integer',
        ]);
        if ($validator->fails()) {
            return response()->json(['status' => 'invalid', 'errors' => $validator->errors()], 422);
        }

        $cards = $request->input('cards');

        // Only the board's own cards; one added or deleted from another tab doesn't stop the rest from saving
        $boardId = $this->ownBoard($accountId, (int) $request->input('board_id'))->board_id;
        $ownIds = BattlenetDashboardCard::where('battlenet_accounts_id', $accountId)->where('board_id', $boardId)->pluck('dashboard_card_id')->all();
        $cards = array_filter($cards, fn ($card) => in_array((int) $card['id'], $ownIds, true));

        DB::connection('heroesprofile')->transaction(function () use ($accountId, $cards) {
            foreach (array_values($cards) as $position => $card) {
                BattlenetDashboardCard::where('battlenet_accounts_id', $accountId)
                    ->where('dashboard_card_id', (int) $card['id'])
                    ->update(array_merge([
                        'position' => $position,
                        'x' => (int) $card['x'],
                        'y' => (int) $card['y'],
                        'width' => (int) $card['width'],
                    ], isset($card['height']) ? ['height' => (int) $card['height']] : []));
            }
        });

        return response()->json(['status' => 'success', 'cards' => $this->cardsFor($boardId)]);
    }

    public function destroy(int $cardId): JsonResponse
    {
        $accountId = $this->accountId();
        if (! $accountId) {
            return response()->json(['status' => 'unauthenticated'], 401);
        }

        $this->ownCard($accountId, $cardId)->delete();
        // Its arrows go with it
        BattlenetDashboardArrow::where('battlenet_accounts_id', $accountId)
            ->where(fn ($query) => $query->where('source_card_id', $cardId)->orWhere('target_card_id', $cardId))
            ->delete();

        return response()->json(['status' => 'success']);
    }

    public function storeArrow(Request $request): JsonResponse
    {
        $accountId = $this->accountId();
        if (! $accountId) {
            return response()->json(['status' => 'unauthenticated'], 401);
        }

        $validator = Validator::make($request->all(), $this->arrowRules(true));
        if ($validator->fails()) {
            return response()->json(['status' => 'invalid', 'errors' => $validator->errors()], 422);
        }

        $boardId = $this->ownBoard($accountId, (int) $request->input('board_id'))->board_id;
        if (BattlenetDashboardArrow::where('battlenet_accounts_id', $accountId)->where('board_id', $boardId)->count() >= self::MAX_ARROWS) {
            return response()->json(['status' => 'limit', 'message' => 'A board holds at most '.self::MAX_ARROWS.' arrows.'], 422);
        }

        $style = array_merge(config('dashboard.arrows.style'), $request->input('style') ?? []);
        $error = $this->endError($accountId, $request->input('source'), $boardId, true)
            ?? $this->endError($accountId, $request->input('target'), $boardId)
            ?? $this->arrowStyleError($style);
        if ($error) {
            return response()->json(['status' => 'invalid', 'message' => $error], 422);
        }

        $arrow = new BattlenetDashboardArrow(array_merge(
            $this->endColumns('source', $request->input('source')),
            $this->endColumns('target', $request->input('target')),
            ['label' => $request->input('label'), 'pass' => $request->input('pass'), 'style' => $style],
        ));
        $arrow->battlenet_accounts_id = $accountId;
        $arrow->board_id = $boardId;
        $arrow->save();

        return response()->json(['status' => 'success', 'arrow' => $this->arrowData($arrow)]);
    }

    public function updateArrow(Request $request, int $arrowId): JsonResponse
    {
        $accountId = $this->accountId();
        if (! $accountId) {
            return response()->json(['status' => 'unauthenticated'], 401);
        }

        $validator = Validator::make($request->all(), $this->arrowRules(false));
        if ($validator->fails()) {
            return response()->json(['status' => 'invalid', 'errors' => $validator->errors()], 422);
        }

        $arrow = BattlenetDashboardArrow::where('battlenet_accounts_id', $accountId)->where('arrow_id', $arrowId)->firstOrFail();

        $columns = [];
        foreach (['source', 'target'] as $end) {
            if ($request->has($end)) {
                if ($error = $this->endError($accountId, $request->input($end), $arrow->board_id, $end === 'source')) {
                    return response()->json(['status' => 'invalid', 'message' => $error], 422);
                }
                $columns = array_merge($columns, $this->endColumns($end, $request->input($end)));
            }
        }
        if ($request->has('style')) {
            if ($error = $this->arrowStyleError($request->input('style'))) {
                return response()->json(['status' => 'invalid', 'message' => $error], 422);
            }
            $columns['style'] = $request->input('style');
        }
        if ($request->has('label')) {
            $columns['label'] = $request->input('label');
        }
        if ($request->has('pass')) {
            $columns['pass'] = $request->input('pass');
        }

        $arrow->fill($columns);
        $arrow->save();

        return response()->json(['status' => 'success', 'arrow' => $this->arrowData($arrow)]);
    }

    public function destroyArrow(int $arrowId): JsonResponse
    {
        $accountId = $this->accountId();
        if (! $accountId) {
            return response()->json(['status' => 'unauthenticated'], 401);
        }

        BattlenetDashboardArrow::where('battlenet_accounts_id', $accountId)->where('arrow_id', $arrowId)->firstOrFail()->delete();

        return response()->json(['status' => 'success']);
    }

    private function arrowRules(bool $creating): array
    {
        $required = $creating ? 'required' : 'sometimes';

        return [
            'board_id' => ($creating ? 'required' : 'sometimes').'|integer',
            'source' => $required.'|array',
            'target' => $required.'|array',
            'label' => 'sometimes|nullable|string|max:255',
            'pass' => 'sometimes|nullable|in:hero,map,role,player,build,timeframe,game_type,compare,group',
            'style' => ($creating ? 'nullable' : 'sometimes').'|array',
        ];
    }

    // One end: { card_id, side } on one of the account's own cards, or { x, y } on the canvas
    private function endError(int $accountId, mixed $end, int $boardId, bool $starts = false): ?string
    {
        if (! is_array($end)) {
            return 'An arrow end is not valid.';
        }
        if (isset($end['card_id'])) {
            if (array_diff(array_keys($end), ['card_id', 'side']) || filter_var($end['card_id'], FILTER_VALIDATE_INT) === false
                || ! (in_array($end['side'] ?? null, self::SIDES, true)
                    || ($starts && is_string($end['side'] ?? null) && preg_match(self::BUILD_SIDE, $end['side'])))) {
                return 'An arrow end is not valid.';
            }
            $owned = BattlenetDashboardCard::where('battlenet_accounts_id', $accountId)->where('board_id', $boardId)
                ->where('dashboard_card_id', (int) $end['card_id'])->exists();

            return $owned ? null : 'An arrow end is not on one of this board\'s cards.';
        }
        if (array_diff(array_keys($end), ['x', 'y'])
            || filter_var($end['x'] ?? null, FILTER_VALIDATE_INT) === false || filter_var($end['y'] ?? null, FILTER_VALIDATE_INT) === false
            || abs((int) $end['x']) > self::MAX_OFFSET || abs((int) $end['y']) > self::MAX_OFFSET) {
            return 'An arrow end is not valid.';
        }

        return null;
    }

    private function endColumns(string $end, array $value): array
    {
        $onCard = isset($value['card_id']);

        return [
            $end.'_card_id' => $onCard ? (int) $value['card_id'] : null,
            $end.'_side' => $onCard ? $value['side'] : null,
            $end.'_x' => $onCard ? null : (int) $value['x'],
            $end.'_y' => $onCard ? null : (int) $value['y'],
        ];
    }

    private function arrowStyleError(mixed $style): ?string
    {
        $arrows = config('dashboard.arrows');
        if (! is_array($style) || array_diff(array_keys($style), ['path', 'color', 'width', 'dashed', 'heads', 'bend', 'branch'])) {
            return 'This arrow has settings it does not take.';
        }
        if ((isset($style['path']) && ! in_array($style['path'], $arrows['paths'], true))
            || (isset($style['color']) && ! array_key_exists($style['color'], config('dashboard.colors')))
            || (isset($style['width']) && ! array_key_exists($style['width'], $arrows['widths']))
            || (isset($style['heads']) && ! in_array($style['heads'], $arrows['heads'], true))
            || (isset($style['dashed']) && ! is_bool($style['dashed']))) {
            return 'This arrow style is not valid.';
        }

        // bend: { x, y } from the middle between its ends; branch: { id, at }, the arrow it starts on and how far along
        $isNumber = fn ($value, $min, $max) => (is_int($value) || is_float($value)) && $value >= $min && $value <= $max;
        $bend = $style['bend'] ?? null;
        $branch = $style['branch'] ?? null;
        if ($bend !== null && (! is_array($bend) || count($bend) !== 2
            || ! $isNumber($bend['x'] ?? null, -self::MAX_OFFSET, self::MAX_OFFSET) || ! $isNumber($bend['y'] ?? null, -self::MAX_OFFSET, self::MAX_OFFSET))) {
            return 'This arrow\'s bend is not valid.';
        }
        if ($branch !== null && (! is_array($branch) || count($branch) !== 2 || ! is_int($branch['id'] ?? null) || ! $isNumber($branch['at'] ?? null, 0, 1))) {
            return 'This arrow\'s start is not valid.';
        }

        return null;
    }

    private function arrowData(BattlenetDashboardArrow $arrow): array
    {
        $end = fn (string $side) => $arrow->{$side.'_card_id'}
            ? ['card_id' => $arrow->{$side.'_card_id'}, 'side' => $arrow->{$side.'_side'}]
            : ['x' => $arrow->{$side.'_x'}, 'y' => $arrow->{$side.'_y'}];

        return [
            'id' => $arrow->arrow_id,
            'source' => $end('source'),
            'target' => $end('target'),
            'label' => $arrow->label,
            'pass' => $arrow->pass,
            'style' => $arrow->style ?? config('dashboard.arrows.style'),
        ];
    }

    public function storeBoard(Request $request): JsonResponse
    {
        $accountId = $this->accountId();
        if (! $accountId) {
            return response()->json(['status' => 'unauthenticated'], 401);
        }

        $validator = Validator::make($request->all(), ['name' => 'required|string|max:100']);
        if ($validator->fails()) {
            return response()->json(['status' => 'invalid', 'errors' => $validator->errors()], 422);
        }

        $query = BattlenetDashboardBoard::where('battlenet_accounts_id', $accountId);
        if ($query->count() >= self::MAX_BOARDS) {
            return response()->json(['status' => 'limit', 'message' => 'You can have at most '.self::MAX_BOARDS.' boards.'], 422);
        }

        $board = new BattlenetDashboardBoard(['name' => trim($request->input('name')), 'position' => ((int) $query->max('position')) + 1]);
        $board->battlenet_accounts_id = $accountId;
        $board->save();

        return response()->json(['status' => 'success', 'board' => $this->boardData($board, true)]);
    }

    // Its name, home view or saved spots
    public function updateBoard(Request $request, int $boardId): JsonResponse
    {
        $accountId = $this->accountId();
        if (! $accountId) {
            return response()->json(['status' => 'unauthenticated'], 401);
        }

        $validator = Validator::make($request->all(), [
            'name' => 'sometimes|string|max:100',
            'home' => 'sometimes|nullable|array',
            'home.x' => 'required_with:home|numeric|between:-'.self::MAX_OFFSET.','.self::MAX_OFFSET,
            'home.y' => 'required_with:home|numeric|between:-'.self::MAX_OFFSET.','.self::MAX_OFFSET,
            'home.zoom' => 'required_with:home|numeric|between:0.01,10',
            'spots' => 'sometimes|array|max:'.self::MAX_SPOTS,
            'spots.*.id' => 'required|string|max:40',
            'spots.*.name' => 'required|string|max:60',
            'spots.*.x' => 'required|numeric|between:-'.self::MAX_OFFSET.','.self::MAX_OFFSET,
            'spots.*.y' => 'required|numeric|between:-'.self::MAX_OFFSET.','.self::MAX_OFFSET,
            'spots.*.zoom' => 'required|numeric|between:0.01,10',
        ]);
        if ($validator->fails()) {
            return response()->json(['status' => 'invalid', 'errors' => $validator->errors()], 422);
        }

        $board = $this->ownBoard($accountId, $boardId);
        if ($request->has('name')) {
            $board->name = trim($request->input('name'));
        }
        if ($request->has('home')) {
            $home = $request->input('home');
            $board->home = $home ? ['x' => (float) $home['x'], 'y' => (float) $home['y'], 'zoom' => (float) $home['zoom']] : null;
        }
        if ($request->has('spots')) {
            $board->spots = array_map(fn ($spot) => [
                'id' => (string) $spot['id'],
                'name' => trim($spot['name']),
                'x' => (float) $spot['x'],
                'y' => (float) $spot['y'],
                'zoom' => (float) $spot['zoom'],
            ], array_values($request->input('spots')));
        }
        $board->save();

        return response()->json(['status' => 'success', 'board' => $this->boardData($board, true)]);
    }

    // With its cards and arrows; the last board can't go
    public function destroyBoard(int $boardId): JsonResponse
    {
        $accountId = $this->accountId();
        if (! $accountId) {
            return response()->json(['status' => 'unauthenticated'], 401);
        }

        $board = $this->ownBoard($accountId, $boardId);
        if (BattlenetDashboardBoard::where('battlenet_accounts_id', $accountId)->count() <= 1) {
            return response()->json(['status' => 'invalid', 'message' => 'Your last board can\'t be deleted.'], 422);
        }

        DB::connection('heroesprofile')->transaction(function () use ($accountId, $board) {
            BattlenetDashboardArrow::where('battlenet_accounts_id', $accountId)->where('board_id', $board->board_id)->delete();
            BattlenetDashboardCard::where('battlenet_accounts_id', $accountId)->where('board_id', $board->board_id)->delete();
            $board->delete();
        });

        return response()->json(['status' => 'success']);
    }

    // Everything on the board goes; its name, home view, spots and share link stay
    public function resetBoard(int $boardId): JsonResponse
    {
        $accountId = $this->accountId();
        if (! $accountId) {
            return response()->json(['status' => 'unauthenticated'], 401);
        }

        $board = $this->ownBoard($accountId, $boardId);
        DB::connection('heroesprofile')->transaction(function () use ($accountId, $board) {
            BattlenetDashboardArrow::where('battlenet_accounts_id', $accountId)->where('board_id', $board->board_id)->delete();
            BattlenetDashboardCard::where('battlenet_accounts_id', $accountId)->where('board_id', $board->board_id)->delete();
        });

        return response()->json(['status' => 'success']);
    }

    // Read-only sharing on or off; a new link replaces the old one, which stops working
    public function shareBoard(Request $request, int $boardId): JsonResponse
    {
        $accountId = $this->accountId();
        if (! $accountId) {
            return response()->json(['status' => 'unauthenticated'], 401);
        }

        $validator = Validator::make($request->all(), ['enabled' => 'required|boolean', 'new_link' => 'sometimes|boolean']);
        if ($validator->fails()) {
            return response()->json(['status' => 'invalid', 'errors' => $validator->errors()], 422);
        }

        $board = $this->ownBoard($accountId, $boardId);
        if (! $request->boolean('enabled')) {
            $board->share_token = null;
        } elseif (! $board->share_token || $request->boolean('new_link')) {
            $board->share_token = Str::random(40);
        }
        $board->save();

        return response()->json(['status' => 'success', 'board' => $this->boardData($board, true)]);
    }

    // The account's boards in order; a first one is made, holding any cards and arrows saved before boards existed
    private function boardsFor(int $accountId)
    {
        $boards = BattlenetDashboardBoard::where('battlenet_accounts_id', $accountId)->orderBy('position')->orderBy('board_id')->get();
        if ($boards->isNotEmpty()) {
            return $boards;
        }

        $board = new BattlenetDashboardBoard(['name' => 'My board', 'position' => 0]);
        $board->battlenet_accounts_id = $accountId;
        $board->save();

        return collect([$board]);
    }

    private function ownBoard(int $accountId, int $boardId): BattlenetDashboardBoard
    {
        return BattlenetDashboardBoard::where('battlenet_accounts_id', $accountId)->where('board_id', $boardId)->firstOrFail();
    }

    // The share token only to its owner
    private function boardData(BattlenetDashboardBoard $board, bool $owner): array
    {
        return [
            'id' => $board->board_id,
            'name' => $board->name,
            'home' => $board->home,
            'spots' => $board->spots ?? [],
            'share_token' => $owner ? $board->share_token : null,
        ];
    }

    // Always the logged-in account; never an id from the request
    private function accountId(): ?int
    {
        return Auth::user()?->battlenet_accounts_id;
    }

    // Only the card's keys, plain values; the endpoint judges the values when the card loads
    private function filtersError(array $type, array $filters): ?string
    {
        // The subject list: players, heroes, maps or roles; none for a card that isn't about any (a league's panel, your own Analytics)
        $subjectKey = ($type['subject'] ?? 'none') === 'none' ? null : (self::SUBJECT_LISTS[$type['subject']] ?? 'players');
        // A players card on picked heroes, maps or roles (the combined stats query) also lists those
        $groupKey = self::SUBJECT_LISTS[$type['group'] ?? ''] ?? null;
        $allowed = array_merge($type['filters'] ?? [], $subjectKey ? [$subjectKey] : [], $groupKey ? [$groupKey] : [], ['arrow', 'show_options'], isset($type['layouts']) ? ['layout', 'picks'] : []);

        if ($unknown = array_diff(array_keys($filters), $allowed)) {
            return 'Unknown filter: '.implode(', ', $unknown).'.';
        }

        // Picks left for an arrow to fill (a workflow): the lists, the one hero, map, role or player, timeframes and game types
        $fillable = array_values(array_filter([$subjectKey, $groupKey, ...array_intersect(['hero', 'game_map', 'role', 'player', 'timeframe', 'game_type'], $type['filters'] ?? [])]));
        $arrow = $filters['arrow'] ?? [];
        if (! is_array($arrow) || ! array_is_list($arrow) || array_diff($arrow, $fillable)) {
            return 'This card can\'t take that from a linked card.';
        }
        if (! is_bool($filters['show_options'] ?? false)) {
            return 'The options setting is not valid.';
        }
        // The Talent Picker's own: rows or columns, and the talents picked on it
        if (isset($filters['layout']) && ! in_array($filters['layout'], $type['layouts'], true)) {
            return 'The layout is not valid.';
        }
        if (isset($filters['picks']) && ! $this->arePicks($filters['picks'])) {
            return 'The talents picked are not valid.';
        }
        unset($filters['arrow'], $filters['show_options'], $filters['layout'], $filters['picks']);
        $fromArrow = fn (?string $key) => $key && in_array($key, $arrow, true) && empty($filters[$key]);

        if ($subjectKey) {
            // A Matchups card's rows may all come from compare arrows
            $fixed = ['hero' => 'hero', 'map' => 'game_map', 'role' => 'role'][$type['subject'] ?? ''] ?? null;
            $arrowRows = ($fixed && in_array($fixed, $type['filters'] ?? [], true) && ($filters[$subjectKey] ?? []) === []) || $fromArrow($subjectKey);
            if (! $arrowRows && $error = $this->subjectsError($type, $filters[$subjectKey] ?? null)) {
                return $error;
            }
            unset($filters[$subjectKey]);
        }

        if ($groupKey) {
            if (! $fromArrow($groupKey) && $error = $this->subjectsError(['subject' => $type['group'], 'max_subjects' => $type['max_subjects'] ?? null], $filters[$groupKey] ?? null)) {
                return $error;
            }
            unset($filters[$groupKey]);
        }

        // The one player a hero, map or role card is about
        if (array_key_exists('player', $filters)) {
            if (! $this->isPlayer($filters['player'])) {
                return 'The player in this card is not valid.';
            }
            unset($filters['player']);
        }

        foreach ($filters as $key => $value) {
            $values = is_array($value) ? $value : [$value];
            if (is_array($value) && (! array_is_list($value) || count($value) > 50)) {
                return "Filter {$key} is not a valid list.";
            }
            foreach ($values as $item) {
                if (! (is_null($item) || is_bool($item) || is_int($item) || is_float($item) || (is_string($item) && mb_strlen($item) <= 255))) {
                    return "Filter {$key} has an invalid value.";
                }
            }
        }

        return null;
    }

    // { hero, talents: { level: talent_id } }
    private function arePicks(mixed $picks): bool
    {
        if (! is_array($picks) || array_diff(array_keys($picks), ['hero', 'talents']) || ! is_string($picks['hero'] ?? null) || mb_strlen($picks['hero']) > 100 || ! is_array($picks['talents'] ?? null)) {
            return false;
        }

        return array_diff(array_keys($picks['talents']), [1, 4, 7, 10, 13, 16, 20]) === []
            && array_filter($picks['talents'], fn ($id) => ! is_int($id)) === [];
    }

    // A note, text, shape or pin's text and look: only its own keys, each from its list
    private function contentError(string $kind, mixed $content): ?string
    {
        if (config('dashboard.items.'.$kind.'.block')) {
            return $this->blockError($kind, $content);
        }

        $allowed = ['text', 'color', 'size', 'bold', 'italic', 'align'];
        if ($kind === 'shape') {
            $allowed[] = 'shape';
        }
        if (! is_array($content) || array_diff(array_keys($content), $allowed)) {
            return 'This item has settings it does not take.';
        }

        if (isset($content['text']) && (! is_string($content['text']) || mb_strlen($content['text']) > self::MAX_TEXT)) {
            return 'The text is at most '.self::MAX_TEXT.' characters.';
        }
        if (isset($content['color']) && ! array_key_exists($content['color'], config('dashboard.colors'))) {
            return 'Pick one of the colours.';
        }
        if (isset($content['size']) && ! array_key_exists($content['size'], config('dashboard.text_sizes'))) {
            return 'Pick one of the text sizes.';
        }
        if (isset($content['align']) && ! in_array($content['align'], ['left', 'center', 'right'], true)) {
            return 'Pick left, centre or right.';
        }
        if (isset($content['shape']) && ! in_array($content['shape'], config('dashboard.shapes'), true)) {
            return 'Pick one of the shapes.';
        }
        foreach (['bold', 'italic'] as $key) {
            if (isset($content[$key]) && ! is_bool($content[$key])) {
                return 'The text style is not valid.';
            }
        }

        return null;
    }

    // A site block's content: its own keys, short strings; a button links only to http(s) or a page of the site
    private function blockError(string $kind, mixed $content): ?string
    {
        // Empty text arrives as null (ConvertEmptyStringsToNull)
        $text = fn ($value, int $max) => $value === null || (is_string($value) && mb_strlen($value) <= $max);
        $keys = [
            'block_table' => ['header', 'rows'],
            'block_panel' => ['title', 'body'],
            'block_tabs' => ['tabs'],
            'block_stat' => ['title', 'value', 'caption'],
            'block_button' => ['text', 'href', 'color'],
            'block_hero' => ['hero'],
            'block_player' => ['player'],
            'block_timeframe' => ['timeframe', 'timeframe_type'],
            'block_game_type' => ['game_type'],
            'block_map' => ['maps'],
            'block_role' => ['roles'],
        ][$kind] ?? [];
        if (! is_array($content) || array_diff(array_keys($content), $keys)) {
            return 'This block has settings it does not take.';
        }

        switch ($kind) {
            case 'block_table':
                $rows = $content['rows'] ?? [];
                if (isset($content['header']) && ! is_bool($content['header'])) {
                    return 'The header setting is not valid.';
                }
                if (! is_array($rows) || ! array_is_list($rows) || count($rows) < 1 || count($rows) > 30) {
                    return 'A table has 1 to 30 rows.';
                }
                foreach ($rows as $row) {
                    if (! is_array($row) || ! array_is_list($row) || count($row) < 1 || count($row) > 10) {
                        return 'A table row has 1 to 10 columns.';
                    }
                    foreach ($row as $cell) {
                        if (! $text($cell, 200)) {
                            return 'A table cell is at most 200 characters.';
                        }
                    }
                }

                return null;
            case 'block_tabs':
                $tabs = $content['tabs'] ?? [];
                if (! is_array($tabs) || ! array_is_list($tabs) || count($tabs) < 1 || count($tabs) > 10) {
                    return 'Tabs have 1 to 10 tabs.';
                }
                foreach ($tabs as $tab) {
                    if (! is_array($tab) || array_diff(array_keys($tab), ['label', 'body']) || ! $text($tab['label'] ?? '', 40) || ! $text($tab['body'] ?? '', 3000)) {
                        return 'A tab is a label of up to 40 characters and up to 3000 characters of text.';
                    }
                }

                return null;
            case 'block_hero':
                return $text($content['hero'] ?? '', 100) ? null : 'The hero is not valid.';
            case 'block_player':
                return ($content['player'] ?? null) === null || $this->isPlayer($content['player']) ? null : 'The player is not valid.';
            case 'block_timeframe':
                $timeframes = $content['timeframe'] ?? [];

                return is_array($timeframes) && array_is_list($timeframes) && count($timeframes) <= 50
                    && collect($timeframes)->every(fn ($timeframe) => is_string($timeframe) && preg_match('/^\d+(\.\d+){1,3}$/', $timeframe))
                    && in_array($content['timeframe_type'] ?? null, [null, 'major', 'major_grouped', 'minor'], true)
                    ? null : 'The timeframes are not valid.';
            case 'block_game_type':
                $gameTypes = $content['game_type'] ?? [];

                return is_array($gameTypes) && array_is_list($gameTypes) && count($gameTypes) <= 10
                    && collect($gameTypes)->every(fn ($gameType) => is_string($gameType) && preg_match('/^[a-z]{1,10}$/', $gameType))
                    ? null : 'The game types are not valid.';
            case 'block_map':
            case 'block_role':
                $key = $kind === 'block_map' ? 'maps' : 'roles';
                $names = $content[$key] ?? [];

                return is_array($names) && array_is_list($names) && count($names) <= 50
                    && collect($names)->every(fn ($name) => is_string($name) && $name !== '' && mb_strlen($name) <= 100)
                    ? null : "The {$key} are not valid.";
            case 'block_button':
                $href = $content['href'] ?? '';
                if (! $text($content['text'] ?? '', 60) || ! $text($href, 300)
                    || ($href !== '' && ! preg_match('#^(https?://|/)#i', $href))
                    || ! in_array($content['color'] ?? 'teal', ['teal', 'blue', 'red'], true)) {
                    return 'A button is up to 60 characters, linking to a web address or a page of the site.';
                }

                return null;
            default:
                $limits = ['title' => 100, 'body' => 5000, 'value' => 60, 'caption' => 100];
                foreach ($content as $key => $value) {
                    if (! $text($value, $limits[$key] ?? 100)) {
                        return 'This block\'s text is too long.';
                    }
                }

                return null;
        }
    }

    private function subjectsError(array $type, mixed $subjects): ?string
    {
        $kind = array_key_exists($type['subject'], self::SUBJECT_LISTS) ? $type['subject'] : 'player';
        $plural = ['player' => 'players', 'hero' => 'heroes', 'map' => 'maps', 'role' => 'roles'][$kind];
        $max = $type['max_subjects'] ?? config('dashboard.max_subjects');

        if (! is_array($subjects) || ! array_is_list($subjects) || ! $subjects) {
            return "Pick at least one {$kind} for this card.";
        }
        if (count($subjects) > $max) {
            return "This card takes at most {$max} {$plural}.";
        }

        foreach ($subjects as $subject) {
            // A hero, map or role is its name; a player is { battletag, blizz_id, region }
            $valid = $kind === 'player'
                ? $this->isPlayer($subject)
                : is_string($subject) && $subject !== '' && mb_strlen($subject) <= 100;
            if (! $valid) {
                return "A {$kind} in this card is not valid.";
            }
        }

        return null;
    }

    // { battletag, blizz_id, region }, nothing else
    private function isPlayer(mixed $player): bool
    {
        return is_array($player) && ! array_diff(array_keys($player), ['battletag', 'blizz_id', 'region']) && count($player) === 3
            && is_string($player['battletag']) && $player['battletag'] !== '' && mb_strlen($player['battletag']) <= 100
            && filter_var($player['blizz_id'], FILTER_VALIDATE_INT) !== false
            && filter_var($player['region'], FILTER_VALIDATE_INT) !== false;
    }

    private function ownCard(int $accountId, int $cardId): BattlenetDashboardCard
    {
        return BattlenetDashboardCard::where('battlenet_accounts_id', $accountId)
            ->where('dashboard_card_id', $cardId)
            ->firstOrFail();
    }

    private function cardsFor(int $boardId): array
    {
        return BattlenetDashboardCard::where('board_id', $boardId)
            ->orderBy('position')
            ->orderBy('dashboard_card_id')
            ->get()
            ->map(fn ($card) => $this->cardData($card))
            ->all();
    }

    private function cardData(BattlenetDashboardCard $card): array
    {
        return [
            'id' => $card->dashboard_card_id,
            'card_type' => $card->card_type,
            'position' => $card->position,
            'x' => $card->x,
            'y' => $card->y,
            'width' => $card->width,
            'height' => $card->height,
            'opacity' => $card->opacity,
            'scale' => $card->scale,
            'load_mode' => $card->load_mode ?? 'smart',
            'filters' => $card->filters ?? (object) [],
            'content' => $card->content,
        ];
    }
}
