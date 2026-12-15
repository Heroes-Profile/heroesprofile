<?php

namespace App\Http\Controllers\Api\External;

use App\Auth\ApiKeyContext;
use App\Auth\ApiKeyGuard;
use App\Http\Controllers\Api\External\Concerns\TranslatesInternalFailures;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Global\GlobalCompositionsController;
use App\Http\Controllers\Global\GlobalDraftController;
use App\Http\Controllers\Global\GlobalHeroMapStatsController;
use App\Http\Controllers\Global\GlobalHeroMatchupsTalentsController;
use App\Http\Controllers\Global\GlobalHeroMatchupStatsController;
use App\Http\Controllers\Global\GlobalHeroStatsController;
use App\Http\Controllers\Global\GlobalLeaderboardController;
use App\Http\Controllers\Global\GlobalPartyStatsController;
use App\Http\Controllers\Global\GlobalsInputValidationController;
use App\Http\Controllers\Global\GlobalTalentBuilderController;
use App\Http\Controllers\Global\GlobalTalentStatsController;
use App\Http\Middleware\ServeApiFixtures;
use App\Models\LeagueTier;
use App\Models\MatchPredictionSeason;
use App\Rules\GlobalTimeframeInputValidation;
use App\Services\GlobalDataService;
use App\Services\GlobalQueryService;
use App\Support\ApiJobOwner;
use App\Support\ApiParameters;
use App\Support\ApiSpecConfig;
use App\Support\HeroLevelBands;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Symfony\Component\HttpFoundation\Response;

/**
 * Global statistics. These are the only endpoints that can answer asynchronously.
 *
 * A cold query here can run for five minutes or more, so there is no waiting: a
 * cache hit returns 200 immediately, and a miss returns 202 with a job id for the
 * caller to poll. Holding the request open would burn a worker and still exceed
 * most clients' own timeouts.
 *
 * Polling is free. Quota is charged once, for the call that answered 200 or 202.
 *
 * Inputs match the site's own globals validation: `timeframe_type`, `timeframe`
 * and `game_type` are required, everything else filters. `timeframe` is accepted
 * and `game_type` are accepted as one value or a comma-separated list, the old
 * API's single-value form included, and passed down as the arrays the
 * controllers expect.
 */
class GlobalStatsController extends Controller
{
    use TranslatesInternalFailures;

    /** Suggested seconds between polls. A cold query is minutes, not seconds. */
    private const POLL_INTERVAL = 10;

    /** What the site's own composition pages send. Required by the controller. */
    private const DEFAULT_MINIMUM_GAMES = 100;

    /** `group_by_map` runs one query per map, so it only takes builds released this recently. */
    private const GROUP_BY_MAP_MONTHS = 6;

    /**
     * The site controller behind each patch-scoped route. Its `MINIMUM_PATCH` is the
     * oldest patch that route accepts, so the floor is stated once, on the page.
     */
    public const TARGETS = [
        'api.external.heroes.stats' => GlobalHeroStatsController::class,
        'api.external.heroes.maps' => GlobalHeroMapStatsController::class,
        'api.external.heroes.matchups' => GlobalHeroMatchupStatsController::class,
        'api.external.heroes.matchups.talents' => GlobalHeroMatchupsTalentsController::class,
        'api.external.heroes.talents.details' => GlobalTalentStatsController::class,
        'api.external.heroes.talents.builds' => GlobalTalentStatsController::class,
        'api.external.heroes.talents.builds.all' => GlobalTalentStatsController::class,
        'api.external.heroes.talents.builder' => GlobalTalentBuilderController::class,
        'api.external.heroes.talents.builder.replays' => GlobalTalentBuilderController::class,
        'api.external.compositions' => GlobalCompositionsController::class,
        'api.external.compositions.heroes' => GlobalCompositionsController::class,
        'api.external.draft' => GlobalDraftController::class,
        'api.external.party' => GlobalPartyStatsController::class,
    ];

