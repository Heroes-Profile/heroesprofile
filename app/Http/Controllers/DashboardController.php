<?php

namespace App\Http\Controllers;

use App\Models\BattlenetAccount;
use App\Models\BattlenetDashboardAccount;
use App\Models\BattlenetDashboardArrow;
use App\Models\BattlenetDashboardBoard;
use App\Models\BattlenetDashboardCard;
use App\Models\BattlenetDashboardRecipe;
use App\Models\BattlenetDashboardReport;
use App\Models\BattlenetDashboardVote;
use App\Models\BattlenetPublishedBoard;
use App\Models\BattletagNotAllowedDownloadReplay;
use App\Rules\GlobalTimeframeInputValidation;
use App\Services\AnalyticsService;
use App\Services\BoardChecker;
use App\Services\GlobalDataService;
use App\Services\PlayerMmrService;
use App\Support\ExampleBoards;
use App\Support\PublishedBoard;
use App\Support\Recipe;
use App\Support\RecipeMath;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use InvalidArgumentException;

class DashboardController extends Controller
{
    private const MAX_CARDS = 300;

    // Cards on a board that load wherever they are
    private const MAX_AUTO = 20;

    private const MAX_BOARDS = 4;

    // With Patreon or a paid API plan
    private const MAX_BOARDS_SUBSCRIBED = 10;

    // Some older ones are longer
    private const MAX_BOARD_NAME = 50;

    private const MAX_SPOTS = 30;

    private const MAX_ARROWS = 200;

    private const MAX_RECIPES = 50;

    // Live values in one note
    private const MAX_VALUES = 20;

    private const SIDES = ['top', 'right', 'bottom', 'left'];

    // An arrow can also start on one build of a builds list: row-0 is the first (the page's MAX_BUILD_DOTS)
    private const BUILD_SIDE = '/^row-1?\d$/D';

    // Each subject kind's list in a card's filters
    private const SUBJECT_LISTS = ['player' => 'players', 'hero' => 'heroes', 'map' => 'maps', 'role' => 'roles'];

    // Canvas px either way from the origin; well past any real board
    private const MAX_OFFSET = 200000;

    private const MIN_WIDTH = 40;

    private const MIN_HEIGHT = 20;

    private const MAX_TEXT = 5000;

    private const MAX_COMMENT = 500;

    // A global page's filters, as its URL has them
    private const MAX_QUERY = 2000;

    // Room for the site boards' areas round whole pages; the columns are smallint
    private const MAX_WIDTH = 32000;

    public function show(Request $request): View
    {
        $accountId = Auth::user()?->battlenet_accounts_id;
        // The local test user has no account row, so no boards or cards
        $boards = $accountId ? $this->boardsFor($accountId) : collect();
        $board = $boards->firstWhere('board_id', (int) $request->query('board')) ?? $boards->first();

        return $this->page($board, $boards, false, $this->ownPlayer());
    }

    private function ownPlayer(): ?array
    {
        return Auth::user() ? [
            'battletag' => explode('#', Auth::user()->battletag)[0],
            'blizz_id' => (int) Auth::user()->blizz_id,
            'region' => (int) Auth::user()->region,
        ] : null;
    }

    // A board shared read-only: anyone with the link, no login
    public function shared(string $token): View
    {
        $board = BattlenetDashboardBoard::findShared($token);
        defer(fn () => app(BoardChecker::class)->recheck($board));

        // Analytics is its account's own data: shown to the board's owner, to no one else
        $ownerViewing = Auth::user()?->battlenet_accounts_id === $board->battlenet_accounts_id;

        return $this->page($board, collect([$board]), true, null, $ownerViewing);
    }

    // A published board, for everyone; or the copy waiting for approval, as its viewers will see it, for admins
    public function published(int $id, string $copy = 'live'): View
    {
        $row = $copy === 'live' ? BattlenetPublishedBoard::findLive($id) : BattlenetPublishedBoard::whereNotNull('waiting')->findOrFail($id);
        $accountId = $this->accountId();
        $public = ['published_id' => $copy === 'live' ? $id : null,
            'votes' => BattlenetDashboardVote::counted()->where('published_id', $id)->count(),
            'voted' => $accountId && BattlenetDashboardVote::where('published_id', $id)->where('battlenet_accounts_id', $accountId)->exists(),
            'own' => $accountId === $row->battlenet_accounts_id];
        // An example as it is now, in the style its switch is on
        if ($row->example) {
            $twin = config("site_dashboard.$row->example.twin");
            $shown = $this->sitePage($twin && request()->query('board') === $twin ? $twin : $row->example);

            return $this->page(null, collect(), true, $this->ownPlayer())->with([
                'title' => $shown['board']['name'],
                'description' => __($row->description),
                'board' => $public + ['owner' => ExampleBoards::OWNER] + $shown['board'],
            ] + $shown);
        }
        $board = $row->{$copy};
        $shown = PublishedBoard::forViewer($board['board'], $this->ownPlayer());

        // Analytics cards on it are the viewer's own, as on the example boards
        return $this->page(null, collect(), true, $this->ownPlayer())->with([
            'title' => $board['name'],
            'description' => $board['description'],
            'board' => $public + ['id' => "published-$id", 'published_path' => "$id/$copy",
                // Without the number: only the name is public
                'owner' => explode('#', (string) BattlenetAccount::where('battlenet_accounts_id', $row->battlenet_accounts_id)->value('battletag'))[0], 'name' => $board['name'], 'home' => $shown['home'], 'spots' => $shown['spots'], 'instructions' => $shown['instructions'], 'share_token' => null, 'view_token' => null],
            'cards' => $shown['cards'],
            'arrows' => $shown['arrows'],
        ]);
    }

    /** A published board's snapshot, for its row in the list once that's on screen */
    public function listed(int $id): JsonResponse
    {
        $row = BattlenetPublishedBoard::listed()->whereNotNull('snapshot')->findOrFail($id, ['example', 'snapshot']);

        // An example is in the viewer's language
        return response()->json($row->example ? ['cards' => array_map($this->translated(...), $row->snapshot['cards'])] + $row->snapshot : $row->snapshot);
    }

    /** For an admin to take a snapshot of: the cards its row shows, and what they need */
    public function snapshotCards(int $id): JsonResponse
    {
        $kit = $this->kit(true, config('dashboard.publish.snapshot_player'), true);

        return response()->json($this->rowCards($id) + ['kit' => $kit, 'page_defaults' => $kit['pageDefaults']]);
    }

    /** Saves what the cards were answered (utils/boardSnapshot.js), and what they asked with */
    public function saveSnapshot(Request $request, int $id): JsonResponse
    {
        // Their keys have dots in them, which a rule for each would take as levels
        $answers = $request->validate(['answers' => 'required|array'])['answers'];
        abort_unless(array_all($answers, fn ($answer) => is_string($answer)), 422);
        $kit = $this->kit(true, config('dashboard.publish.snapshot_player'), true);
        BattlenetPublishedBoard::whereKey($id)->firstOrFail(['published_id'])->forceFill(['snapshot' => $this->rowCards($id) + [
            'at' => now()->toDateTimeString(),
            // The hero list is big, and every row has it already
            'page_defaults' => Arr::except($kit['pageDefaults'], ['heroes']),
            'answers' => $answers,
        ]])->save();

        return response()->json(['status' => 'success']);
    }

    private function rowCards(int $id): array
    {
        $row = BattlenetPublishedBoard::findLive($id);
        $player = config('dashboard.publish.snapshot_player');
        if ($row->example) {
            $example = ExampleBoards::all()[$row->example];
            $site = $this->siteBoard($row->example, $player);
            $shown = ['cards' => $site['cards'], 'arrows' => $site['arrows']];
            $on = $example['cards'] ? $this->stepCards(config("dashboard.blueprints.{$example['blueprint']}.cards"), $example['cards']) : [];
            $board = ['id' => $row->example, 'site' => true, 'name' => $site['name']];
            $listed = array_map(fn ($index) => $site['cards'][$index]['id'], $on);
        } else {
            $shown = PublishedBoard::forViewer($row->live['board'], $player);
            $board = ['id' => "published-$id", 'published_path' => "$id/live", 'name' => $row->live['name']];
            $listed = $row->live['list_cards'] ?? [];
        }

        return [
            'board' => $board + ['home' => null, 'view_token' => null],
            'cards' => $shown['cards'],
            'arrows' => $shown['arrows'],
            'listed' => $listed,
            'own_player' => $player,
        ];
    }

