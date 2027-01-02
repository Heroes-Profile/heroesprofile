<?php

namespace App\Http\Controllers;

use App\Models\BattlenetTrackedItem;
use App\Support\AnalyticalDb;
use App\Support\AnalyticalDbPlayerFilters;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** The players an account keeps track of (the dashboard's Tracked Players card). Every call is the account's own list */
class DashboardTrackedController extends Controller
{
    private const MAX_PLAYERS = 500;

    private const MAX_COMMENTS = 50;

    public function index(): JsonResponse
    {
        return response()->json(['players' => $this->described($this->own()->orderByDesc('score')->orderByDesc('tracked_id')->get())]);
    }

    public function store(Request $request): JsonResponse
    {
        $player = $request->validate(['blizz_id' => 'required|integer|min:1', 'region' => 'required|integer|in:1,2,3,5']);
        $player = array_map(intval(...), $player);
        $user = Auth::user();
        if ($player['blizz_id'] === (int) $user->blizz_id && $player['region'] === (int) $user->region) {
            return $this->refused('You can\'t track yourself.');
        }
        if ($this->globalDataService->isHiddenFrom($player['blizz_id'], $player['region'])
            || ! DB::table('heroesprofile.battletags')->where($player)->exists()) {
            return $this->refused('This player can\'t be tracked.');
        }
        $item = BattlenetTrackedItem::player($player['blizz_id'], $player['region']);
        if (! $this->own()->where($item)->exists() && $this->own()->count() >= self::MAX_PLAYERS) {
            return $this->refused('You can track at most '.self::MAX_PLAYERS.' players.');
        }

        $tracked = BattlenetTrackedItem::firstOrCreate(['battlenet_accounts_id' => $user->battlenet_accounts_id] + $item);

        return response()->json(['player' => $this->described(collect([$tracked]))[0] ?? null]);
    }

    /** One more up or down */
    public function vote(Request $request, int $trackedId): JsonResponse
    {
        $up = $request->validate(['up' => 'required|boolean'])['up'];
        $tracked = $this->own()->findOrFail($trackedId);
        $tracked->increment('score', $up ? 1 : -1);

        return response()->json(['score' => $tracked->refresh()->score]);
    }

    /** Adds one, newest first */
    public function comment(Request $request, int $trackedId): JsonResponse
    {
        $text = $request->validate(['text' => 'required|string|max:500'])['text'];
        $tracked = $this->own()->findOrFail($trackedId);
        $comments = $tracked->comments ?? [];
        if (count($comments) >= self::MAX_COMMENTS) {
            return $this->refused('A player can have at most '.self::MAX_COMMENTS.' comments.');
        }
        $tracked->update(['comments' => [['id' => Str::random(8), 'text' => $text, 'at' => now()->toIso8601ZuluString()], ...$comments]]);

        return response()->json(['comments' => $tracked->comments]);
    }

    public function uncomment(int $trackedId, string $commentId): JsonResponse
    {
        $tracked = $this->own()->findOrFail($trackedId);
        $tracked->update(['comments' => array_values(array_filter($tracked->comments ?? [], fn ($comment) => $comment['id'] !== $commentId)) ?: null]);

        return response()->json(['comments' => $tracked->comments ?? []]);
    }

    public function destroy(int $trackedId): JsonResponse
    {
        $this->own()->findOrFail($trackedId)->delete();

        return response()->json(['status' => 'success']);
    }

    private function own()
    {
        return BattlenetTrackedItem::where('battlenet_accounts_id', Auth::user()->battlenet_accounts_id)->where('type', 'player');
    }

    private function refused(string $message): JsonResponse
    {
        return response()->json(['status' => 'invalid', 'message' => $message], 422);
    }

    /** With their names and games with the account. Someone private or banned since is left out until they aren't */
    private function described(Collection $tracked): array
    {
        $tracked = $tracked->map(function ($row) {
            [$region, $blizzId] = array_map(intval(...), explode('-', $row->item));

            return (object) ['tracked_id' => $row->tracked_id, 'score' => $row->score, 'comments' => $row->comments ?? [], 'blizz_id' => $blizzId, 'region' => $region];
        })->reject(fn ($player) => $this->globalDataService->isHiddenFrom($player->blizz_id, $player->region));
        if ($tracked->isEmpty()) {
            return [];
        }

        // Newest battletag last, so it's the one kept
        $battletags = DB::table('heroesprofile.battletags')
            ->whereIn('blizz_id', $tracked->pluck('blizz_id'))
            ->orderBy('latest_game')
            ->get(['blizz_id', 'region', 'battletag'])
            ->mapWithKeys(fn ($row) => [$row->blizz_id.'|'.$row->region => explode('#', $row->battletag)[0]]);
        $games = $this->gamesWith($tracked);

        return $tracked->map(function ($player) use ($battletags, $games) {
            $seen = $games[$player->blizz_id.'|'.$player->region] ?? null;
            $together = (int) ($seen->together ?? 0);

            return [
                'id' => $player->tracked_id,
                'battletag' => $battletags[$player->blizz_id.'|'.$player->region] ?? null,
                'blizz_id' => $player->blizz_id,
                'region' => $player->region,
                'score' => $player->score,
                'comments' => $player->comments,
                'together' => $together,
                'against' => (int) ($seen->seen ?? 0) - $together,
            ];
        })->filter(fn ($player) => $player['battletag'] !== null)->values()->all();
    }

    /** Games the account has been in with each, and on the same team in. Custom games aren't counted, as on the player pages */
    private function gamesWith(Collection $tracked): Collection
    {
        $user = Auth::user();
        $region = (int) $user->region;
        $ids = $tracked->where('region', $region)->pluck('blizz_id')->all();
        if (! $ids) {
            return collect();
        }
        $mine = AnalyticalDbPlayerFilters::where((int) $user->blizz_id, $region, null);

        return AnalyticalDb::rows("SELECT blizz_id, count() AS seen, countIf((replay_id, team) IN (SELECT replay_id, team FROM hp.games WHERE {$mine})) AS together
            FROM hp.games WHERE replay_id IN (SELECT replay_id FROM hp.games WHERE {$mine}) AND region = {$region} AND blizz_id IN (".AnalyticalDb::ints($ids).')
            GROUP BY blizz_id')->keyBy(fn ($row) => $row->blizz_id.'|'.$region);
    }
}
