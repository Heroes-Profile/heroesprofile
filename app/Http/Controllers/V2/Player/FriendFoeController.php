<?php

namespace App\Http\Controllers\V2\Player;

use App\Http\Controllers\Controller;
use App\Http\Controllers\V2\Player\Concerns\IncrementalPlayerCache;
use App\Models\BattlenetAccount;
use App\Models\GameType;
use App\Rules\DateInputValidation;
use App\Rules\GameMapInputValidation;
use App\Rules\GameTypeInputValidation;
use App\Rules\HeroInputByIDValidation;
use App\Rules\SeasonInputValidation;
use App\Rules\StackSizeInputValidation;
use App\Support\AnalyticalDb;
use App\Support\AnalyticalDbPlayerFilters;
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

        $rows = $this->knownRows($this->analyticalDbRows($request), (int) $request['blizz_id'], (int) $request['region']);

        return response()->json($this->buildResponse($this->mergeRows(null, $rows, $request['blizz_id']), $request['region']));
    }

    /**
     * Rows whose battletag is in battletags, as fetchRows' inner join, checked only for the players who can reach
     * the shown 50: a heavy player has tens of thousands of team-mates, and 10,000 ids take MySQL ~1.5 s.
     * A player's rows only lose games here, so once 50 shown players have more games than any unchecked one
     * could, the rest can't make the list.
     */
    private function knownRows($rows, int $blizzId, int $region)
    {
        $byPlayer = [];
        foreach ($rows as $row) {
            if ($row->blizz_id != $blizzId) {
                $byPlayer[$row->blizz_id][] = $row;
            }
        }
        $upperBound = array_map(fn ($playerRows) => array_sum(array_column($playerRows, 'total')), $byPlayer);
        arsort($upperBound);
        $candidates = array_keys($upperBound);

        $kept = [];
        $checked = [];
        for ($next = 0; $next < count($candidates); $next += 100) {
            $batch = array_slice($candidates, $next, 100);
            $known = DB::table('battletags')
                ->whereIn('player_id', collect($batch)->flatMap(fn ($id) => array_column($byPlayer[$id], 'battletag'))->unique()->values()->all())
                ->pluck('player_id')
                ->flip();
            foreach ($batch as $id) {
                $checked[$id] = 0;
                foreach ($byPlayer[$id] as $row) {
                    if (isset($known[$row->battletag])) {
                        $kept[spl_object_id($row)] = true;
                        $checked[$id] += $row->total;
                    }
                }
            }

            $unchecked = $upperBound[$candidates[$next + 100] ?? null] ?? 0;
            $sure = array_filter($checked, fn ($games, $id) => $games > $unchecked && ! $this->globalDataService->isHiddenFrom($id, $region), ARRAY_FILTER_USE_BOTH);
            if (count($sure) >= 50) {
                break;
            }
        }

        // In the query's order, so ties fall as before
        return $rows->filter(fn ($row) => isset($kept[spl_object_id($row)]))->values();
    }

    /**
     * fetchRows from hp.games: everyone on the counted team in the player's games, read by replay_id. fetchRows
     * inner-joins battletags, so players without a battletags row are left out here too.
     */
    private function analyticalDbRows(Request $request)
    {
        $where = AnalyticalDbPlayerFilters::where((int) $request['blizz_id'], (int) $request['region'],
            GameType::whereIn('short_name', (array) $request['game_type'])->pluck('type_id')->all(),
            $request['season'], $request['start_date'], $request['end_date']);
        if ($request['game_map']) {
            $where .= ' AND game_map IN ('.AnalyticalDb::ints($this->globalDataService->getGameMapFilterValues((array) $request['game_map'])).')';
        }
        if ($request['hero']) {
            $where .= ' AND hero = '.(int) $request['hero'];
        }
        $groupSize = $this->groupSizeValues($request['groupsize']);
        if (! is_null($groupSize)) {
            $where .= ' AND stack_size IN ('.AnalyticalDb::ints($groupSize).')';
        }

        $friend = $request['type'] == 'friend';
        // As fetchRows: team-mates whose party is any of the player's parties on that team, not only that game's
        $byParty = $friend && ! is_null($groupSize)
            ? " AND (team, party) IN (SELECT team, party FROM hp.games WHERE {$where})"
            : '';

        return AnalyticalDb::rows('SELECT team, hero, winner, blizz_id, battletag, count() AS total FROM hp.games
            WHERE (replay_id, team) IN (SELECT replay_id, '.($friend ? 'team' : 'toUInt8(1 - team)')." FROM hp.games WHERE {$where}){$byParty}
            GROUP BY team, hero, winner, blizz_id, battletag ORDER BY team, min((replay_id, player_order))");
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