    /**
     * The oldest patch each patch-scoped route accepts, by route name.
     *
     * @return array<string, string>
     */
    public static function oldestPatches(): array
    {
        // API keys reach the last two major patches, whatever the page offers
        $apiFloor = app(GlobalDataService::class)->apiMinimumPatch();

        return array_map(fn ($controller) => version_compare($controller::MINIMUM_PATCH, $apiFloor, '>') ? $controller::MINIMUM_PATCH : $apiFloor, self::TARGETS);
    }

    /**
     * The same, keyed by endpoint path: `heroes/talents/details`.
     *
     * @return array<string, string>
     */
    public static function oldestPatchesByPath(): array
    {
        $byPath = [];

        foreach (self::oldestPatches() as $route => $patch) {
            $byPath[str_replace('.', '/', substr($route, strlen('api.external.')))] = $patch;
        }

        return $byPath;
    }

    public function heroStats(Request $request): Response
    {
        return $this->delegate($request, GlobalHeroStatsController::class, 'getGlobalHeroData');
    }

    public function heroMatchups(Request $request): Response
    {
        return $this->delegate($request, GlobalHeroMatchupStatsController::class, 'getHeroMatchupData', [], ['hero']);
    }

    public function talentDetails(Request $request): Response
    {
        return $this->delegate($request, GlobalTalentStatsController::class, 'getGlobalHeroTalentData', [], ['hero']);
    }

    /**
     * `total_builds` carries over from the old API — how many builds to return.
     * Defaults to what the site's own pages show.
     */
    public function talentBuilds(Request $request): Response
    {
        // Rejected here so a bad value is a 422 rather than being clamped silently.
        // The value itself is read off the request by the query.
        $request->validate([
            'total_builds' => ['sometimes', 'integer', 'min:1', 'max:'.Controller::MAX_BUILDS_TO_RETURN],
        ]);

        return $this->delegate($request, GlobalTalentStatsController::class, 'getGlobalHeroTalentBuildData', [
            // Required internally. `Popular` is what the site shows a visitor who
            // is not logged in — see GlobalDataService::getDefaultBuildType().
            'talentbuildtype' => 'Popular',
        ], ['hero']);
    }

    /** Which team compositions win, and how often. */
    public function compositions(Request $request): Response
    {
        return $this->delegate($request, GlobalCompositionsController::class, 'getCompositionsData', [
            'minimum_games' => self::DEFAULT_MINIMUM_GAMES,
        ]);
    }

    /** The heroes that make up one composition, identified by `composition_id`. */
    public function compositionHeroes(Request $request): Response
    {
        return $this->delegate($request, GlobalCompositionsController::class, 'getTopHeroData', [
            'minimum_games' => self::DEFAULT_MINIMUM_GAMES,
        ], ['composition_id']);
    }

    /** Draft order and pick position for one hero. */
    public function draft(Request $request): Response
    {
        return $this->delegate($request, GlobalDraftController::class, 'getDraftData', [], ['hero']);
    }

    /** How party size affects win rate. */
    public function party(Request $request): Response
    {
        return $this->delegate($request, GlobalPartyStatsController::class, 'getPartyStats');
    }

