<?php

namespace App\Http\Controllers\Api\External;

use App\Http\Controllers\Controller;
use App\Http\Controllers\PreMatchController as PreMatchPageController;
use App\Http\Controllers\V2\Global\GlobalDrafterSuggestionsController;
use App\Models\Prematch;
use App\Services\GlobalDataService;
use App\Services\HeroPlaystyles;
use App\Services\LocalizedGameStrings;
use App\Services\PlayerLobbyStatsService;
use App\Services\PlayerMmrService;
use App\Support\AnalyticalDb;
use App\Support\AnalyticalDbPlayerFilters;
use App\Support\MmrStatus;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

/**
 * The uploader's in-game overlay (its Ranks build): draft suggestions, the names its screen reader matches what it
 * reads against, the pre-match page's data, and the signed-in player's own stats. Keyless and signed like the rank
 * reader's routes; the overlay's talent build and match calls go to the API's own controllers (routes/api-external.php).
 */
class OverlayController extends Controller
{
    // The game's language codes (Variables.txt localeidassets) and the site's
    private const GAME_LOCALES = [
        'enUS' => 'en', 'enGB' => 'en', 'deDE' => 'de', 'esES' => 'es', 'esMX' => 'es-MX', 'frFR' => 'fr', 'itIT' => 'it',
        'koKR' => 'ko', 'plPL' => 'pl', 'ptBR' => 'pt-BR', 'ruRU' => 'ru', 'zhCN' => 'zh-CN', 'zhTW' => 'zh-TW',
    ];

    // A build's talents by tier, and the level each unlocks at (as utils/talentLevels.js: Chromie's come earlier)
    private const TALENT_TIERS = ['level_one', 'level_four', 'level_seven', 'level_ten', 'level_thirteen', 'level_sixteen', 'level_twenty'];

    private const TALENT_LEVELS = [1, 4, 7, 10, 13, 16, 20];

    private const HERO_TALENT_LEVELS = ['Chromie' => [1, 2, 5, 8, 11, 14, 18]];

    // A player is new on a hero with fewer games than this on it over Quick Match, Storm League and ARAM together
    private const KNOWS_HERO_FROM_GAMES = 5;

    // The After tab: what a match is held against your other games on the hero in, from this many of them on
    private const USUAL_STATS = ['hero_damage', 'siege_damage', 'experience_contribution', 'deaths'];

    private const USUAL_FEWEST_GAMES = 5;

    // "Your best ... this month": over the 30 days before the match, with this many other games in them
    private const BEST_STATS = ['hero_damage', 'siege_damage', 'healing', 'experience_contribution'];

    private const BEST_DAYS = 30;

    private const BEST_FEWEST_GAMES = 5;

    // The Menu tab: your games over this many days, your heroes ranked by win rate from this many games on, and which
    // players "Top x%" of a region counts
    private const SUMMARY_DAYS = 90;

    private const SUMMARY_MATCHES = 10;

    private const SUMMARY_HEROES = 4;

    private const SUMMARY_HERO_FEWEST_GAMES = 10;

    private const REGION_FEWEST_GAMES = 10;

    // The patch's best heroes by win rate are picked at least this often (% of games), over this many games
    private const META_HEROES = 9;

    private const META_LOWEST_PICK_RATE = 2;

    private const META_FEWEST_GAMES = 100;

    /**
     * The Draft tab for a Storm League draft on one map, over the site's default timeframe: your team's (team1's) next
     * pick and ban as the Drafter suggests them, with win rates and reasons, the teams' makeup, and the map's best heroes.
     */
    public function drafter(Request $request, HeroPlaystyles $playstyles): JsonResponse
    {
        $validated = $request->validate([
            'game_map' => ['required', 'string', 'max:60'],
            'first' => ['nullable', 'in:team1,team2'],
            'draft' => ['nullable', 'array', 'max:16'],
            'draft.*' => ['string', 'max:40'],
        ]);

        if (! $this->globalDataService->getMaps()->contains('name', $validated['game_map'])) {
            return response()->json(['error' => ['code' => 'unknown_map', 'message' => __('Not a recognised map.')]], 422);
        }

        $filters = array_fill_keys(GlobalDrafterSuggestionsController::FILTERS, null);
        $filters['timeframe_type'] = 'minor';
        $filters['timeframe'] = [$this->globalDataService->getDefaultTimeframe()];
        $filters['game_type'] = ['sl'];
        $filters['game_map'] = [$validated['game_map']];

        return app(GlobalDrafterSuggestionsController::class)
            ->adviceResponse($filters, ($validated['first'] ?? null) === 'team2', $validated['draft'] ?? [], $playstyles);
    }

