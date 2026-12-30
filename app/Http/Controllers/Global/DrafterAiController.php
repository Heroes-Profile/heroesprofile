<?php

namespace App\Http\Controllers\Global;

use App\Http\Controllers\Controller;
use App\Models\DrafterAiAccount;
use App\Models\DrafterAiDecision;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Validator;

/**
 * What the Drafter's in-browser suggestions (resources/js/draft-ai) need from the server: the decision log and the
 * player lookup. The suggestions themselves are worked out in the visitor's browser.
 */
class DrafterAiController extends Controller
{
    /**
     * Stores one ban, pick, undo or finished draft made on the Drafter, with the list shown at the time
     * (drafter_ai_decisions; the migration says what each column holds). Nothing about the visitor is stored.
     */
    public function logDecision(Request $request)
    {
        if (! config('drafter.ai_enabled') || ! config('drafter.log_decisions')) {
            return response()->noContent();
        }

        $validated = Validator::make($request->all(), [
            'session_id' => 'required|uuid',
            'draft_id' => 'required|uuid',
            'event' => 'required|in:choice,skip_ban,undo,complete',
            'step' => 'required|integer|between:0,16',
            'acting_team' => 'nullable|in:you,enemy',
            'first_pick' => 'required|in:you,enemy',
            'draft' => 'present|array|max:16',
            'draft.*' => 'nullable|integer|min:0|max:65535',
            'hero_id' => 'nullable|integer|min:0|max:65535',
            'chosen_via' => 'nullable|in:list,board,skip',
            'ai_rank' => 'nullable|integer|between:1,255',
            'ai_status' => 'required|in:ready,searching,off,error',
            'ai_suggestions' => 'nullable|array|max:30',
            'ai_suggestions.*' => 'array:hero,win,share,likely',
            'ai_suggestions.*.hero' => 'required|integer|min:0|max:65535',
            'ai_suggestions.*.win' => 'present|nullable|numeric|between:0,1',
            'ai_suggestions.*.share' => 'sometimes|numeric|between:0,1',
            'ai_suggestions.*.likely' => 'sometimes|numeric|between:0,1',
            'ai_shown' => 'nullable|integer|between:0,30',
            'ai_value' => 'nullable|numeric|between:0,1',
            'ai_sims' => 'nullable|integer|min:0|max:100000',
            'ai_ms' => 'nullable|integer|min:0|max:600000',
            'ai_map' => 'nullable|string|max:40',
            'ai_tier' => 'nullable|in:low,mid,high',
            'model_version' => 'nullable|string|max:32',
            'players_entered' => 'required|boolean',
            'players_yours' => 'required|integer|between:0,5',
            'players_enemy' => 'required|integer|between:0,5',
            'players_pinned' => 'required|integer|between:0,10',
            'players_region' => 'nullable|integer|in:1,2,3,5',
        ]);

        if ($validated->fails()) {
            return response()->json(['status' => 'failure to validate inputs'], 422);
        }

        DrafterAiDecision::create($validated->validated());

        return response()->noContent();
    }

    // Name matching for the players (the rule and its constants were measured on held-out lobbies)
    private const MATCH_REGION = 10;

    private const MATCH_MMR_SCALE = 300;

    private const MATCH_MMR_UNKNOWN = 1;

    private const MATCH_RECENCY_DAYS = 30;

    private const MATCH_MARGIN = 1.5;

    private const MATCH_MIN_SCORE = 9.5;