    /**
     * Season leaderboards.
     *
     * Does not use the shared globals rules — it is scoped by season rather than
     * by patch. `type` and `groupsize` default to what the page opens with, and
     * the season to the current one.
     */
    public function leaderboard(Request $request): Response
    {
        $type = $request->input('type', 'player');

        // The SL rank board is site-only for now
        if (is_string($type) && strtolower(trim($type)) === 'sl rank') {
            return $this->unsupported('type=sl rank', __('The SL rank board is not available through the API.'));
        }

        // The controller interpolates it into a cache key and a `where`, so a list
        // is a 500 there rather than a refusal.
        if ($request->filled('game_type') && (is_array($request->input('game_type')) || str_contains($request->input('game_type'), ','))) {
            return response()->json([
                'error' => ['code' => 'single_game_type_only', 'message' => __('This endpoint takes one game type.')],
            ], 422);
        }

        // Without these the board has nothing to rank by and answers empty.
        foreach (['hero', 'role'] as $subject) {
            if ($type === $subject && ! $request->filled($subject)) {
                return response()->json([
                    'error' => ['code' => 'missing_'.$subject, 'message' => __('A `:subject` board needs a :subject.', ['subject' => $subject])],
                ], 422);
            }
        }

        if ($type === 'match prediction') {
            // That board ranks prediction accuracy across everyone, so none of these
            // narrow it. Refused rather than silently ignored.
            foreach (['groupsize', 'region', 'tierrank', 'hero', 'role'] as $parameter) {
                if ($request->has($parameter)) {
                    return $this->unsupported($parameter, __('The match prediction board does not filter by it.'));
                }
            }

            if ($request->filled('season')
                && ! MatchPredictionSeason::where('match_prediction_season_id', $request->input('season'))->exists()) {
                return response()->json([
                    'error' => ['code' => 'unknown_season', 'message' => __('Not a match prediction season.')],
                ], 422);
            }

            return $this->delegate($request, GlobalLeaderboardController::class, 'getLeaderboardData', [
                'season' => $this->globalDataService->getDefaultMatchPredictionSeason(),
                'game_type' => 'sl',
                // Required by the shared validation, read by nothing on this board.
                'groupsize' => 'Solo',
            ]);
        }

        // Alone among the global endpoints, this one validates `hero` by id. The
        // public contract is a name everywhere, so translate before delegating.
        if ($request->filled('hero')) {
            $heroId = $this->globalDataService->getHeroes()
                ->firstWhere('name', $request->input('hero'))?->id;

            if ($heroId === null) {
                return response()->json([
                    'error' => ['code' => 'unknown_hero', 'message' => __('No hero by that name.')],
                ], 422);
            }

            $request->merge(['hero' => $heroId]);
        }

        return $this->delegate(
            $request,
            GlobalLeaderboardController::class,
            'getLeaderboardData',
            [
                'season' => $this->globalDataService->getDefaultSeason(),
                'game_type' => 'sl',
                'type' => 'player',
                'groupsize' => 'Solo',
            ],
        );
    }

    /** One hero's win rate per map. */
    public function heroMaps(Request $request): Response
    {
        // Already one row per map; the controller never reads it.
        if ($request->has('game_map')) {
            return $this->unsupported('game_map', __('This endpoint already reports every map.'));
        }

        return $this->delegate($request, GlobalHeroMapStatsController::class, 'getHeroStatMapData', [], ['hero']);
    }

    /**
     * Talent performance for one hero against or alongside another.
     *
     * `type` and `talent_view` default to what the site's own page opens with:
     * the hero's talents, measured against an enemy.
     */
    public function heroMatchupTalents(Request $request): Response
    {
        return $this->delegate($request, GlobalHeroMatchupsTalentsController::class, 'getHeroMatchupsTalentsData', [
            'type' => 'Enemy',
            'talent_view' => 'hero',
        ], ['hero', 'ally_enemy']);
    }

    /**
     * Every hero's builds in one call, under the same filters `heroes/talents/builds`
     * takes.
     *
     * Answers with a job id like the rest of this class, so the whole set costs one
     * call against the allowance no matter how long it takes to compute — polling
     * `/jobs/{id}` is free. The result is one entry per hero, not grouped by game
     * type: several game types are one query, not several answers.
     *
     * Every filter defaults to what the endpoint did before it took any, so a call
     * with no parameters still answers.
     */
    public function talentBuildsAll(Request $request): Response
    {
        $request->validate([
            'total_builds' => ['sometimes', 'integer', 'min:1', 'max:'.Controller::MAX_BUILDS_TO_RETURN],
        ]);

        return $this->delegate($request, GlobalTalentStatsController::class, 'getGlobalHeroTalentBuildDataAllFiltered', [
            'timeframe_type' => $this->globalDataService->getDefaultTimeframeType(),
            'timeframe' => [$this->globalDataService->getDefaultTimeframe()],
            'game_type' => ['qm', 'sl', 'ar'],
            'talentbuildtype' => 'Popular',
            'statfilter' => 'win_rate',
            'mirror' => '0',
        ]);
    }

    /**
     * Win rates for a partially chosen build, so a caller can evaluate a talent
     * before picking it. `selectedtalents` narrows to builds already containing
     * those talents.
     */
    public function talentBuilder(Request $request): Response
    {
        return $this->delegate($request, GlobalTalentBuilderController::class, 'getData', [], ['hero']);
    }

