<?php

/*
 * Frozen copy of app/Http/Controllers/V2/Player/FriendFoeController.php before the analyticaldb port (MySQL path only), for
 * php artisan analyticaldb:parity. Caching off, counted up to the newest game. Delete with the parity command.
 */

namespace App\Parity\Legacy\V2\Player;

use App\Http\Controllers\Controller;
use App\Models\BattlenetAccount;
use App\Models\GameType;
use App\Parity\Legacy\V2\Player\Concerns\IncrementalPlayerCache;
use App\Rules\DateInputValidation;
use App\Rules\GameMapInputValidation;
use App\Rules\GameTypeInputValidation;
use App\Rules\HeroInputByIDValidation;
use App\Rules\SeasonInputValidation;
use App\Rules\StackSizeInputValidation;
use App\Services\GlobalQueryService;
use App\Support\GlobalCacheKey;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class FriendFoeController extends Controller
{
    use IncrementalPlayerCache;

    private const CACHE_TTL_SECONDS = 1200;

    private const STATE_VERSION = 1;

    public function show(Request $request, $battletag, $blizz_id, $region)
    {
        $validationRules = [
            'battletag' => 'required|string',
            'blizz_id' => 'required|integer',
            'region' => 'required|integer',
        ];

        if (request()->has('game_type')) {
            $validationRules['game_type'] = ['sometimes', 'nullable', new GameTypeInputValidation];
        }
        if (request()->has('season')) {
            $validationRules['season'] = ['sometimes', 'nullable', new SeasonInputValidation];
        }

        if (request()->has('game_map')) {
            $validationRules['game_map'] = ['sometimes', 'nullable', new GameMapInputValidation];
        }

        $validator = Validator::make(compact('battletag', 'blizz_id', 'region'), $validationRules);

        if ($validator->fails()) {
            if (config('app.env') === 'production') {
                return \Redirect::to('/');
            } else {
                return [
                    'data' => $request->all(),
                    'status' => 'failure to validate inputs',
                ];
            }
        }

        $season = $request['season'];
        $game_type = $request['game_type'];
        $game_map = $request['game_map'];

        return view('Player.friendfoe')->with([
            'bladeGlobals' => $this->globalDataService->getBladeGlobals(),
            'playerloadsetting' => $this->globalDataService->getPlayerLoadSettings(),
            'battletag' => $battletag,
            'blizz_id' => $blizz_id,
            'region' => $region,
            'season' => $season,
            'game_type' => $game_type,
            'game_map' => $game_map,
            'gametypedefault' => $this->globalDataService->getPlayerGameTypeDefault(),
            'filters' => $this->globalDataService->getFilterData(),
            'patreon' => $this->globalDataService->checkIfSiteFlair($blizz_id, $region),
        ]);

    }

    public function getFriendFoeData(Request $request)
    {
        $validationRules = [
            'blizz_id' => 'required|integer',
            'region' => 'required|integer',
            'game_type' => ['sometimes', 'nullable', new GameTypeInputValidation],
            'season' => ['sometimes', 'nullable', new SeasonInputValidation],
            'start_date' => ['sometimes', 'nullable', new DateInputValidation],
            'end_date' => ['sometimes', 'nullable', new DateInputValidation],
            'game_map' => ['sometimes', 'nullable', new GameMapInputValidation],
            'hero' => ['sometimes', 'nullable', new HeroInputByIDValidation],
            'type' => 'required|in:friend,enemy',
            'groupsize' => ['sometimes', 'nullable', new StackSizeInputValidation],
        ];

        $validator = Validator::make($request->all(), $validationRules);

        if ($validator->fails()) {
            return [
                'data' => $request->all(),
                'errors' => $validator->errors()->all(),
                'status' => 'failure to validate inputs',
            ];
        }

        if (! false) {
            return response()->json($this->executeFriendFoeData($request));
        }

        $paramsHash = $this->stateHash($request);

        $state = $this->currentState(
            $paramsHash,
            (int) $request['blizz_id'],
            (int) $request['region'],
            fn ($query) => $this->applyFilters($query, $request),
            fn ($since, $until) => $this->fetchRows($request, $since, $until),
            fn ($state, $rows) => $this->mergeRows($state, $rows, $request['blizz_id']),
        );

        if ($state !== null) {
            return response()->json($this->buildResponse($state, $request['region']));
        }

        if (! $this->globalDataService->isGlobalAsyncEnabled()) {
            return response()->json($this->executeFriendFoeData($request));
        }

        return app(GlobalQueryService::class)->dispatchAsync(
            'FriendFoeData|'.$paramsHash,
            static::class,
            'executeFriendFoeData',
            $request->all(),
            self::CACHE_TTL_SECONDS
        );
    }

    public function executeFriendFoeData(Request $request)
    {
        $state = $this->buildState(
            $this->stateHash($request),
            (int) $request['blizz_id'],
            (int) $request['region'],
            fn ($since, $until) => $this->fetchRows($request, $since, $until),
            fn ($state, $rows) => $this->mergeRows($state, $rows, $request['blizz_id']),
        );

        return $this->buildResponse($state, $request['region']);
    }

    private function stateHash(Request $request): string
    {
        return hash('sha256', json_encode(GlobalCacheKey::normalize([
            'page' => 'friendfoe',
            'version' => self::STATE_VERSION,
            'blizz_id' => $request['blizz_id'],
            'region' => $request['region'],
            'type' => $request['type'],
            'game_type' => $request['game_type'],
            'season' => $request['season'],
            'start_date' => $request['start_date'],
            'end_date' => $request['end_date'],
            'hero' => $request['hero'],
            'game_map' => $request['game_map'],
            'groupsize' => $request['groupsize'],
            'season_dates' => $this->seasonFilterKey($request['season']),
        ])));
    }

    /** The page's filters on the player's own row, on a replay ⨝ player query. */
    private function applyFilters($query, Request $request): void
    {
        $gameType = GameType::whereIn('short_name', (array) $request['game_type'])->pluck('type_id')->toArray();
        // The page's map filter is a multi-select.
        $gameMap = $request['game_map'] ? $this->globalDataService->getGameMapFilterValues((array) $request['game_map']) : null;
        $hero = $request['hero'];
        $groupSize = $this->groupSizeValues($request['groupsize']);

        $query->whereIn('game_type', $gameType)
            ->tap(function ($query) use ($request) {
                $this->globalDataService->applySeasonsOrDateRange($query, $request['season'], $request['start_date'], $request['end_date']);
            })
            ->when(! is_null($gameMap), function ($query) use ($gameMap) {
                return $query->whereIn('game_map', $gameMap);
            })
            ->when(! is_null($hero), function ($query) use ($hero) {
                return $query->where('hero', $hero);
            })
            ->when(! is_null($groupSize), function ($query) use ($groupSize) {
                return $query->whereIn('stack_size', $groupSize);
            });
    }

    // A solo player is stored as stack_size 0 or 1.
    private function groupSizeValues($groupSize): ?array
    {
        return match ($groupSize) {
            'Solo' => [0, 1],
            'Duo' => [2],
            '3 Players' => [3],
            '4 Players' => [4],
            '5 Players' => [5],
            default => null,
        };
    }

    /** Games per team-mate or opponent, hero and result, in the player's games added after $since up to $until. */
    private function fetchRows(Request $request, ?string $since, string $until)
    {
        $type = $request['type'];
        $byParty = ! is_null($this->groupSizeValues($request['groupsize'])) && $type == 'friend';

        // The player's games on one team, then everyone on the team that counts in those games
        $rows = collect();
        foreach ([0, 1] as $team) {
            $ownGames = DB::table('replay')
                ->select('replay.replayID', 'player.party')
                ->join('player', 'player.replayID', '=', 'replay.replayID')
                ->where('player.blizz_id', $request['blizz_id'])
                ->where('replay.region', $request['region'])
                ->when(! is_null($since), fn ($query) => $query->where('replay.date_added', '>', $since))
                ->where('replay.date_added', '<=', $until)
                ->tap(fn ($query) => $this->applyFilters($query, $request))
                ->tap(fn ($query) => $this->globalDataService->excludeDuplicateReplays($query))
                ->where('team', $type == 'friend' ? $team : 1 - $team)
                ->get();

            if ($ownGames->isEmpty()) {
                continue;
            }

            $rows = $rows->concat(DB::table('replay')
                ->select('hero', 'winner', 'player.blizz_id', DB::raw('COUNT(*) AS total'))
                ->join('player', 'player.replayID', '=', 'replay.replayID')
                ->join('battletags', 'battletags.player_id', '=', 'player.battletag')
                ->whereIn('replay.replayID', $ownGames->pluck('replayID')->toArray())
                ->when($byParty, fn ($query) => $query->whereIn('party', $ownGames->pluck('party')->toArray()))
                ->where('team', $team)
                ->groupBy('hero', 'winner', 'player.blizz_id')
                ->get());
        }

        return $rows;
    }

    /**
     * [blizz_id => [wins, losses, [hero => [wins, losses]]]] for every team-mate or opponent, the player left out.
     * Hiding, the top 50, battletags and flair change without new games, so they're applied on read.
     */
    private function mergeRows(?array $state, $rows, $blizz_id): array
    {
        $state ??= [];

        foreach ($rows as $row) {
            if ($row->blizz_id == $blizz_id) {
                continue;
            }

            $result = $row->winner == 1 ? 0 : 1;
            $player = &$state[$row->blizz_id];
            $player ??= [0, 0, []];
            $player[$result] += $row->total;
            $player[2][$row->hero] ??= [0, 0];
            $player[2][$row->hero][$result] += $row->total;
            unset($player);
        }

        return $state;
    }

    private function buildResponse(array $state, $region): array
    {
        uasort($state, fn ($a, $b) => ($b[0] + $b[1]) <=> ($a[0] + $a[1]));

        // Private and banned team-mates and opponents are left out entirely, with no viewer exception
        $players = [];
        foreach ($state as $playerId => $player) {
            if (count($players) == 50) {
                break;
            }
            if (! $this->globalDataService->isHiddenFrom($playerId, $region)) {
                $players[$playerId] = $player;
            }
        }

        if (! $players) {
            return [];
        }

        // Newest battletag last, so it's the one pluck keeps
        $battletags = DB::table('heroesprofile.battletags')
            ->where('region', $region)
            ->whereIn('blizz_id', array_keys($players))
            ->orderBy('latest_game')
            ->pluck('battletag', 'blizz_id');

        $heroDataByID = $this->globalDataService->getHeroes()->keyBy('id');

        // Same rule as checkIfSiteFlair: only Patreon accounts with site flair enabled.
        $patreonAccounts = BattlenetAccount::without(['patreonAccount', 'userSettings'])
            ->whereHas('patreonAccount', fn ($query) => $query->where('site_flair', 1))
            ->get(['blizz_id', 'region'])
            ->keyBy(fn ($a) => $a->blizz_id.'|'.$a->region);

        $finalResults = [];
        foreach ($players as $playerId => [$wins, $losses, $heroes]) {
            $heroData = null;
            foreach ($heroes as $hero => [$heroWins, $heroLosses]) {
                $heroGames = $heroWins + $heroLosses;

                if ($heroData === null || $heroGames > $heroData['total_games_played']) {
                    $heroData = [
                        'hero' => $heroDataByID[$hero],
                        'total_wins' => $heroWins,
                        'total_losses' => $heroLosses,
                        'total_games_played' => $heroGames,
                    ];
                }
            }

            $gamesPlayed = $wins + $losses;

            $finalResults[] = [
                'blizz_id' => $playerId,
                'hero' => $heroData['hero']['name'],
                'hero_games' => $heroData['total_games_played'],
                'region' => $region,
                'hp_owner' => $this->globalDataService->showOwnerFlair($playerId, $region),
                'patreon' => $patreonAccounts->has($playerId.'|'.$region)
                    && ! $this->globalDataService->isFlairHidden('patreon', $playerId, $region),
                'battletag' => explode('#', $battletags[$playerId] ?? '')[0],
                'total_wins' => $wins,
                'total_losses' => $losses,
                'total_games_played' => $gamesPlayed,
                'win_rate' => $gamesPlayed ? round(($wins / $gamesPlayed) * 100, 2) : 0,
                'heroData' => $heroData,
            ];
        }

        return $finalResults;
    }
}