    /**
     * The Drafter's players: each typed name or BattleTag matched to an account with skill estimates
     * (drafter_ai_accounts). A full BattleTag is looked up exactly. A bare name is ranked among the accounts with
     * that name by region, MMR close to the other players', and how recently they played; a clear winner is
     * "matched", otherwise the best four come back for the visitor to choose from. Private and banned accounts are
     * never returned.
     */
    public function matchPlayers(Request $request)
    {
        abort_unless(config('drafter.ai_enabled'), 404);

        $validated = Validator::make($request->all(), [
            'names' => 'required|array|min:1|max:10',
            'names.*' => 'required|string|max:19',
            'region' => 'nullable|integer|in:1,2,3,5',
        ]);

        if ($validated->fails()) {
            return response()->json(['status' => 'failure to validate inputs'], 422);
        }

        $names = array_values(array_unique(array_map(fn ($name) => $this->normalizeName($name), $validated->validated()['names'])));
        $region = $validated->validated()['region'] ?? null;
        $through = Cache::remember('drafter_ai_accounts_through', 3600, fn () => DrafterAiAccount::max('last_played'));
        if ($through === null) {
            return response()->json(['through' => null, 'context' => null, 'results' => array_map(fn ($name) => ['query' => $name, 'status' => 'none', 'candidates' => []], $names)]);
        }

        // Region and MMR of the players given by full BattleTag set the context for the bare names
        $known = [];
        foreach ($names as $name) {
            $tag = $this->parseTag($name);
            if ($tag && ($account = $this->accountsByTag($tag)->first())) {
                $known[] = $account;
            }
        }
        $regions = array_count_values(array_map(fn ($account) => (int) $account->region, $known));
        arsort($regions);
        $mmrs = array_values(array_filter(array_map(fn ($account) => $account->mmr, $known), fn ($mmr) => $mmr !== null));
        $context = [
            'region' => $region ?? (array_key_first($regions) ?: null),
            'mmr' => $mmrs ? array_sum($mmrs) / count($mmrs) : null,
            'asOf' => (string) $through,
        ];

        return response()->json([
            'through' => (string) $through,
            'context' => $context,
            'results' => array_map(fn ($name) => $this->matchPlayer($name, $context), $names),
        ]);
    }

    private function normalizeName(string $name): string
    {
        $name = trim($name);

        return class_exists(\Normalizer::class) ? (\Normalizer::normalize($name, \Normalizer::FORM_C) ?: $name) : $name;
    }

    private function parseTag(string $name): ?array
    {
        return preg_match('/^([^\s#]{2,12})#(\d{3,6})$/u', $name, $match) ? ['name' => $match[1], 'discriminator' => (int) $match[2]] : null;
    }

    private function accountsByTag(array $tag)
    {
        return $this->visibleAccounts(DrafterAiAccount::where('name', $tag['name'])->where('discriminator', $tag['discriminator'])
            ->orderByDesc('last_played')->limit(8)->get());
    }

    private function visibleAccounts($accounts)
    {
        $restricted = $this->globalDataService->restrictedAccountKeys();

        return $accounts->reject(fn ($account) => isset($restricted[$account->blizz_id.'|'.$account->region]))->values();
    }

    private function matchPlayer(string $name, array $context): array
    {
        $none = ['query' => $name, 'status' => 'none', 'candidates' => []];
        $tag = $this->parseTag($name);
        if ($tag) {
            $accounts = $this->accountsByTag($tag);
        } elseif (preg_match('/^[^\s#]{2,12}$/u', $name)) {
            $accounts = $this->visibleAccounts(DrafterAiAccount::where('name', $name)->limit(1000)->get());
        } else {
            return $none;
        }
        if ($accounts->isEmpty()) {
            return $none;
        }

        $asOf = strtotime($context['asOf']);
        $ranked = $accounts->map(function ($account) use ($context, $asOf) {
            $score = $context['region'] !== null && (int) $account->region === (int) $context['region'] ? self::MATCH_REGION : 0;
            $score -= $account->mmr !== null && $context['mmr'] !== null ? abs($account->mmr - $context['mmr']) / self::MATCH_MMR_SCALE : self::MATCH_MMR_UNKNOWN;
            $days = max(0, intdiv($asOf - strtotime((string) $account->last_played), 86400));
            $score += exp(-$days / self::MATCH_RECENCY_DAYS);

            return ['account' => $account, 'score' => $score];
        })->sortByDesc('score')->values();

        $clear = $ranked[0]['score'] >= self::MATCH_MIN_SCORE && ($ranked->count() === 1 || $ranked[0]['score'] - $ranked[1]['score'] >= self::MATCH_MARGIN);
        // A full BattleTag found once is that player, whatever the context says
        $matched = $clear || ($tag && $ranked->count() === 1);

        return [
            'query' => $name,
            'status' => $matched ? 'matched' : 'choose',
            'candidates' => $ranked->take($matched ? 1 : 4)->map(fn ($row) => [
                'name' => $row['account']->name,
                'discriminator' => (int) $row['account']->discriminator,
                'region' => (int) $row['account']->region,
                'mmr' => $row['account']->mmr === null ? null : (int) $row['account']->mmr,
                'lastPlayed' => substr((string) $row['account']->last_played, 0, 10),
                'games' => (int) $row['account']->games,
                'recentGames' => (int) $row['account']->recent_games,
                'topHeroes' => array_values(unpack('C*', $row['account']->top_heroes)),
                'card' => base64_encode($row['account']->card),
            ])->all(),
        ];
    }
}