    /**
     * The replays behind a talent-builder result.
     *
     * `selectedtalents` is required here even though the controller treats it as
     * optional: with none selected it short-circuits and returns the same talent
     * list `heroes/talents/builder` does, so an omission would silently answer as
     * a different endpoint. Keyed by tier — `selectedtalents[1]`,
     * `selectedtalents[4]` and so on through 20 — with talent ids as values.
     */
    public function talentBuilderReplays(Request $request): Response
    {
        return $this->delegate($request, GlobalTalentBuilderController::class, 'getReplayData', [], ['hero', 'selectedtalents']);
    }

    /**
     * Results for a job returned by any of the above. Outside the quota middleware
     * on purpose: a five minute query polled every ten seconds would otherwise cost
     * thirty calls to deliver one result.
     */
    public function job(Request $request, string $jobId, GlobalQueryService $queries): Response
    {
        // This route carries no `api.quota`, which is where suspension is enforced. A
        // poll also tops a batch up, so without this a suspended account's open batch
        // keeps starting queries.
        $context = $request->attributes->get(ApiKeyGuard::REQUEST_ATTRIBUTE);

        // A key is required: without one, a poisoned account could collect its own
        // job unmarked, since api.poison marks by the polling key's account.
        if (! $context instanceof ApiKeyContext) {
            return response()->json([
                'error' => ['code' => 'unauthenticated', 'message' => __('A valid API key is required.')],
            ], 401);
        }

        if ($context->isSuspended()) {
            return response()->json([
                'error' => ['code' => $context->suspensionCode(), 'message' => $context->suspensionMessage()],
            ], 403);
        }

        // Another account's job answers exactly as an unknown one, so ids can't be probed
        if (! ApiJobOwner::owns($jobId, $context->account->id)) {
            return $this->jobNotFound();
        }

        $response = $queries->poll($jobId);

        // The service's own bodies are shaped for the site's poller, and a failed
        // job carries the exception text. Neither belongs in an API answer.
        return match ($response->getStatusCode()) {
            202 => $this->describeJob($response, $jobId),
            404 => $this->jobNotFound(),
            422 => response()->json([
                'error' => ['code' => 'query_too_large', 'message' => __(GlobalQueryService::TOO_LARGE_MESSAGE)],
            ], 422),
            500 => response()->json([
                'error' => ['code' => 'job_failed', 'message' => __('The query behind this job failed. Make the original call again to start a new one.')],
            ], 500),
            default => $response,
        };
    }

    /**
     * @param  array<string, mixed>  $defaults  Parameters the site's own pages always
     *                                          send, so a public caller need not.
     * @param  array<int, string>  $requires  Parameters with no sensible default.
     *                                        Caught here because the controllers
     *                                        answer a miss with 200 and a `status`
     *                                        field rather than an error status.
     */
    /**
     * Rewrites `game_type` and `region` into what the internal controllers read,
     * or returns a 422 naming the values that were not recognised.
     *
     * Global controllers resolve regions through `getRegionStringToID()`, so they
     * want names — the opposite of the player endpoints, which want ids.
     */
    private function normalizeNames(Request $request): ?Response
    {
        foreach (['game_type', 'region'] as $parameter) {
            if (! $request->filled($parameter)) {
                continue;
            }

            $input = $request->input($parameter);

            [$resolved, $unknown] = $parameter === 'game_type'
                ? ApiParameters::gameTypes($input)
                : ApiParameters::regionNames($input);

            if ($unknown !== []) {
                return $this->unknownValues($parameter, $unknown);
            }

            // Values change, shape does not. Whether these arrive as a scalar or a
            // list is decided per endpoint by the config below, and the leaderboard
            // deliberately keeps them scalar — rewriting the shape here would
            // silently override that.
            $request->merge([
                $parameter => is_string($input) && ! str_contains($input, ',')
                    ? ($resolved[0] ?? $input)
                    : $resolved,
            ]);
        }

        return null;
    }