    /** What every board's cards need, once for all the rows */
    public function listKit(): JsonResponse
    {
        return response()->json($this->kit(true, $this->ownPlayer(), true));
    }

    // A blueprint, with the 10 latest patches for a card's or picker's '@recent' timeframe, or 4 for '@recent:4'; the
    // same for seasons. '@major' is the whole latest major patch
    private function blueprint(string $name): array
    {
        $blueprint = config("dashboard.blueprints.$name");
        $blueprint['cards'] = array_map(function ($card) {
            foreach (['filters', 'content'] as $part) {
                $timeframe = $card[$part]['timeframe'] ?? null;
                if (is_string($timeframe) && preg_match('/^@recent(?::(\d+))?$/D', $timeframe, $match)) {
                    $card[$part]['timeframe'] = $this->recentPatches((int) ($match[1] ?? 10));
                    $card[$part]['timeframe_type'] = 'minor';
                }
                if ($timeframe === '@major') {
                    $card[$part]['timeframe'] = array_map(fn ($patch) => implode('.', array_slice(explode('.', $patch), 0, 2)), $this->recentPatches(1));
                    $card[$part]['timeframe_type'] = 'major';
                }
                $season = $card[$part]['season'] ?? null;
                if (is_string($season) && preg_match('/^@recent(?::(\d+))?$/D', $season, $match)) {
                    $card[$part]['season'] = $this->recentSeasons((int) ($match[1] ?? 10));
                }
            }

            return $card;
        }, $blueprint['cards']);

        return $blueprint;
    }

    // An example board's own words, in the viewer's language
    private function translated(array $card): array
    {
        foreach (['text', 'title', 'body', 'caption', 'comment'] as $field) {
            if (is_string($card['content'][$field] ?? null) && $card['content'][$field] !== '') {
                $card['content'][$field] = __($card['content'][$field]);
            }
        }
        foreach (['name', 'comment'] as $field) {
            if (is_string($card['filters']['recipe'][$field] ?? null)) {
                $card['filters']['recipe'][$field] = __($card['filters']['recipe'][$field]);
            }
        }

        return $card;
    }

    // Newest first, from no more major patches than someone logged out may pick
    private function recentPatches(int $count): array
    {
        $patches = [];
        foreach (collect($this->globalDataService->getFilterData()->timeframes)->pluck('code')->take($count) as $patch) {
            if (! GlobalTimeframeInputValidation::withinTwoMajorPatches([...$patches, $patch])) {
                break;
            }
            $patches[] = $patch;
        }

        return $patches;
    }

    // Newest first, without any added ahead of its start
    private function recentSeasons(int $count): array
    {
        return $this->globalDataService->getSeasonsData()->where('start_date', '<=', now()->toDateTimeString())->take($count)->pluck('id')->values()->all();
    }

    // One of config/site_dashboard.php's boards; no one's board, so nothing is in the database
    private function siteBoard(string $key, ?array $ownPlayer = null): array
    {
        $cards = [];
        $arrows = [];
        $spots = [];
        $instructions = [];
        $ownPlayer ??= $this->ownPlayer();
        foreach (config("site_dashboard.$key.pages") as $name => $page) {
            $blueprint = $this->blueprint($name);
            $page += ['x' => 0, 'y' => 0, 'width' => $blueprint['width'] ?? 0, 'height' => $blueprint['height'] ?? 0];
            $first = count($cards) + 1;
            $top = null;
            foreach (array_map($this->translated(...), $blueprint['cards']) as $entry) {
                $item = config('dashboard.items.'.$entry['type']);
                $type = $item ?? config('dashboard.cards.'.$entry['type']);
                $cards[] = [
                    'id' => count($cards) + 1,
                    'card_type' => $entry['type'],
                    'position' => count($cards),
                    'x' => $page['x'] + $entry['x'],
                    'y' => $page['y'] + $entry['y'],
                    'width' => $entry['width'] ?? $type['width'] ?? $type['default_width'],
                    'height' => $entry['height'] ?? $type['height'] ?? null,
                    'opacity' => 100,
                    'scale' => 100,
                    'load_mode' => 'smart',
                    'filters' => $item ? (object) [] : (object) array_merge($type['default_filters'] ?? [], $entry['filters'] ?? []),
                    // The profile and Player Pickers open on the viewer's own account, and the other player pages follow the profile
                    'content' => $item ? array_merge($item['content'], $entry['content'] ?? [], ($entry['type'] === 'block_player' && ($entry['fill'] ?? true)) || ($entry['type'] === 'block_player_top' && empty($entry['content']['page'])) ? ['player' => $ownPlayer] : []) : null,
                ];
                if (in_array($entry['type'], ['block_player_top', 'block_global_top'], true)) {
                    $top = count($cards);
                }
            }
            // A page with no top of its own: the card links to it are about
            if ($top === null && isset($page['top'])) {
                $top = $first + $page['top'];
            }
            foreach ($blueprint['arrows'] as $arrow) {
                [$from, $to, $pass] = $arrow;
                $back = $blueprint['cards'][$from]['x'] > $blueprint['cards'][$to]['x'];
                $arrows[] = [
                    'id' => count($arrows) + 1,
                    'source' => ['card_id' => $first + $from, 'side' => $arrow[3][0] ?? ($back ? 'left' : 'right')],
                    'target' => ['card_id' => $first + $to, 'side' => $arrow[3][1] ?? ($back ? 'right' : 'left')],
                    'label' => null,
                    'pass' => $pass,
                    'style' => array_merge(config('dashboard.arrows.style'), $arrow[4] ?? []),
                ];
            }
            // One panel of steps, or several
            $steps = config("dashboard_steps.$name", []);
            foreach (is_array($steps[0][0] ?? null) ? $steps : array_filter([$steps]) as $panel) {
                $about = array_map(fn ($step) => $this->stepCards($blueprint['cards'], $step[1]), $panel);
                $ids = fn ($indexes) => array_map(fn ($index) => $first + $index, $indexes);
                $instructions[] = [
                    'cards' => $ids($this->panelBeside($blueprint['cards'], array_values(array_unique(array_merge(...$about))))),
                    'steps' => array_map(fn ($step, $cards) => ['text' => __($step[0]), 'cards' => $ids($cards)], $panel, $about),
                ];
            }
            $spots[] = ['id' => $name, 'name' => __($page['name']), 'path' => $page['path'] ?? null, 'section' => isset($page['section']) ? __($page['section']) : null, 'top' => $top, 'box' => [
                'x' => $page['x'] - $page['width'] / 2,
                'y' => $page['y'] - $page['height'] / 2,
                'width' => $page['width'],
                'height' => $page['view'] ?? $page['height'],
            ]];
            // Its cards that are pages of their own (Analytics' sections)
            foreach ($page['parts'] ?? [] as $index => $part) {
                $card = $cards[$first + $index - 1];
                $spots[] = ['id' => $name.'_'.$index, 'part' => true, 'name' => __($part['name']), 'path' => $part['path'], 'top' => $top, 'box' => [
                    'x' => $card['x'] - 87, 'y' => $card['y'] - 60, 'width' => $card['width'] + 174, 'height' => $page['view'] ?? $page['height'],
                ]];
            }
        }

        $style = array_merge(config('dashboard.arrows.style'), ['color' => 'teal', 'width' => 'lg']);
        $tops = array_column($spots, 'top', 'id');
        $follow = config("site_dashboard.$key.follow", []);
        foreach (array_slice($follow, 1) as $index => $name) {
            $arrows[] = [
                'id' => count($arrows) + 1,
                'source' => ['card_id' => $tops[$follow[$index]], 'side' => 'right'],
                'target' => ['card_id' => $tops[$name], 'side' => 'left'],
                'label' => null,
                'pass' => 'group',
                'style' => $style,
            ];
        }
        foreach (config("site_dashboard.$key.groups", []) as $group) {
            $cards[] = [
                'id' => count($cards) + 1,
                'card_type' => 'group',
                'position' => count($cards),
                'x' => $group['x'],
                'y' => $group['y'],
                'width' => $group['width'],
                'height' => $group['height'],
                'opacity' => 100,
                'scale' => 100,
                'load_mode' => 'smart',
                'filters' => (object) [],
                'content' => array_merge(config('dashboard.items.group.content'), ['text' => __($group['name']), 'fill' => false]),
            ];
        }

        return ['name' => __(config("site_dashboard.$key.name")), 'cards' => $cards, 'arrows' => $arrows, 'spots' => $spots, 'instructions' => $instructions];
    }