    /** Every hero and map with its name in the game's language, for matching what the overlay reads off the screen. */
    public function names(Request $request, LocalizedGameStrings $strings): JsonResponse
    {
        $validated = $request->validate([
            'locale' => ['required', 'in:'.implode(',', array_keys(self::GAME_LOCALES))],
        ]);
        $locale = self::GAME_LOCALES[$validated['locale']];
        $localized = $strings->names($locale);

        return response()->json([
            'locale' => $locale,
            'heroes' => $this->globalDataService->getHeroes()->map(fn ($hero) => [
                'id' => $hero->id,
                'short_name' => $hero->short_name,
                'name' => $hero->name,
                'localized_name' => $localized['heroes'][$hero->name] ?? $hero->name,
                'new_role' => $hero->new_role,
                // What replays call it (their draft order): alt_name where it differs (FaerieDragon), else build_copy_name
                'internal_name' => $hero->alt_name ?: $hero->build_copy_name,
            ])->values(),
            'maps' => $this->globalDataService->getMaps()->map(fn ($map) => [
                'name' => $map->name,
                'localized_name' => $localized['maps'][$map->name] ?? $map->name,
            ])->values(),
        ]);
    }

    /** The signed-in player in Storm League: every game of theirs on one map, and each hero's on any map (by short name). */
    public function myMap(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'game_map' => ['required', 'string', 'max:60'],
        ]);
        $map = $this->globalDataService->getMaps()->firstWhere('name', $validated['game_map']);
        if ($map === null) {
            return response()->json(['error' => ['code' => 'unknown_map', 'message' => __('Not a recognised map.')]], 422);
        }
        $account = $request->attributes->get('uploader_account');

        $rows = AnalyticalDb::rows('SELECT hero, count() AS games_played, countIf(winner = 1) AS wins,
                countIf(game_map = '.(int) $map->map_id.') AS map_games, countIf(game_map = '.(int) $map->map_id.' AND winner = 1) AS map_wins
            FROM hp.games WHERE '.AnalyticalDbPlayerFilters::where((int) $account->blizz_id, (int) $account->region, [(int) $this->globalDataService->getGameTypeFilterValues('sl')]).'
            GROUP BY hero');
        $heroes = $this->globalDataService->getHeroesByID();
        $record = fn (int $games, int $wins) => ['games_played' => $games, 'win_rate' => $games === 0 ? null : round($wins / $games * 100, 2)];

        return response()->json([
            'map' => $record((int) $rows->sum('map_games'), (int) $rows->sum('map_wins')),
            'heroes' => (object) $rows->filter(fn ($row) => $heroes->has($row->hero))->mapWithKeys(fn ($row) => [
                $heroes->get($row->hero)->short_name => $record((int) $row->games_played, (int) $row->wins),
            ])->all(),
        ]);
    }

    /**
     * The signed-in player's heroes in the play mode picked in the game's menu (`game_type`; none for every mode), for the
     * overlay before a game: the API's player heroes page for their own account.
     */
    public function myHeroes(Request $request): Response
    {
        $validated = $request->validate([
            'game_type' => ['nullable', 'in:qm,ud,sl,ar'],
        ]);
        $account = $request->attributes->get('uploader_account');

        $request->query->replace([]);
        $request->request->replace([]);
        $request->merge(array_filter([
            'battletag' => $account->battletag,
            'region' => $account->region,
            'game_type' => $validated['game_type'] ?? null,
        ]));

        return app(PlayerController::class)->heroes($request);
    }

    /**
     * The signed-in player in one mode, for the overlay before a game: MMR and rank, how high that is in their region
     * (`top_percent`), games and win rate, their last ten games, and their best heroes, both over the last 90 days. The
     * heroes with ten games or more come first, by win rate, then the rest by games.
     */
    public function mySummary(Request $request, PlayerMmrService $mmrs): JsonResponse
    {
        $validated = $request->validate([
            'game_type' => ['required', 'in:qm,ud,sl,ar'],
        ]);
        $account = $request->attributes->get('uploader_account');
        [$blizzId, $region] = [(int) $account->blizz_id, (int) $account->region];
        $gameType = (int) $this->globalDataService->getGameTypeFilterValues($validated['game_type']);

        $rating = $mmrs->overall($blizzId, $region, $validated['game_type']);
        $mmr = $rating === null ? null : round(1800 + 40 * $rating->conservative_rating);
        $games = $rating === null ? 0 : (int) $rating->win + (int) $rating->loss;

        $where = AnalyticalDbPlayerFilters::where($blizzId, $region, [$gameType])
            ." AND game_date >= '".now()->subDays(self::SUMMARY_DAYS)->toDateTimeString()."'";
        $recent = AnalyticalDb::rows('SELECT replay_id, toString(game_date) AS played_at, game_map, hero, winner, mmr_status, player_change
            FROM hp.games WHERE '.$where.' ORDER BY game_date DESC, replay_id DESC LIMIT '.self::SUMMARY_MATCHES);
        $heroes = $this->globalDataService->getHeroesByID();
        $maps = $this->globalDataService->getAllMapsKeyed();

        $best = AnalyticalDb::rows('SELECT hero, count() AS games_played, countIf(winner = 1) / count() * 100 AS win_rate
                FROM hp.games WHERE '.$where.' GROUP BY hero')
            ->filter(fn ($row) => $heroes->has($row->hero))
            ->sortBy([
                fn ($a, $b) => ($b->games_played >= self::SUMMARY_HERO_FEWEST_GAMES) <=> ($a->games_played >= self::SUMMARY_HERO_FEWEST_GAMES),
                fn ($a, $b) => $a->games_played >= self::SUMMARY_HERO_FEWEST_GAMES
                    ? [$b->win_rate, $b->games_played] <=> [$a->win_rate, $a->games_played]
                    : [$b->games_played, $b->win_rate] <=> [$a->games_played, $a->win_rate],
            ])
            ->take(self::SUMMARY_HEROES);

        return response()->json([
            'mmr' => $mmr,
            'rank' => $this->rankProgress($gameType, $mmr)['rank'],
            'region' => $this->globalDataService->getRegionIDtoString()[$region] ?? null,
            'top_percent' => $rating === null ? null : $this->topPercent($gameType, $region, (float) $rating->conservative_rating),
            'games_played' => $games,
            'win_rate' => $games === 0 ? null : round($rating->win / $games * 100, 2),
            'matches' => $recent->map(fn ($row) => [
                'replayID' => (int) $row->replay_id,
                // UTC
                'played_at' => str_replace(' ', 'T', $row->played_at).'Z',
                'game_map' => $maps->get($row->game_map)?->name,
                'hero' => $heroes->get($row->hero)?->short_name,
                'won' => (int) $row->winner === 1,
                'mmr_status' => MmrStatus::of($row->mmr_status),
                'mmr_change' => MmrStatus::of($row->mmr_status) === 'rated' && $row->player_change !== null ? round((float) $row->player_change, 2) : null,
            ])->values(),
            'heroes' => $best->map(fn ($row) => [
                'short_name' => $heroes->get($row->hero)->short_name,
                'games_played' => (int) $row->games_played,
                'win_rate' => round((float) $row->win_rate, 2),
            ])->values(),
            'history_path' => 'Player/'.rawurlencode(explode('#', $account->battletag)[0])."/{$blizzId}/{$region}/Match/History",
        ]);
    }

    /**
     * How high a rating is among a region's active players in a mode, in whole percent from 1: those with ten games or
     * more in the last 90 days, each at their latest rating. The region's ratings are worked out once a day.
     */
    private function topPercent(int $gameType, int $region, float $rating): ?int
    {
        $levels = Cache::remember("overlay_region_ratings|{$gameType}|{$region}", now()->addDay(), function () use ($gameType, $region) {
            $row = AnalyticalDb::rows('SELECT count() AS players, quantilesExact('.implode(', ', array_map(fn ($percent) => $percent / 100, range(1, 99))).')(rating) AS levels
                FROM (
                    SELECT argMax(player_conservative_rating, game_date) AS rating FROM hp.games
                    WHERE game_type = '.$gameType.' AND region = '.$region.' AND is_duplicate = 0 AND player_conservative_rating IS NOT NULL
                        AND game_date >= \''.now()->subDays(self::SUMMARY_DAYS)->toDateString().'\'
                    GROUP BY blizz_id HAVING count() >= '.self::REGION_FEWEST_GAMES.'
                )')->first();

            // Too few players to say
            return $row === null || (int) $row->players < 100 ? [] : array_map('floatval', (array) $row->levels);
        });

        return $levels === [] ? null : 1 + count(array_filter($levels, fn ($level) => $level > $rating));
    }

    /**
     * The current patch's heroes in a mode, three ways: by win rate (those picked often enough to go by), most picked and
     * most banned (empty in a mode without bans). The site's global hero stats, so a slow answer is the same 202.
     */
    public function meta(Request $request): Response
    {
        $validated = $request->validate([
            'game_type' => ['required', 'in:qm,ud,sl,ar'],
        ]);
        $patch = $this->globalDataService->getDefaultTimeframe();

        $request->query->replace([]);
        $request->request->replace([]);
        $request->merge([
            'timeframe_type' => 'minor',
            'timeframe' => [$patch],
            'game_type' => [$validated['game_type']],
        ]);

        $response = app(GlobalStatsController::class)->heroStats($request);

        // Still being worked out (202), or refused: as it is
        if (! $response instanceof JsonResponse || $response->getStatusCode() !== 200) {
            return $response;
        }

        $body = $response->getData(true);
        $heroes = collect($body['data'] ?? $body)->filter(fn ($row) => is_array($row) && isset($row['short_name'], $row['win_rate']));
        $top = fn ($rows, string $by) => $rows->sortByDesc($by)->take(self::META_HEROES)
            ->map(fn ($row) => array_intersect_key($row, array_flip(['short_name', 'games_played', 'win_rate', 'pick_rate', 'ban_rate'])))
            ->values();

        return response()->json([
            // Without the build: 2.55.17
            'patch' => implode('.', array_slice(explode('.', GlobalDataService::displayVersion($patch)), 0, 3)),
            'win_rate' => $top($heroes->filter(fn ($row) => $row['pick_rate'] >= self::META_LOWEST_PICK_RATE && $row['games_played'] >= self::META_FEWEST_GAMES), 'win_rate'),
            'picked' => $top($heroes, 'pick_rate'),
            'banned' => $top($heroes->filter(fn ($row) => $row['ban_rate'] > 0), 'ban_rate'),
        ]);
    }

    /**
     * Top talent builds for a hero (its short name or name) on a map, over the site's default timeframe: each build's
     * in-game code, and its talents as the overlay draws them, in the game's language (`locale`).
     */
    public function talents(Request $request, LocalizedGameStrings $strings): Response
    {
        $validated = $request->validate([
            'hero' => ['required', 'string', 'max:60'],
            'game_map' => ['required', 'string', 'max:60'],
            'game_type' => ['nullable', 'in:qm,sl,ar'],
            'locale' => ['nullable', 'in:'.implode(',', array_keys(self::GAME_LOCALES))],
        ]);

        $hero = $this->globalDataService->getHeroes()
            ->first(fn ($hero) => $hero->short_name === $validated['hero'] || $hero->name === $validated['hero']);
        if ($hero === null) {
            return response()->json(['error' => ['code' => 'unknown_hero', 'message' => __('Not a recognised hero.')]], 422);
        }

        $request->query->replace([]);
        $request->request->replace([]);
        $request->merge([
            'hero' => $hero->name,
            'game_map' => [$validated['game_map']],
            'timeframe_type' => 'minor',
            'timeframe' => $this->globalDataService->getDefaultTimeframe(),
            'game_type' => $validated['game_type'] ?? 'sl',
        ]);

        $response = app(GlobalStatsController::class)->talentBuilds($request);

        // Still being worked out (202), or refused: as it is
        if (! $response instanceof JsonResponse || $response->getStatusCode() !== 200) {
            return $response;
        }

        $localized = $strings->talents(self::GAME_LOCALES[$validated['locale'] ?? 'enUS']);

        return response()->json([
            'hero' => $hero->short_name,
            'builds' => collect($response->getData(true))
                ->filter(fn ($build) => is_array($build) && isset($build['level_one']))
                ->map(fn ($build) => [
                    'hero' => $hero->short_name,
                    'games_played' => $build['games_played'],
                    'win_rate' => $build['win_rate'],
                    // As BuildCode.vue writes it, e.g. [T1121113,Abathur]
                    'code' => '[T'.implode('', array_map(fn ($tier) => $build[$tier]['sort'] ?? '0', self::TALENT_TIERS)).','.$hero->build_copy_name.']',
                    'talents' => $this->talentRows(fn ($tier) => $build[$tier] ?? null, $hero->name, $localized),
                ])
                ->values(),
        ]);
    }

    /** The pre-match page's data for a lobby the uploader sent (uploader/prematch), as JSON. */
    public function prematch(int $prematchID): JsonResponse
    {
        $data = app(PreMatchPageController::class)->getData(new Request(['prematchid' => $prematchID]));

        if (is_array($data) && ($data['status'] ?? null) === 'failure to validate inputs') {
            return response()->json(['error' => ['code' => 'unknown_prematch', 'message' => __('Not a recognised pre-match.')]], 404);
        }

        return $data instanceof JsonResponse ? $data : response()->json($data);
    }

    /**
     * A build's talents as the overlay draws them, by tier; null for a tier without one.
     *
     * @param  callable(string): mixed  $talentAt  a tier's talent (talent_id, title, icon, cooldown, description), or null
     * @param  array<int, array<string, mixed>>  $localized  LocalizedGameStrings::talents
     */
    private function talentRows(callable $talentAt, string $heroName, array $localized): array
    {
        return array_map(function ($tier, $level) use ($talentAt, $localized) {
            $talent = $talentAt($tier);
            $names = $localized[$talent['talent_id'] ?? 0] ?? [];

            return $talent === null ? null : [
                'level' => $level,
                'name' => ($names['name'] ?? null) ?: $talent['title'],
                'icon' => $talent['icon'],
                'cooldown' => $talent['cooldown'],
                'description' => ($names['description'] ?? null) ?: $talent['description'],
            ];
        }, self::TALENT_TIERS, self::HERO_TALENT_LEVELS[$heroName] ?? self::TALENT_LEVELS);
    }

    /**
     * The signed-in player's own side of a finished match: their MMR change (null until the match is rated:
     * `mmr_status`), how far to the next rank, their talents, and their stats beside their usual ones: the average of
     * their earlier games on that hero in that mode, per second played and scaled to this match's length, as a longer
     * game has more of everything. `usual_swing` is how far one game normally is from it, a standard deviation, as
     * Analytics' coaching judges your last game.
     */
    public function myMatch(Request $request, int $replayID, LocalizedGameStrings $strings): JsonResponse
    {
        $validated = $request->validate([
            'locale' => ['nullable', 'in:'.implode(',', array_keys(self::GAME_LOCALES))],
        ]);
        $account = $request->attributes->get('uploader_account');
        $stats = array_unique([...self::USUAL_STATS, ...self::BEST_STATS]);

        $match = AnalyticalDb::rows('SELECT hero, game_type, toString(game_date) AS game_date, '.AnalyticalDbPlayerFilters::playedLength().' AS played, mmr_status, player_conservative_rating,
                player_change, '.implode(', ', [...$stats, ...self::TALENT_TIERS]).'
            FROM hp.games WHERE blizz_id = '.(int) $account->blizz_id.' AND region = '.(int) $account->region.'
                AND replay_id = '.$replayID.' AND has_scores = 1 LIMIT 1')->first();
        $hero = $match === null ? null : $this->globalDataService->getHeroes()->firstWhere('id', $match->hero);

        // Not stored yet, or played on another account than the one signed in
        if ($hero === null) {
            return response()->json(['error' => ['code' => 'not_your_match', 'message' => __('That match has no game of yours.')]], 404);
        }

        $played = AnalyticalDbPlayerFilters::playedLength();
        $monthAgo = Carbon::parse($match->game_date)->subDays(self::BEST_DAYS)->toDateTimeString();
        $others = AnalyticalDb::rows("SELECT countIf({$played} > 0) AS games, "
                .collect(self::USUAL_STATS)->map(fn ($stat) => "avgIf({$stat} / {$played}, {$played} > 0) AS usual_{$stat},
                    stddevSampIf({$stat} / {$played}, {$played} > 0) AS swing_{$stat}")->implode(', ')
                .", countIf(game_date >= '{$monthAgo}') AS month_games, "
                .collect(self::BEST_STATS)->map(fn ($stat) => "maxIf({$stat}, game_date >= '{$monthAgo}') AS best_{$stat}")->implode(', ')
            .' FROM hp.games WHERE '.AnalyticalDbPlayerFilters::where((int) $account->blizz_id, (int) $account->region, [(int) $match->game_type])
                .' AND hero = '.(int) $match->hero.' AND has_scores = 1 AND replay_id != '.$replayID
                ." AND game_date <= '{$match->game_date}'")->first();

        // Null with too few games to call anything usual
        $scaled = fn (string $what) => (int) $others->games < self::USUAL_FEWEST_GAMES ? null
            : collect(self::USUAL_STATS)->mapWithKeys(fn ($stat) => [$stat => round((float) $others->{$what.'_'.$stat} * (int) $match->played, 2)]);

        $rating = $match->player_conservative_rating;
        // As the match page works it out
        $mmr = $rating === null ? null : round(1800 + 40 * $rating);
        $talents = $this->globalDataService->getAllTalentsKeyed();

        return response()->json([
            'hero' => $hero->short_name,
            'mmr_status' => MmrStatus::of($match->mmr_status),
            'mmr' => $mmr,
            'mmr_change' => $mmr === null ? null : round((float) $match->player_change, 2),
            ...$this->rankProgress((int) $match->game_type, $mmr),
            'talents' => $this->talentRows(
                fn ($tier) => $match->{$tier} ? $talents->get($match->{$tier}) : null,
                $hero->name,
                $strings->talents(self::GAME_LOCALES[$validated['locale'] ?? 'enUS']),
            ),
            'stats' => collect(self::USUAL_STATS)->mapWithKeys(fn ($stat) => [$stat => (int) $match->{$stat}]),
            'usual_games' => (int) $others->games,
            'usual' => $scaled('usual'),
            'usual_swing' => $scaled('swing'),
            'best_this_month' => (int) $others->month_games < self::BEST_FEWEST_GAMES ? []
                : collect(self::BEST_STATS)->filter(fn ($stat) => (int) $match->{$stat} > (int) $others->{'best_'.$stat})->values(),
        ]);
    }

    /**
     * An MMR's rank in a mode, and the way through it: the next rank, the points to it, and how far along (0-1). All
     * null without an MMR or the mode's ranks; Master has no next.
     *
     * @return array{rank: ?string, next_rank: ?string, points_to_next: ?int, progress: ?float}
     */
    private function rankProgress(int $gameType, ?float $mmr): array
    {
        $none = ['rank' => null, 'next_rank' => null, 'points_to_next' => null, 'progress' => null];
        $tiers = $mmr === null ? [] : $this->globalDataService->getRankTiers($gameType, 10000);
        $rank = isset($tiers['bronze']) ? $this->globalDataService->calculateSubTier($tiers, $mmr) : '';
        if ($rank === '') {
            return $none;
        }

        [$name, $division] = [...explode(' ', $rank), null];
        $tier = $tiers[strtolower($name)] ?? null;
        if ($division === null || $tier === null || $tier['split'] <= 0) {
            return [...$none, 'rank' => $rank];
        }

        // Divisions run from 5 at the bottom of the tier to 1 at its top, as calculateSubTier splits it
        $end = $division === '1' ? $tier['max_mmr'] : $tier['min_mmr'] + (6 - (int) $division) * $tier['split'];
        $names = ['Bronze', 'Silver', 'Gold', 'Platinum', 'Diamond', 'Master'];
        $above = $names[array_search($name, $names, true) + 1];

        return [
            'rank' => $rank,
            'next_rank' => $division !== '1' ? $name.' '.((int) $division - 1) : ($above === 'Master' ? $above : $above.' 5'),
            'points_to_next' => max(1, (int) ceil($end - $mmr)),
            'progress' => round(max(0, min(1, 1 - ($end - $mmr) / $tier['split'])), 3),
        ];
    }

    /**
     * How the lobby's players do on the hero each is playing, once the game's first save says who plays what: their
     * games and win rate on it in the mode, and whether they're new on it (in every mode) or it's their main (most
     * played in this one). Only for that lobby's own players; private and banned players are left out, as on the
     * pre-match page.
     */
    public function prematchHeroes(Request $request, int $prematchID, PlayerLobbyStatsService $lobbyStats): JsonResponse
    {
        $validated = $request->validate([
            'game_type' => ['required', 'in:qm,sl,ar'],
            'players' => ['required', 'array', 'max:10'],
            'players.*.blizz_id' => ['required', 'integer'],
            'players.*.region' => ['required', 'integer'],
            'players.*.hero' => ['required', 'string', 'max:40'],
        ]);

        $lobby = Prematch::select('blizz_id', 'region')->where('prematch_replayID', $prematchID)->get();
        if ($lobby->isEmpty()) {
            return response()->json(['error' => ['code' => 'unknown_prematch', 'message' => __('Not a recognised pre-match.')]], 404);
        }

        $hidden = $lobbyStats->hiddenKeys($lobby);
        $players = $lobby->reject(fn ($player) => isset($hidden[PlayerLobbyStatsService::key($player)]))
            ->keyBy(fn ($player) => PlayerLobbyStatsService::key($player));
        $heroStats = collect(['qm', 'sl', 'ar'])->mapWithKeys(fn ($mode) => [$mode => $lobbyStats->heroStats($players->values(), $mode)]);
        $heroIds = $this->globalDataService->getHeroes()->pluck('id', 'short_name');

        $answer = [];
        foreach ($validated['players'] as $asked) {
            $key = $asked['blizz_id'].'|'.$asked['region'];
            $heroId = $heroIds[$asked['hero']] ?? null;
            if (! $players->has($key) || $heroId === null) {
                continue;
            }

            $played = $heroStats[$validated['game_type']][$key];
            $games = $played[$heroId]['games_played'] ?? 0;
            $everyMode = $heroStats->sum(fn ($mode) => $mode[$key][$heroId]['games_played'] ?? 0);
            $answer[] = [
                'blizz_id' => (int) $asked['blizz_id'],
                'region' => (int) $asked['region'],
                'hero' => $asked['hero'],
                'games_played' => $games,
                'win_rate' => $played[$heroId]['win_rate'] ?? null,
                // Only what stands out: null for everyone else, and with no games on it. Most played comes first
                'level' => match (true) {
                    $games === 0 => null,
                    $everyMode < self::KNOWS_HERO_FROM_GAMES => 'new',
                    $games >= self::KNOWS_HERO_FROM_GAMES && $heroId === array_key_first($played) => 'main',
                    default => null,
                },
            ];
        }

        return response()->json(['players' => $answer]);
    }

    /**
     * Who in the lobby partied together in their recent games, as the pre-match page marks it: each such player's
     * party colour, and the replays they played in it, so the overlay can count two players' games together.
     */
    public function prematchParties(int $prematchID): JsonResponse
    {
        $marked = app(PreMatchPageController::class)->getRecentGames(new Request(['prematchid' => $prematchID]));

        if (($marked['status'] ?? null) === 'failure to validate inputs') {
            return response()->json(['error' => ['code' => 'unknown_prematch', 'message' => __('Not a recognised pre-match.')]], 404);
        }

        $players = [];
        foreach ($marked as $key => $modes) {
            if ($modes['party'] === null) {
                continue;
            }

            [$blizzId, $region] = explode('|', $key);
            $players[] = [
                'blizz_id' => (int) $blizzId,
                'region' => (int) $region,
                'party' => $modes['party'],
                'replays' => collect($modes)->except('party')->flatten(1)->whereNotNull('party')->pluck('replayID')->unique()->values(),
            ];
        }

        return response()->json(['players' => $players]);
    }
}