    /** @param  array<int, string>  $values */
    private function unknownValues(string $parameter, array $values): Response
    {
        return response()->json([
            'error' => [
                'code' => 'unknown_'.$parameter,
                'message' => __('Not a recognised :parameter: :values.', ['parameter' => str_replace('_', ' ', $parameter), 'values' => implode(', ', $values)]),
                'accepted' => $parameter === 'game_type'
                    ? ApiParameters::GAME_TYPES
                    : ['NA', 'EU', 'KR', 'CN'],
            ],
        ], 422);
    }

    private function delegate(
        Request $request,
        Controller|string $controller,
        string $method,
        array $defaults = [],
        array $requires = [],
        // Which parameters arrive comma-separated. Null reads them from
        // `config/api_spec.php`, the same declaration the published specification
        // is built from — so a filter that becomes multi-select on the site is
        // described and split by one edit, and cannot be documented one way and
        // handled another. Pass an explicit list only to override that.
        ?array $arrays = null
    ): Response {
        // The SL rank view, the builder's build paths and the stat columns are site-only for now: dropped before the target or the cache key sees them.
        foreach (['rank_source', 'sl_rank', 'build_paths', 'statfilters'] as $siteOnly) {
            $request->query->remove($siteOnly);
            $request->request->remove($siteOnly);
            if ($request->isJson()) {
                $request->json()->remove($siteOnly);
            }
        }

        $routeName = $request->route()?->getName();
        $arrays ??= ApiSpecConfig::multiForRoute($routeName);

        // Filters the site pages take but this endpoint doesn't document are dropped, so they can't change its answer
        foreach (['groupsize', 'region', 'hero_level', 'hero_league_tier', 'role_league_tier', 'map_league_tier', 'mirror'] as $filter) {
            if (! ApiSpecConfig::declaresParameter($routeName, $filter)) {
                $request->query->remove($filter);
                $request->request->remove($filter);
                if ($request->isJson()) {
                    $request->json()->remove($filter);
                }
            }
        }

        // `group_by_map` fans one request out into a query per playable map, so it
        // is offered only where that is worth doing. Refused rather than ignored
        // where it is not — the old API silently dropped it on some requests and
        // answered a different question than the one asked.
        // `false` asks for nothing, so only a request to group is refused.
        if ($request->boolean('group_by_map') && ! ApiSpecConfig::declaresParameter($routeName, 'group_by_map')) {
            return response()->json([
                'error' => [
                    'code' => 'group_by_map_unsupported',
                    'message' => __('This endpoint does not group by map.')
                        .' `heroes/maps` already reports one hero across every map,'
                        .' and `heroes/talents/builds/all` is a query per hero already —'
                        .' grouping that by map would be one call for every hero on every map.',
                ],
            ], 422);
        }

        // Past the support check above, and the batch rate limit has applied. The site's
        // own routes never set this, so they never fan out.
        if ($request->boolean('group_by_map')) {
            $request->attributes->set(GlobalQueryService::GROUP_BY_MAP_ALLOWED, true);
        }

        foreach ($requires as $parameter) {
            if (! $request->filled($parameter)) {
                return response()->json([
                    'error' => [
                        'code' => 'missing_'.$parameter,
                        'message' => __('This endpoint needs a :parameter.', ['parameter' => str_replace('_', ' ', $parameter)]),
                    ],
                ], 422);
            }
        }

        foreach ($defaults as $key => $value) {
            if (! $request->has($key)) {
                $request->merge([$key => $value]);
            }
        }

        $target = $controller instanceof Controller ? $controller : app($controller);

        $oldest = self::oldestPatches()[$request->route()?->getName()] ?? $target::MINIMUM_PATCH;
        if ($rejection = $this->rejectUnqueryableTimeframe($request, $oldest)) {
            return $rejection;
        }

        if ($rejection = $this->rejectOldGroupByMap($request)) {
            return $rejection;
        }

        // Names in, codes out. These controllers want short codes and region names;
        // the API takes either those or the display names, so `Storm League` and
        // `sl` both work, as do `NA` and `1`.
        if ($rejection = $this->normalizeNames($request)) {
            return $rejection;
        }

        // The rule objects take strings, but the controllers count() and whereIn()
        // these, so both have to arrive as arrays. Not universally, though — the
        // leaderboard interpolates game_type into a cache key, and declares its own
        // parameters rather than the globals set, so nothing here is marked multi.
        foreach ($arrays as $parameter) {
            if (is_string($request->input($parameter))) {
                $request->merge([
                    $parameter => explode(',', $request->input($parameter)),
                ]);
            }
        }

        if ($rejection = $this->rejectUnknownFilterValues($request)) {
            return $rejection;
        }

        // Test mode stops here, before the query. The target would run these rules
        // itself, but only on its way to starting one.
        if (ServeApiFixtures::validating($request)) {
            return $this->sharedRulesFailure($request, $target) ?? ServeApiFixtures::validated();
        }

        $result = app()->call([$target, $method], ['request' => $request]);

        if ($failure = $this->internalFailure($result)) {
            return $failure;
        }

        if (! $result instanceof JsonResponse) {
            return response()->json($result);
        }

        if ($result->getStatusCode() !== 202) {
            return $result;
        }

        $payload = json_decode($result->getContent(), true);

        return $this->describeJob($result, $payload['job_id'] ?? null);
    }