    // What a panel of steps goes beside: the smallest group around all of its cards, or with none, the
    // cards themselves, a group for the ones in it
    private function panelBeside(array $cards, array $about): array
    {
        $isOn = function (int $index, array $group) use ($cards): bool {
            $card = $cards[$index];
            $type = config('dashboard.items.'.$card['type']) ?? config('dashboard.cards.'.$card['type']);
            $x = $card['x'] + ($card['width'] ?? $type['width'] ?? $type['default_width']) / 2;
            $y = $card['y'] + 30;

            return $x >= $group['x'] && $x <= $group['x'] + $group['width'] && $y >= $group['y'] && $y <= $group['y'] + $group['height'];
        };
        $groups = array_filter($cards, fn ($card) => $card['type'] === 'group');
        uasort($groups, fn ($a, $b) => $a['width'] * $a['height'] <=> $b['width'] * $b['height']);
        $around = array_filter($groups, fn ($group) => array_all($about, fn ($index) => $isOn($index, $group)));
        if ($around) {
            return [array_key_first($around)];
        }

        $outer = array_map(fn ($index) => array_key_last(array_filter($groups, fn ($group) => $isOn($index, $group))) ?? $index, $about);

        return array_slice(array_values(array_unique($outer)), 0, 20);
    }

    // The cards a step is about (config/dashboard_steps.php), as their places in the blueprint
    private function stepCards(array $cards, string|array $on): array
    {
        if (is_array($on)) {
            return array_merge(...array_map(fn ($one) => $this->stepCards($cards, $one), $on));
        }
        [$name, $which] = explode('#', $on) + [1 => '1'];
        $found = array_keys(array_filter($cards, fn ($card) => in_array($name, [$card['type'], $card['filters']['recipe']['name'] ?? null, $card['content']['text'] ?? null], true)));

        return $which === 'all' ? $found : array_slice($found, (int) $which - 1, 1);
    }

    public function site(Request $request): View
    {
        $boards = config('site_dashboard');
        $board = $request->query('board');
        $board = is_string($board) && isset($boards[$board]) ? $board : array_key_first($boards);
        ['style' => $style] = $boards[$board];

        // Analytics cards on it are the viewer's own, unlike on a board someone shares
        return $this->page(null, collect(), true, $this->ownPlayer())->with([
            // Each is there twice, like the site and as a workflow; the list has the ones like this one
            'boards' => collect($boards)->filter(fn ($item) => $item['style'] === $style || ! $item['twin'])->map(fn ($item, $key) => ['id' => $key, 'name' => __($item['name']), 'section' => __($item['label'])])
                ->groupBy('section')->flatMap(fn ($section) => $section->sortBy(fn ($item) => Str::lower(Str::ascii($item['name']))))->values()->all(),
        ] + $this->sitePage($board));
    }

    private function sitePage(string $key): array
    {
        $site = $this->siteBoard($key);
        ['style' => $style, 'twin' => $twin] = config("site_dashboard.$key");
        $styles = $twin ? [$style => $key, ($style === 'manual' ? 'workflow' : 'manual') => $twin] : null;

        return [
            'board' => ['id' => $key, 'site' => true, 'style' => $style, 'styles' => $styles, 'name' => $site['name'], 'home' => $site['spots'][0], 'spots' => $site['spots'], 'instructions' => $site['instructions'], 'share_token' => null, 'view_token' => null],
            'cards' => $site['cards'],
            'arrows' => $site['arrows'],
            // The site's pages have the nav at their top
            'hideNav' => $style === 'manual',
        ];
    }

    // A site board as one of the account's own, theirs to change
    public function copySite(string $board): JsonResponse
    {
        $accountId = $this->accountId();
        if (! $accountId) {
            return response()->json(['status' => 'unauthenticated'], 401);
        }
        if ($full = $this->boardsFull($accountId)) {
            return $full;
        }

        return response()->json(['status' => 'success', 'board' => $this->boardData($this->copyBoard($accountId, $this->siteBoard($board), ['copied_from' => $this->publicExample($board)]), true)]);
    }

    // An example's row in the public list, whichever style it is; null before there is one
    private function publicExample(string $key): ?int
    {
        return BattlenetPublishedBoard::whereIn('example', array_filter([$key, config("site_dashboard.$key.twin")]))->value('published_id');
    }

    // A published board as one of the account's own, with their player where the owner's was
    public function copyPublished(int $id): JsonResponse
    {
        $accountId = $this->accountId();
        if (! $accountId) {
            return response()->json(['status' => 'unauthenticated'], 401);
        }
        if ($full = $this->boardsFull($accountId)) {
            return $full;
        }

        $board = BattlenetPublishedBoard::listed()->whereNull('example')->findOrFail($id)->live;
        $copy = $this->copyBoard($accountId, ['name' => $board['name']] + PublishedBoard::forViewer($board['board'], $this->ownPlayer()), [
            'home' => $board['board']['home'],
            'spots' => $board['board']['spots'] ?: null,
            'copied_from' => $id,
        ]);

        return response()->json(['status' => 'success', 'board' => $this->boardData($copy, true)]);
    }

    // $from: name, cards, arrows and instructions, as the page has them. Cards get new ids, so what points at them is changed too
    private function copyBoard(int $accountId, array $from, array $more = []): BattlenetDashboardBoard
    {
        return DB::connection('heroesprofile')->transaction(function () use ($accountId, $from, $more) {
            $copy = $this->newBoard($accountId, $from['name']);
            $ids = [];
            foreach ($from['cards'] as $entry) {
                $filters = (array) $entry['filters'];
                $card = new BattlenetDashboardCard(array_merge($entry, ['filters' => $filters ?: null]));
                $card->battlenet_accounts_id = $accountId;
                $card->board_id = $copy->board_id;
                $card->save();
                $ids[$entry['id']] = $card->dashboard_card_id;
            }
            // An end is on a card or free on the canvas
            $end = fn (array $end) => isset($end['card_id']) ? ['card_id' => $ids[$end['card_id']]] + $end : $end;
            foreach ($from['arrows'] as $entry) {
                $arrow = new BattlenetDashboardArrow(array_merge(
                    $this->endColumns('source', $end($entry['source'])),
                    $this->endColumns('target', $end($entry['target'])),
                    ['label' => $entry['label'], 'pass' => $entry['pass'], 'style' => $entry['style']],
                ));
                $arrow->battlenet_accounts_id = $accountId;
                $arrow->board_id = $copy->board_id;
                $arrow->save();
            }
            // A card deleted since is still in some instructions
            $copied = fn ($cards) => array_values(array_filter(array_map(fn ($id) => $ids[$id] ?? null, $cards)));
            $copy->forceFill($more + ['instructions' => array_map(fn ($panel) => [
                'cards' => $copied($panel['cards']),
                'steps' => array_map(fn ($step) => ['text' => $step['text'], 'cards' => $copied($step['cards'])], $panel['steps']),
            ] + $panel, $from['instructions']) ?: null])->save();

            return $copy;
        });
    }

    private function page(?BattlenetDashboardBoard $board, $boards, bool $readonly, ?array $ownPlayer, bool $showAnalytics = true): View
    {
        return view('Dashboard.dashboard')->with([
            'bladeGlobals' => $this->globalDataService->getBladeGlobals(),
            'board' => $board ? $this->boardData($board, ! $readonly) : null,
            'boards' => $readonly ? [] : $boards->map(fn ($item) => ['id' => $item->board_id, 'name' => $item->name])->values()->all(),
            'readonly' => $readonly,
            'hideNav' => $this->globalDataService->getDashboardHideNav(),
            'cards' => $board ? $this->cardsFor($board->board_id) : [],
            'arrows' => $board ? $this->arrowsFor($board->board_id) : [],
        ] + $this->kit($readonly, $ownPlayer, $showAnalytics));
    }

    // What the cards on any board need: every card type, the filters' lists and what the site's pages start on
    private function kit(bool $readonly, ?array $ownPlayer, bool $showAnalytics): array
    {
        return [
            'showAnalytics' => $showAnalytics,
            'cardTypes' => [
                'max_boards' => $maxBoards = $readonly ? 0 : $this->maxBoards(),
                // What a subscription would give, for an account without one
                'more_boards' => ! $readonly && $maxBoards < self::MAX_BOARDS_SUBSCRIBED ? [
                    'limit' => self::MAX_BOARDS_SUBSCRIBED,
                    'patreon_linked' => Auth::user()?->patreonAccount !== null,
                ] : null,
                'max_auto' => self::MAX_AUTO,
                'max_subjects' => config('dashboard.max_subjects'),
                'groups' => config('dashboard.groups'),
                'pages' => config('dashboard.pages'),
                'cards' => config('dashboard.cards'),
                'items' => config('dashboard.items'),
                'colors' => config('dashboard.colors'),
                'text_sizes' => config('dashboard.text_sizes'),
                'publish' => $readonly ? null : config('dashboard.publish'),
                'terms_accepted' => ! $readonly && $this->accountId() && BattlenetDashboardAccount::forAccount($this->accountId())->acceptedTerms(),
                'shapes' => config('dashboard.shapes'),
                'backgrounds' => config('dashboard.backgrounds'),
                'arrows' => config('dashboard.arrows'),
                'blueprints' => collect(config('dashboard.blueprints'))->whereNotNull('page')->map(function ($blueprint, $name) {
                    $blueprint = $this->blueprint($name);

                    return ['cards' => array_map($this->translated(...), $blueprint['cards'])] + $blueprint;
                })->all(),
                'player_pages' => config('dashboard.player_pages'),
                'global_pages' => config('dashboard.global_pages'),
                'note_values' => config('dashboard.note_values'),
                'feature_icons' => config('dashboard.feature_icons'),
                'recipes' => Recipe::editorOptions(),
                'guide' => config('dashboard_guide'),
                // Without the ones not uploaded yet, which have no length
                'tutorials' => ['videos' => (object) array_filter(config('dashboard_tutorials.videos'), fn ($video) => $video['seconds'] > 0)] + config('dashboard_tutorials'),
            ],
            // The settings window's game type, season and hero lists
            'filters' => $this->globalDataService->getFilterData(),
            'regions' => $this->globalDataService->getRegionIDtoString(),
            // Global cards start on the latest patch, as the global pages do; whole-page cards get the props their pages' blades pass
            'pageDefaults' => [
                'timeframe_type' => $this->globalDataService->getDefaultTimeframeType(),
                'timeframe' => [$this->globalDataService->getDefaultTimeframe()],
                // Watch and download on the profile's recent matches
                'matches' => [
                    'replayViewerAllowed' => Auth::check(),
                    'analyticsCutover' => config('analytics.cutover'),
                    'replayDownloadBlocked' => Auth::check() && BattletagNotAllowedDownloadReplay::where('battletag', Auth::user()->battletag)->exists(),
                ],
                // Match History's Compact / Expanded choice, and whose games get the Analyze button
                'match_history' => [
                    'style' => $this->globalDataService->getPlayerMatchStyle(),
                    'authenticated' => Auth::check(),
                    'own' => Auth::check() ? Auth::user()->blizz_id.'/'.Auth::user()->region : null,
                ],
                'player_game_types' => $this->globalDataService->getPlayerGameTypeDefault(),
                'mmr_game_types' => $this->globalDataService->getMMRGameTypeDefault(),
                'heroes' => $this->globalDataService->getHeroes(),
                'defaultbuildtype' => $this->globalDataService->getDefaultBuildType(),
                'advancedfiltering' => $this->globalDataService->getAdvancedFilterShowDefault(),
                // What the global pages start on, and the account's choices on them
                'global_pages' => [
                    'authenticated' => Auth::check(),
                    'game_types' => $this->globalDataService->getGameTypeDefault('multi'),
                    'herostatsbanphases' => $this->globalDataService->getHeroStatsBanPhases(),
                    'talentstatsstyle' => $this->globalDataService->getTalentStatsStyle(),
                    'talentbuilderstyle' => $this->globalDataService->getTalentBuilderStyle(),
                    'talentbuilderload' => $this->globalDataService->getTalentBuilderLoad(),
                    'talentbuilderwinrates' => $this->globalDataService->getTalentBuilderWinRates(),
                    'leaderboard_game_types' => $this->globalDataService->getGameTypeDefault('single'),
                    'leaderboard' => [
                        'defaultseason' => $this->globalDataService->getDefaultSeason(),
                        'defaultpredictionseason' => (string) $this->globalDataService->getDefaultMatchPredictionSeason(),
                        'weekssincestart' => $this->globalDataService->getWeeksSinceSeasonStart(),
                        'matchpredictionweekssincestart' => $this->globalDataService->matchPredictionGetWeeksSinceSeasonStart(),
                        'leaderboardgroupby' => $this->globalDataService->getLeaderboardGroupBy(),
                    ],
                ],
                // The home page's replays uploaded
                'replays' => [
                    'ticker' => $this->globalDataService->getReplayTicker(),
                    'max' => $this->globalDataService->getMaxReplayId(),
                    'latest_game' => $this->globalDataService->getLatestGameDate(),
                    'stale_minutes' => GlobalDataService::PARSING_STALE_MINUTES,
                ],
            ],
            // Analytics cards draw the Analytics page's own sections, which take these
            'analytics' => [
                'maps' => $this->globalDataService->getAllMapsKeyed()->map(fn ($map) => $map->name),
                'heroList' => $this->globalDataService->getHeroes(),
            ],
            // A new player card starts on the user's own account
            'ownPlayer' => $ownPlayer,
        ];
    }

    // Whether a player has the Patreon star beside their name, as their profile page shows it
    public function flair(Request $request): JsonResponse
    {
        $player = $request->validate(['blizz_id' => 'required|integer', 'region' => 'required|integer']);

        return response()->json(['patreon' => (bool) $this->globalDataService->checkIfSiteFlair($player['blizz_id'], $player['region'])]);
    }