    /**
     * The globals rules every target but the leaderboard validates with, which is
     * scoped by season and carries its own.
     */
    private function sharedRulesFailure(Request $request, GlobalsInputValidationController $target): ?Response
    {
        if ($target instanceof GlobalLeaderboardController) {
            return null;
        }

        $validator = Validator::make(
            $request->all(),
            $target->globalsValidationRules($request['timeframe_type'], $request['timeframe'])
        );

        return $validator->fails() ? $this->invalidParameters($validator->errors()->all()) : null;
    }

    /**
     * Refuses a patch older than the matching site page offers, which is where
     * that page's data starts.
     *
     * `major` and `major_grouped` are prefixes rather than whole versions, so they
     * are judged by whether any queryable build starts with them.
     */
    private function rejectUnqueryableTimeframe(Request $request, string $minimumPatch): ?Response
    {
        $timeframes = $this->requestedTimeframes($request);

        if ($timeframes === []) {
            return null;
        }

        // Timeframes are named as the filters list them (GlobalDataService::displayVersion)
        $queryable = array_map([GlobalDataService::class, 'displayVersion'], $this->globalDataService->queryableGameVersions($minimumPatch));
        $exact = $request->input('timeframe_type', 'minor') === 'minor';

        foreach ($timeframes as $timeframe) {
            $ok = $exact
                ? in_array($timeframe, $queryable, true)
                : (bool) array_filter($queryable, fn ($v) => str_starts_with($v, trim((string) $timeframe)));

            if (! $ok) {
                return response()->json([
                    'error' => [
                        'code' => 'timeframe_unavailable',
                        'message' => __('That patch is not available on this endpoint. The oldest it accepts is :patch. `patches` lists every patch, and the oldest for each endpoint.', ['patch' => $minimumPatch]),
                    ],
                ], 422);
            }
        }

        if (! GlobalTimeframeInputValidation::withinTwoMajorPatches($timeframes)) {
            return response()->json([
                'error' => [
                    'code' => 'timeframe_too_wide',
                    'message' => __('One request covers at most two major patches, such as 2.55 and 2.49. Send up to two `major` timeframes, or builds and sub patches that belong to no more than two major patches.'),
                ],
            ], 422);
        }

        return null;
    }

    /**
     * Refuses `group_by_map` when any requested build is older than the window.
     * `major` and `major_grouped` count every build they expand to. A build with
     * no release date is treated as too old.
     */
    private function rejectOldGroupByMap(Request $request): ?Response
    {
        if (! $request->boolean('group_by_map')) {
            return null;
        }

        $timeframes = $this->requestedTimeframes($request);
        $exact = $request->input('timeframe_type', 'minor') === 'minor';
        $cutoff = now()->subMonths(self::GROUP_BY_MAP_MONTHS);

        foreach ($this->globalDataService->getQueryablePatches() as $patch) {
            $requested = false;

            foreach ($timeframes as $timeframe) {
                if ($exact ? $patch->game_version === $timeframe : str_starts_with($patch->game_version, $timeframe)) {
                    $requested = true;
                    break;
                }
            }

            if ($requested && ($patch->patch_release_date === null || $patch->patch_release_date->lt($cutoff))) {
                return response()->json([
                    'error' => [
                        'code' => 'group_by_map_timeframe_too_old',
                        'message' => __('`group_by_map` only covers the last :months months. Every build in `timeframe` must have been released since :date; :version was not. Drop `group_by_map` or send newer builds.', [
                            'months' => self::GROUP_BY_MAP_MONTHS,
                            'date' => $cutoff->toDateString(),
                            'version' => $patch->game_version,
                        ]),
                    ],
                ], 422);
            }
        }

        return null;
    }

    /**
     * `timeframe` as a list. Runs before the list is split for the controllers, so a
     * comma string is split here. Checked whole, `a,b` matched no build and every
     * multi-patch call failed.
     *
     * @return array<int, string>
     */
    private function requestedTimeframes(Request $request): array
    {
        $input = $request->input('timeframe', []);

        return array_values(array_filter(
            array_map('trim', is_array($input) ? $input : explode(',', (string) $input)),
            fn ($timeframe) => $timeframe !== ''
        ));
    }

    /**
     * The site's rules pass a list when any one entry is valid and drop the rest,
     * so `Alterac Pass,Alteracc Pass` would quietly answer for one map. Every entry
     * has to be recognised here. Map names are matched case-insensitively and
     * passed on as the site spells them, which its rules compare exactly.
     */
    private function rejectUnknownFilterValues(Request $request): ?Response
    {
        $checks = [
            'game_map' => null,
            'hero_level' => fn () => array_map('strval', array_keys(HeroLevelBands::all())),
            'league_tier' => fn () => LeagueTier::pluck('tier_id')->map(fn ($id) => (string) $id)->all(),
            'hero_league_tier' => fn () => LeagueTier::pluck('tier_id')->map(fn ($id) => (string) $id)->all(),
            'role_league_tier' => fn () => LeagueTier::pluck('tier_id')->map(fn ($id) => (string) $id)->all(),
            'map_league_tier' => fn () => LeagueTier::pluck('tier_id')->map(fn ($id) => (string) $id)->all(),
        ];

        foreach ($checks as $parameter => $allowed) {
            if (! $request->filled($parameter)) {
                continue;
            }

            $input = $request->input($parameter);
            $values = array_map('trim', is_array($input) ? $input : explode(',', (string) $input));

            if ($parameter === 'game_map') {
                [$names, $unknown] = ApiParameters::playableMapNames($values);

                if ($unknown === []) {
                    $request->merge(['game_map' => is_array($input) ? $names : implode(',', $names)]);
                }
            } else {
                $unknown = array_values(array_diff($values, $allowed()));
            }

            if ($unknown !== []) {
                return response()->json([
                    'error' => [
                        'code' => 'unknown_'.$parameter,
                        'message' => __('Not a recognised :parameter: :values. The Variables section of the docs lists them.', ['parameter' => str_replace('_', ' ', $parameter), 'values' => implode(', ', $unknown)]),
                    ],
                ], 422);
            }
        }

        return null;
    }

    private function unsupported(string $parameter, string $why): Response
    {
        return response()->json([
            'error' => ['code' => 'unsupported_parameter', 'message' => __('`:parameter` is not accepted here.', ['parameter' => $parameter]).' '.$why],
        ], 422);
    }

    /** Tells the caller where to collect the result and how often to ask. */
    private function jobNotFound(): JsonResponse
    {
        return response()->json([
            'error' => ['code' => 'job_not_found', 'message' => __('No job with that id. Jobs expire once collected or after they age out.')],
        ], 404);
    }

    private function describeJob(JsonResponse $response, ?string $jobId): Response
    {
        if ($jobId === null) {
            return $response;
        }

        return $response
            ->header('Retry-After', self::POLL_INTERVAL)
            ->header('Location', route('api.external.jobs', ['jobId' => $jobId]));
    }
}