    // A player's Hero and Team League games. Their Storm League MMR started from whichever has more, Hero League on a tie,
    // as the MMR calculation has it
    public function oldLeague(Request $request, PlayerMmrService $mmr): JsonResponse
    {
        $player = $request->validate(['blizz_id' => 'required|integer', 'region' => 'required|integer']);
        $games = collect(['hl', 'tl'])
            ->mapWithKeys(fn ($league) => [$league => $mmr->overall((int) $player['blizz_id'], (int) $player['region'], $league)])
            ->filter()
            ->map(fn ($rating) => $rating->win + $rating->loss);

        return response()->json(['game_type' => $games->sortDesc()->keys()->first(), 'games' => (object) $games->all()]);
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

        if ($request->input('load_mode') === 'auto' && $card->load_mode !== 'auto'
            && BattlenetDashboardCard::where('board_id', $card->board_id)->where('load_mode', 'auto')->count() >= self::MAX_AUTO) {
            return response()->json(['status' => 'limit', 'message' => __('This board already has :count cards set to Auto.', ['count' => self::MAX_AUTO])], 422);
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
        $own = BattlenetDashboardCard::where('battlenet_accounts_id', $accountId)->where('board_id', $boardId)
            ->get(['dashboard_card_id', 'position', 'x', 'y', 'width', 'height'])->keyBy('dashboard_card_id');
        $cards = array_filter($cards, fn ($card) => $own->has((int) $card['id']));

        // Only what changed is written: a card brought to the front goes past the last position, the rest keep theirs
        DB::connection('heroesprofile')->transaction(function () use ($own, $cards) {
            $last = -1;
            foreach ($cards as $card) {
                $row = $own[(int) $card['id']];
                $last = max($last + 1, $row->position);
                $row->fill(array_merge([
                    'position' => $last,
                    'x' => (int) $card['x'],
                    'y' => (int) $card['y'],
                    'width' => (int) $card['width'],
                ], isset($card['height']) ? ['height' => (int) $card['height']] : []))->save();
            }
        });

        return response()->json(['status' => 'success', 'cards' => $own->keys()->all()]);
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
            'pass' => 'sometimes|nullable|in:hero,map,role,player,friend,build,timeframe,game_type,compare,group,all_hero,all_map,all_role,numbers,ngs_team',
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
        if (! is_array($style) || array_diff(array_keys($style), ['path', 'color', 'width', 'dashed', 'heads', 'dot', 'bend', 'branch'])) {
            return 'This arrow has settings it does not take.';
        }
        if ((isset($style['path']) && ! in_array($style['path'], $arrows['paths'], true))
            || (isset($style['color']) && ! array_key_exists($style['color'], config('dashboard.colors')))
            || (isset($style['width']) && ! array_key_exists($style['width'], $arrows['widths']))
            || (isset($style['heads']) && ! in_array($style['heads'], $arrows['heads'], true))
            || (isset($style['dashed']) && ! is_bool($style['dashed']))
            || (isset($style['dot']) && ! is_bool($style['dot']))) {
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

        $validator = Validator::make($request->all(), ['name' => 'required|string|max:'.self::MAX_BOARD_NAME]);
        if ($validator->fails()) {
            return response()->json(['status' => 'invalid', 'errors' => $validator->errors()], 422);
        }

        if ($full = $this->boardsFull($accountId)) {
            return $full;
        }

        return response()->json(['status' => 'success', 'board' => $this->boardData($this->newBoard($accountId, trim($request->input('name'))), true)]);
    }

    private function boardsFull(int $accountId): ?JsonResponse
    {
        $limit = $this->maxBoards();

        return BattlenetDashboardBoard::where('battlenet_accounts_id', $accountId)->count() >= $limit
            ? response()->json(['status' => 'limit', 'message' => "You can have at most $limit boards."], 422) : null;
    }

    private function newBoard(int $accountId, string $name): BattlenetDashboardBoard
    {
        $board = new BattlenetDashboardBoard(['name' => $name, 'position' => ((int) BattlenetDashboardBoard::where('battlenet_accounts_id', $accountId)->max('position')) + 1]);
        $board->battlenet_accounts_id = $accountId;
        $board->save();

        return $board;
    }

    // Its name, home view, saved spots or instructions
    public function updateBoard(Request $request, int $boardId): JsonResponse
    {
        $accountId = $this->accountId();
        if (! $accountId) {
            return response()->json(['status' => 'unauthenticated'], 401);
        }

        $validator = Validator::make($request->all(), [
            'name' => 'sometimes|string|max:'.self::MAX_BOARD_NAME,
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
            // Panels: the cards each is beside, and its steps
            'instructions' => 'sometimes|array|max:20',
            'instructions.*.cards' => 'present|array|max:20',
            'instructions.*.cards.*' => 'integer|min:1',
            'instructions.*.steps' => 'present|array|max:30',
            'instructions.*.steps.*.text' => 'present|nullable|string|max:1000',
            'instructions.*.steps.*.cards' => 'present|array|max:20',
            'instructions.*.steps.*.cards.*' => 'integer|min:1',
            // Where it was moved to, from its cards' corner
            'instructions.*.x' => 'nullable|integer|between:-'.self::MAX_OFFSET.','.self::MAX_OFFSET,
            'instructions.*.y' => 'nullable|integer|between:-'.self::MAX_OFFSET.','.self::MAX_OFFSET,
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
        if ($request->has('instructions')) {
            $ids = fn ($cards) => array_map('intval', array_values($cards));
            $board->instructions = array_map(fn ($panel) => [
                ...(isset($panel['x'], $panel['y']) ? ['x' => (int) $panel['x'], 'y' => (int) $panel['y']] : []),
                'cards' => $ids($panel['cards']),
                'steps' => array_map(fn ($step) => ['text' => (string) $step['text'], 'cards' => $ids($step['cards'])], array_values($panel['steps'])),
            ], array_values($request->input('instructions')));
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
            // One that's public stays up; one never approved goes with it
            BattlenetPublishedBoard::where('board_id', $board->board_id)->whereNull('live_at')->first()?->takeDown();
            BattlenetDashboardReport::where('board_id', $board->board_id)->delete();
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

        $validator = Validator::make($request->all(), ['enabled' => 'required|boolean', 'new_link' => 'sometimes|boolean', 'accept_terms' => 'sometimes|boolean']);
        if ($validator->fails()) {
            return response()->json(['status' => 'invalid', 'errors' => $validator->errors()], 422);
        }

        $board = $this->ownBoard($accountId, $boardId);
        if ($request->boolean('enabled') && ! BattlenetDashboardAccount::agrees($accountId, $request->boolean('accept_terms'))) {
            return response()->json(['status' => 'terms', 'message' => 'Agree to the Board Terms first.'], 422);
        }
        if (! $request->boolean('enabled')) {
            $board->share_token = null;
        } elseif (! $board->share_token || $request->boolean('new_link')) {
            $board->share_token = Str::random(40);
        }
        $board->save();
        if ($board->share_token) {
            app(BoardChecker::class)->check($board);
        }

        return response()->json(['status' => 'success', 'board' => $this->boardData($board, true)]);
    }

    // A viewer's report of a shared board. Enough of them turn its link off until an admin has looked
    public function reportShared(Request $request, string $token): JsonResponse
    {
        $accountId = $this->accountId();
        if (! $accountId) {
            return response()->json(['status' => 'unauthenticated'], 401);
        }

        $validator = Validator::make($request->all(), ['reason' => 'required|string|max:500']);
        if ($validator->fails()) {
            return response()->json(['status' => 'invalid', 'message' => 'Say what\'s wrong, in up to 500 characters.'], 422);
        }

        $board = BattlenetDashboardBoard::findShared($token);
        if (BattlenetDashboardReport::add($board->board_id, false, $accountId, trim($request->input('reason')))) {
            $board->forceFill(['share_state' => 'reported'])->save();
        }

        return response()->json(['status' => 'success']);
    }

    // What people agree to before they share or publish a board
    public function terms(): View
    {
        return view('Dashboard.terms')->with(['bladeGlobals' => $this->globalDataService->getBladeGlobals()]);
    }

    // The recipes an account has saved by name. A card keeps a copy, so changing or deleting one here changes no card
    public function recipes(): JsonResponse
    {
        $accountId = $this->accountId();
        if (! $accountId) {
            return response()->json(['status' => 'unauthenticated'], 401);
        }

        $recipes = BattlenetDashboardRecipe::where('battlenet_accounts_id', $accountId)->orderBy('name')->orderBy('recipe_id')->get();

        return response()->json(['status' => 'success', 'recipes' => $recipes->map(fn ($recipe) => $this->recipeData($recipe))->all()]);
    }

    public function storeRecipe(Request $request): JsonResponse
    {
        $accountId = $this->accountId();
        if (! $accountId) {
            return response()->json(['status' => 'unauthenticated'], 401);
        }
        $forPlayer = $request->boolean('for_player');
        if ($error = $this->savedRecipeError($request, $forPlayer)) {
            return response()->json(['status' => 'invalid', 'message' => __($error)], 422);
        }

        $names = BattlenetDashboardRecipe::where('battlenet_accounts_id', $accountId)->pluck('name')->map(fn ($name) => mb_strtolower($name))->all();
        if (count($names) >= self::MAX_RECIPES) {
            return response()->json(['status' => 'limit', 'message' => __('You can save up to :count recipes.', ['count' => self::MAX_RECIPES])], 422);
        }

        // One copied from a shared board can have the name of one they have
        $given = $name = trim($request->input('name'));
        for ($number = 2; in_array(mb_strtolower($name), $names, true); $number++) {
            $name = mb_substr($given, 0, 56).' '.$number;
        }

        $recipe = new BattlenetDashboardRecipe(['name' => $name, 'for_player' => $forPlayer, 'recipe' => Arr::except($request->input('recipe'), 'name')]);
        $recipe->battlenet_accounts_id = $accountId;
        $recipe->save();

        return response()->json(['status' => 'success', 'recipe' => $this->recipeData($recipe)]);
    }

    // New steps under the same name
    public function updateRecipe(Request $request, int $recipeId): JsonResponse
    {
        $accountId = $this->accountId();
        if (! $accountId) {
            return response()->json(['status' => 'unauthenticated'], 401);
        }

        $recipe = $this->ownRecipe($accountId, $recipeId);
        if ($error = $this->savedRecipeError($request, $recipe->for_player)) {
            return response()->json(['status' => 'invalid', 'message' => __($error)], 422);
        }
        $recipe->recipe = Arr::except($request->input('recipe'), 'name');
        $recipe->save();

        return response()->json(['status' => 'success', 'recipe' => $this->recipeData($recipe)]);
    }

    public function destroyRecipe(int $recipeId): JsonResponse
    {
        $accountId = $this->accountId();
        if (! $accountId) {
            return response()->json(['status' => 'unauthenticated'], 401);
        }

        $this->ownRecipe($accountId, $recipeId)->delete();

        return response()->json(['status' => 'success']);
    }

    // Checked as on a card with a hero picked; the card it's used on checks it again
    private function savedRecipeError(Request $request, bool $forPlayer): ?string
    {
        $name = $request->input('name');
        if (! is_string($name) || trim($name) === '' || mb_strlen(trim($name)) > 60) {
            return 'A saved recipe needs a name of up to 60 characters.';
        }

        return $this->recipeError($request->input('recipe'), true, $forPlayer);
    }

    private function ownRecipe(int $accountId, int $recipeId): BattlenetDashboardRecipe
    {
        return BattlenetDashboardRecipe::where('battlenet_accounts_id', $accountId)->where('recipe_id', $recipeId)->firstOrFail();
    }

    private function recipeData(BattlenetDashboardRecipe $recipe): array
    {
        return ['id' => $recipe->recipe_id, 'name' => $recipe->name, 'for_player' => $recipe->for_player, 'recipe' => $recipe->recipe];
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
            'instructions' => $board->instructions ?? [],
            'share_token' => $owner ? $board->share_token : null,
            // Why the link doesn't work, if it doesn't, and the words the check stopped at
            'share_state' => $owner ? $board->share_state : null,
            'share_found' => $owner && $board->share_state === 'flagged' ? array_column($board->share_check['problems'] ?? [], 'quote') : [],
            'published' => $owner ? BattlenetPublishedBoard::where('board_id', $board->board_id)->first()?->state() : null,
            // What a shared board's recipe cards run with
            'view_token' => $owner ? null : $board->share_token,
        ];
    }

    // Always the logged-in account; never an id from the request
    // A lapsed subscription keeps the boards it has; only adding stops
    private function maxBoards(): int
    {
        $user = Auth::user();

        return $user && app(AnalyticsService::class)->isSubscriber($user) ? self::MAX_BOARDS_SUBSCRIBED : self::MAX_BOARDS;
    }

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
        $allowed = array_merge($type['filters'] ?? [], $subjectKey ? [$subjectKey] : [], $groupKey ? [$groupKey] : [], ['arrow', 'nth', 'show_options'], ! empty($type['frameless']) ? ['bare'] : [], isset($type['layouts']) ? ['layout', 'picks'] : [], ($type['piece'] ?? '') === 'paths' ? ['picks', 'paths'] : [], $type['kind'] === 'recipe' ? ['recipe'] : []);

        if ($unknown = array_diff(array_keys($filters), $allowed)) {
            return 'Unknown filter: '.implode(', ', $unknown).'.';
        }

        // Picks left for an arrow to fill (a workflow): the lists, the one hero, map, role or player, timeframes and game types
        $fillable = array_values(array_filter([$subjectKey, $groupKey, ...array_intersect(['hero', 'game_map', 'role', 'player', 'friend', 'timeframe', 'game_type'], $type['filters'] ?? [])]));
        $arrow = $filters['arrow'] ?? [];
        if (! is_array($arrow) || ! array_is_list($arrow) || array_diff($arrow, $fillable)) {
            return 'This card can\'t take that from a linked card.';
        }
        // Which of its group's players a card about one has
        if (! in_array($filters['nth'] ?? 1, range(1, 10), true)) {
            return 'The player\'s place is not valid.';
        }
        if (! is_bool($filters['show_options'] ?? false)) {
            return 'The options setting is not valid.';
        }
        if (! is_bool($filters['bare'] ?? false)) {
            return 'The frame setting is not valid.';
        }
        // The Talent Picker's own: rows or columns, and the talents picked on it
        if (isset($filters['layout']) && ! in_array($filters['layout'], $type['layouts'], true)) {
            return 'The layout is not valid.';
        }
        if (isset($filters['picks']) && ! $this->arePicks($filters['picks'])) {
            return 'The talents picked are not valid.';
        }
        if (isset($filters['paths']) && ! $this->arePathOptions($filters['paths'])) {
            return 'The diagram\'s settings are not valid.';
        }
        if ($type['kind'] === 'recipe' && $error = $this->recipeError($filters['recipe'] ?? null, ! empty($filters['hero']) || in_array('hero', $arrow, true), in_array('player', $type['filters'], true))) {
            return $error;
        }
        unset($filters['arrow'], $filters['nth'], $filters['show_options'], $filters['bare'], $filters['layout'], $filters['picks'], $filters['paths'], $filters['recipe']);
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

        // The one player a hero, map or role card is about, and who a recipe's games are with
        foreach (['player', 'friend'] as $key) {
            if (array_key_exists($key, $filters)) {
                if (! Recipe::isPlayer($filters[$key])) {
                    return 'The player in this card is not valid.';
                }
                unset($filters[$key]);
            }
        }

        foreach ($filters as $key => $value) {
            $values = is_array($value) ? $value : [$value];
            if (is_array($value) && (! array_is_list($value) || count($value) > 50)) {
                return "Filter {$key} is not a valid list.";
            }
            foreach ($values as $item) {
                if (! (is_null($item) || is_bool($item) || is_int($item) || is_float($item) || (is_string($item) && mb_strlen($item) <= ($key === 'page_query' ? self::MAX_QUERY : 255)))) {
                    return "Filter {$key} has an invalid value.";
                }
            }
        }

        return null;
    }

    // How a recipe's rows are drawn: as a list or grid, and each one's rows of pieces unless it's the starting design.
    // The page leaves out a piece whose column or grouping is gone
    private function isRecipeDesign(mixed $design): bool
    {
        if (! is_array($design) || array_diff(array_keys($design), ['as', 'rows']) || ! in_array($design['as'] ?? null, ['list', 'grid'], true)) {
            return false;
        }
        $rows = $design['rows'] ?? [];
        if (! is_array($rows) || ! array_is_list($rows) || count($rows) > config('recipes.max_design_rows') || array_filter($rows, fn ($row) => ! is_array($row) || ! array_is_list($row))) {
            return false;
        }
        $pieces = array_merge([], ...$rows);

        return count($pieces) <= config('recipes.max_design_pieces') && collect($pieces)->every(function ($piece) {
            $kind = is_array($piece) ? $piece['piece'] ?? null : null;
            $fields = match ($kind) {
                'picture' => ['of'],
                'name' => ['of', 'size'],
                'talents' => [],
                'bar' => ['column'],
                'number' => ['column', 'size'],
                'text' => ['text', 'size'],
                default => null,
            };

            return $fields !== null && ! array_diff(array_keys($piece), ['piece', ...$fields])
                && (! in_array('of', $fields, true) || (is_string($piece['of'] ?? null) && isset(config('recipes.groups')[$piece['of']])))
                && (! in_array('column', $fields, true) || (is_string($piece['column'] ?? null) && $this->isRecipeColumn($piece['column'])))
                && ($kind !== 'text' || (is_string($piece['text'] ?? null) && mb_strlen($piece['text']) <= 200))
                && in_array($piece['size'] ?? 'md', ['sm', 'md', 'lg'], true);
        });
    }

    // Make Your Own Builds' sliders, talent levels and minimum games (utils/buildScore.js)
    private function isRecipeScore(mixed $score): bool
    {
        $percent = fn ($value) => is_int($value) && $value >= 0 && $value <= 100;
        $has = fn ($value, array $keys) => is_array($value) && count($value) === count($keys) && ! array_diff_key(array_flip($keys), $value);

        return $has($score, ['weights', 'trust', 'levels', 'min_games'])
            && $has($score['weights'], ['win_rate', 'games', 'master']) && array_all($score['weights'], $percent)
            && $percent($score['trust'])
            && is_array($score['levels']) && array_is_list($score['levels']) && count($score['levels']) <= 7
            && array_all($score['levels'], fn ($level) => is_int($level) && array_key_exists($level, config('recipes.levels')))
            && is_int($score['min_games']) && $score['min_games'] >= config('recipes.min_games.global.lowest') && $score['min_games'] <= 1_000_000;
    }

    // A recipe card's name, how it shows, and the steps App\Support\Recipe takes
    private function recipeError(mixed $recipe, bool $oneHero, bool $player): ?string
    {
        if (! is_array($recipe) || array_diff(array_keys($recipe), ['name', 'comment', 'show', 'steps', 'min_games', 'value', 'values', 'highlight', 'across', 'compare', 'design', 'score']) || strlen(json_encode($recipe)) > self::MAX_TEXT) {
            return 'The recipe is not valid.';
        }
        if (! is_string($recipe['name'] ?? '') || mb_strlen($recipe['name'] ?? '') > 60) {
            return 'A recipe\'s name is up to 60 characters.';
        }
        if (! is_string($recipe['comment'] ?? '') || mb_strlen($recipe['comment'] ?? '') > self::MAX_COMMENT) {
            return 'A comment is up to 500 characters.';
        }
        if (! in_array($recipe['show'] ?? null, ['builds', 'table', 'number', 'bars', 'lines', 'heatmap', 'scatter', 'design'], true)) {
            return 'Pick how the recipe shows.';
        }
        // The columns a chart draws
        foreach (['value', 'across'] as $axis) {
            if (isset($recipe[$axis]) && (! is_string($recipe[$axis]) || ! $this->isRecipeColumn($recipe[$axis]))) {
                return 'Pick what the chart draws.';
            }
        }

        // Several lines or bars of one grouping, and a bar that stands out by its key
        $values = $recipe['values'] ?? [];
        if (! is_array($values) || ! array_is_list($values) || count($values) > 6 || ! array_all($values, fn ($value) => is_string($value) && $this->isRecipeColumn($value))
            || ! (is_int($recipe['highlight'] ?? 0) || is_string($recipe['highlight']))) {
            return 'Pick what the chart draws.';
        }

        if (isset($recipe['design']) && ! $this->isRecipeDesign($recipe['design'])) {
            return 'The card\'s design is not valid.';
        }

        if (isset($recipe['score']) && ! $this->isRecipeScore($recipe['score'])) {
            return 'The build score is not valid.';
        }

        try {
            new Recipe($recipe, $oneHero, $player);
        } catch (InvalidArgumentException $e) {
            return $e->getMessage();
        }

        return null;
    }

    // One it can work out, calculate or compare
    private function isRecipeColumn(string $key): bool
    {
        $column = preg_replace('/^(other|diff)_/', '', $key);

        return Recipe::isMath($key) || isset(config('recipes.columns')[$column]) || Recipe::onlyStat($column) !== null;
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

    // Talent Paths' own: whose games, and the fewest a build needs
    private function arePathOptions(mixed $options): bool
    {
        return is_array($options) && ! array_diff(array_keys($options), ['show', 'min_games'])
            && in_array($options['show'] ?? 'everyone', ['everyone', 'master', 'difference'], true)
            && is_int($options['min_games'] ?? 1) && ($options['min_games'] ?? 1) >= 1 && ($options['min_games'] ?? 1) <= 1_000_000;
    }

    // A note, text, shape or pin's text and look: only its own keys, each from its list
    private function contentError(string $kind, mixed $content): ?string
    {
        if (config('dashboard.items.'.$kind.'.block')) {
            return $this->blockError($kind, $content);
        }

        if ($kind === 'background') {
            return is_array($content) && array_keys($content) === ['look'] && is_string($content['look']) && isset(config('dashboard.backgrounds')[$content['look']])
                ? null : 'Pick one of the backgrounds.';
        }

        if ($kind === 'spacer') {
            return $content === [] ? null : 'This item has settings it does not take.';
        }

        $allowed = ['text', 'color', 'size', 'bold', 'italic', 'align', 'values'];
        if ($kind === 'shape') {
            $allowed[] = 'shape';
        }
        if ($kind === 'group') {
            $allowed[] = 'fill';
        }
        if (! is_array($content) || array_diff(array_keys($content), $allowed)) {
            return 'This item has settings it does not take.';
        }

        if (isset($content['text']) && (! is_string($content['text']) || mb_strlen($content['text']) > self::MAX_TEXT)) {
            return 'The text is at most '.self::MAX_TEXT.' characters.';
        }
        if (isset($content['values']) && $error = $this->valuesError($content['values'])) {
            return $error;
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
        foreach (['bold', 'italic', 'fill'] as $key) {
            if (isset($content[$key]) && ! is_bool($content[$key])) {
                return 'The text style is not valid.';
            }
        }

        return null;
    }

    /**
     * The live values in an item's text, where it has {name}: one of the site's (site), or the first row of a recipe card on
     * the board (card, column). A card that's gone or someone else's only shows as empty: shared boards run their own cards
     */
    private function valuesError(mixed $values): ?string
    {
        if (! is_array($values) || ! array_is_list($values) || count($values) > self::MAX_VALUES) {
            return 'A note holds up to '.self::MAX_VALUES.' values.';
        }

        foreach ($values as $value) {
            $name = is_array($value) ? $value['name'] ?? null : null;
            if (! is_string($name) || $name === '' || mb_strlen($name) > 100) {
                return 'A value in this note is not valid.';
            }
            unset($value['name']);

            $keys = array_keys($value);
            sort($keys);
            $fits = match ($keys) {
                ['site'] => is_string($value['site']) && array_key_exists($value['site'], config('dashboard.note_values')),
                ['card', 'column'] => is_int($value['card']) && $value['card'] >= 0 && is_string($value['column'])
                    && (isset(config('recipes.groups')[$value['column']]) || $this->isRecipeColumn($value['column'])),
                default => false,
            };
            if (! $fits) {
                return 'A value in this note is not valid.';
            }
        }

        return null;
    }

    // A Mix: the letter each card's columns go by (a_win_rate), its steps and look. It's worked out on the page, which leaves
    // out a column that's gone
    private function mixError(array $content): ?string
    {
        $isColumn = fn ($key) => is_string($key) && preg_match('/^([a-z]_[a-z0-9_]{1,60}|math_[1-9]\d?)$/D', $key);
        $areColumns = fn ($keys) => is_array($keys) && array_is_list($keys) && count($keys) <= 200 && collect($keys)->every($isColumn);
        $inputs = $content['inputs'] ?? [];
        $steps = $content['steps'] ?? [];

        if (! is_string($content['name'] ?? '') || mb_strlen($content['name'] ?? '') > 60) {
            return 'A Mix\'s name is up to 60 characters.';
        }
        if (! is_string($content['comment'] ?? '') || mb_strlen($content['comment'] ?? '') > self::MAX_COMMENT) {
            return 'A comment is up to 500 characters.';
        }
        if (! is_array($inputs) || ! array_is_list($inputs) || count($inputs) > 26
            || ! collect($inputs)->every(fn ($input) => is_array($input) && count($input) === 2 && is_int($input['card'] ?? null) && $input['card'] >= 0 && is_string($input['as'] ?? null) && preg_match('/^[a-z]$/D', $input['as']))
            || collect($inputs)->duplicates('as')->isNotEmpty()) {
            return 'The cards in this Mix are not valid.';
        }
        if (! in_array($content['show'] ?? 'table', ['table', 'number', 'bars', 'lines', 'heatmap', 'scatter'], true)
            || ! $areColumns($content['hidden'] ?? []) || ! $areColumns($content['up'] ?? [])
            || (isset($content['across']) && ! $isColumn($content['across']))) {
            return 'Pick what the Mix shows.';
        }
        if (! is_array($steps) || ! array_is_list($steps) || count($steps) > config('recipes.max_steps')) {
            return 'A Mix has up to '.config('recipes.max_steps').' steps.';
        }

        $calculated = [];
        foreach ($steps as $step) {
            $do = is_array($step) ? $step['do'] ?? null : null;
            if ($do === 'math') {
                $key = $step['key'] ?? null;
                if (! is_string($key) || ! Recipe::isMath($key) || in_array($key, $calculated, true) || ! is_string($step['name'] ?? null) || mb_strlen($step['name']) > 40
                    || ! in_array($step['format'] ?? null, ['number', 'percent'], true)) {
                    return 'Calculate: name the column.';
                }
                $calculated[] = $key;
                try {
                    $parts = $step['parts'] ?? null;
                    new RecipeMath($parts, is_array($parts) ? array_values(array_filter(array_column($parts, 'col'), $isColumn)) : []);
                } catch (InvalidArgumentException $e) {
                    return $e->getMessage();
                }
                $fits = ! array_diff(array_keys($step), ['do', 'key', 'name', 'format', 'parts']);
            } elseif ($do === 'sort') {
                $fits = ! array_diff(array_keys($step), ['do', 'by', 'direction']) && in_array($step['direction'] ?? null, ['asc', 'desc'], true)
                    && ($isColumn($step['by'] ?? null) || (is_string($step['by'] ?? null) && config('recipes.groups.'.$step['by'].'.ordered')));
            } else {
                $fits = $do === 'keep' && ! array_diff(array_keys($step), ['do', 'how', 'count', 'column', 'value']) && match ($step['how'] ?? null) {
                    'complete' => true,
                    'top' => is_int($step['count'] ?? null) && $step['count'] >= 1 && $step['count'] <= config('recipes.max_rows'),
                    'at_least', 'at_most' => $isColumn($step['column'] ?? null) && (is_int($step['value'] ?? null) || is_float($step['value'] ?? null)) && abs($step['value']) <= 1e12,
                    default => false,
                };
            }
            if (! $fits) {
                return 'A step in this Mix is not valid.';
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
            'block_search' => ['button'],
            'block_feature' => ['icon', 'title', 'body', 'buttons'],
            'block_hero' => ['hero'],
            'block_player' => ['player'],
            'block_player_top' => ['title', 'player', 'game_type', 'season', 'start_date', 'end_date', 'page', 'more'],
            'block_global_top' => ['page', 'query', 'hero', 'ally_enemy'],
            'block_timeframe' => ['timeframe', 'timeframe_type'],
            'block_game_type' => ['game_type'],
            'block_old_league' => ['storm'],
            'block_friends' => ['friend'],
            'block_match_players' => ['replay_id'],
            'block_map' => ['maps'],
            'block_role' => ['roles'],
            'block_combine' => ['how'],
            'block_mix' => ['name', 'comment', 'inputs', 'steps', 'hidden', 'show', 'up', 'across'],
        ][$kind] ?? [];
        if (! is_array($content) || array_diff(array_keys($content), $keys)) {
            return 'This block has settings it does not take.';
        }

        $isGameTypes = fn ($gameTypes) => is_array($gameTypes) && array_is_list($gameTypes) && count($gameTypes) <= 10
            && collect($gameTypes)->every(fn ($gameType) => is_string($gameType) && preg_match('/^[a-z]{1,10}$/', $gameType));
        $link = fn ($href) => $text($href, 300) && ($href === null || $href === '' || preg_match('#^(https?://|/)#i', $href));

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
                return ($content['player'] ?? null) === null || Recipe::isPlayer($content['player']) ? null : 'The player is not valid.';
            case 'block_player_top':
                $dates = [$content['start_date'] ?? null, $content['end_date'] ?? null];
                $seasons = $content['season'] ?? [];
                $page = $content['page'] ?? null;
                $more = $content['more'] ?? [];
                if ($page !== null && (! is_string($page) || ! config("dashboard.player_pages.$page"))) {
                    return 'The page is not valid.';
                }
                // That page's other filters: a value or a list each
                if (! is_array($more) || array_diff(array_keys($more), config("dashboard.player_pages.$page.filters") ?? [])
                    || collect($more)->contains(fn ($value) => ! collect(is_array($value) ? $value : [$value])->every(fn ($item) => $item === null || is_int($item) || (is_string($item) && mb_strlen($item) <= 100)) || (is_array($value) && (! array_is_list($value) || count($value) > 100)))) {
                    return 'The player or filters are not valid.';
                }

                return $text($content['title'] ?? '', 100)
                    && (($content['player'] ?? null) === null || Recipe::isPlayer($content['player']))
                    && $isGameTypes($content['game_type'] ?? [])
                    && is_array($seasons) && array_is_list($seasons) && count($seasons) <= 100 && collect($seasons)->every(fn ($season) => is_int($season))
                    && collect($dates)->every(fn ($date) => $date === null || (is_string($date) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)))
                    ? null : 'The player or filters are not valid.';
            case 'block_global_top':
                return is_string($content['page'] ?? null) && config('dashboard.global_pages.'.$content['page'])
                    && $text($content['query'] ?? '', self::MAX_QUERY) && $text($content['hero'] ?? '', 100) && $text($content['ally_enemy'] ?? '', 100)
                    ? null : 'The page or its filters are not valid.';
            case 'block_timeframe':
                $timeframes = $content['timeframe'] ?? [];

                return is_array($timeframes) && array_is_list($timeframes) && count($timeframes) <= 50
                    && collect($timeframes)->every(fn ($timeframe) => is_string($timeframe) && preg_match('/^\d+(\.\d+){1,3}$/', $timeframe))
                    && in_array($content['timeframe_type'] ?? null, [null, 'major', 'major_grouped', 'minor'], true)
                    ? null : 'The timeframes are not valid.';
            case 'block_game_type':
                return $isGameTypes($content['game_type'] ?? []) ? null : 'The game types are not valid.';
            case 'block_friends':
                return ($content['friend'] ?? null) === null || Recipe::isPlayer($content['friend']) ? null : 'The player is not valid.';
            case 'block_match_players':
                return ($content['replay_id'] ?? null) === null || (is_int($content['replay_id']) && $content['replay_id'] > 0) ? null : 'The match is not valid.';
            case 'block_old_league':
                return is_bool($content['storm'] ?? true) ? null : 'The Storm League setting is not valid.';
            case 'block_map':
            case 'block_role':
                $key = $kind === 'block_map' ? 'maps' : 'roles';
                $names = $content[$key] ?? [];

                return is_array($names) && array_is_list($names) && count($names) <= 50
                    && collect($names)->every(fn ($name) => is_string($name) && $name !== '' && mb_strlen($name) <= 100)
                    ? null : "The {$key} are not valid.";
            case 'block_combine':
                return in_array($content['how'] ?? null, ['all', 'any', 'first'], true) ? null : 'Pick how the lists are combined.';
            case 'block_mix':
                return $this->mixError($content);
            case 'block_button':
                if (! $text($content['text'] ?? '', 60) || ! $link($content['href'] ?? '')
                    || ! in_array($content['color'] ?? 'teal', ['teal', 'blue', 'red'], true)) {
                    return 'A button is up to 60 characters, linking to a web address or a page of the site.';
                }

                return null;
            case 'block_search':
                return is_bool($content['button'] ?? false) ? null : 'The search is a box or a button.';
            case 'block_feature':
                $buttons = $content['buttons'] ?? [];
                if (! in_array($content['icon'] ?? null, config('dashboard.feature_icons'), true) || ! $text($content['title'] ?? '', 100) || ! $text($content['body'] ?? '', 500)) {
                    return 'A feature card is an icon, a title of up to 100 characters and up to 500 characters of text.';
                }
                if (! is_array($buttons) || ! array_is_list($buttons) || count($buttons) > 2
                    || ! collect($buttons)->every(fn ($button) => is_array($button) && ! array_diff(array_keys($button), ['text', 'href']) && $text($button['text'] ?? '', 60) && $link($button['href'] ?? ''))) {
                    return 'A feature card has up to 2 buttons, linking to a web address or a page of the site.';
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
                ? Recipe::isPlayer($subject)
                : is_string($subject) && $subject !== '' && mb_strlen($subject) <= 100;
            if (! $valid) {
                return "A {$kind} in this card is not valid.";
            }
        }

        return null;
    }

    // { battletag, blizz_id, region }, nothing else
    private function ownCard(int $accountId, int $cardId): BattlenetDashboardCard
    {
        return BattlenetDashboardCard::where('battlenet_accounts_id', $accountId)
            ->where('dashboard_card_id', $cardId)
            ->firstOrFail();
    }

    public function cardsFor(int $boardId): array
    {
        return BattlenetDashboardCard::where('board_id', $boardId)
            ->orderBy('position')
            ->orderBy('dashboard_card_id')
            ->get()
            ->map(fn ($card) => $this->cardData($card))
            ->all();
    }

    public function arrowsFor(int $boardId): array
    {
        return BattlenetDashboardArrow::where('board_id', $boardId)
            ->orderBy('arrow_id')
            ->get()
            ->map(fn ($arrow) => $this->arrowData($arrow))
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
