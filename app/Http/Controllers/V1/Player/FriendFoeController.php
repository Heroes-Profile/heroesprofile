<?php

namespace App\Http\Controllers\V1\Player;

use App\Http\Controllers\Controller;
use App\Models\BattlenetAccount;
use App\Models\FriendFoeCache;
use App\Models\GameType;
use App\Rules\DateInputValidation;
use App\Rules\GameMapInputValidation;
use App\Rules\GameTypeInputValidation;
use App\Rules\HeroInputByIDValidation;
use App\Rules\SeasonInputValidation;
use App\Rules\StackSizeInputValidation;
use App\Services\GlobalQueryService;
use App\Support\AnalyticalDb;
use App\Support\AnalyticalDbPlayerFilters;
use App\Support\GlobalCacheKey;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class FriendFoeController extends Controller
{
    private const CACHE_TTL_SECONDS = 1200;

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

        if (! $this->globalDataService->usesProductionCaching()) {
            return response()->json($this->executeFriendFoeData($request));
        }

        $paramsHash = hash('sha256', json_encode(GlobalCacheKey::normalize([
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
        ])));

        $dbCache = FriendFoeCache::where('params_hash', $paramsHash)->first();

        if ($dbCache) {
            $latestReplayId = $this->globalDataService->latestPlayerReplayId(
                $request['blizz_id'],
                $request['region'],
                $request['game_type'],
                $request['season'],
                $request['start_date'],
                $request['end_date']
            );

            if (! $latestReplayId || $dbCache->latest_replayID >= $latestReplayId) {
                // Stored before anyone on it may have gone private or been banned, so the
                // privacy rule is applied again on the way out.
                $rows = array_values(array_filter(
                    json_decode($dbCache->data, true) ?? [],
                    fn ($row) => ! $this->globalDataService->isHiddenFrom($row['blizz_id'], $row['region'])
                ));

                return response()->json($rows);
            }
        }

        $cacheKey = 'FriendFoeData|'.$paramsHash;

        if (! $this->globalDataService->isGlobalAsyncEnabled()) {
            return response()->json($this->executeFriendFoeData($request));
        }

        return app(GlobalQueryService::class)->dispatchAsync(
            $cacheKey,
            static::class,
            'executeFriendFoeData',
            $request->all(),
            self::CACHE_TTL_SECONDS
        );
    }

    public function executeFriendFoeData(Request $request)
    {
        $blizz_id = $request['blizz_id'];
        $region = $request['region'];
        $gameType = GameType::whereIn('short_name', (array) $request['game_type'])->pluck('type_id')->toArray();

        $season = $request['season'];
        $startDate = $request['start_date'];
        $endDate = $request['end_date'];
        $type = $request['type'];
        // The page's map filter is a multi-select.
        $gameMap = $request['game_map'] ? $this->globalDataService->getGameMapFilterValues((array) $request['game_map']) : null;
        $hero = $request['hero'];
        $groupSize = $request['groupsize'];

        // A solo player is stored as stack_size 0 or 1.
        $groupSize = match ($groupSize) {
            'Solo' => [0, 1],
            'Duo' => [2],
            '3 Players' => [3],
            '4 Players' => [4],
            '5 Players' => [5],
            default => null,
        };

        $rows = collect();
        if ($gameType) {
            $where = AnalyticalDbPlayerFilters::where((int) $blizz_id, (int) $region, $gameType, $season, $startDate, $endDate);
            if (! is_null($gameMap)) {
                $where .= $gameMap ? ' AND game_map IN ('.AnalyticalDb::ints($gameMap).')' : ' AND 0';
            }
            if (! is_null($hero)) {
                $where .= ' AND hero = '.(int) $hero;
            }
            if (! is_null($groupSize)) {
                $where .= ' AND stack_size IN ('.AnalyticalDb::ints($groupSize).')';
            }

            // Everyone on the player's team (friend) or the other team (enemy) in the player's games; with a
            // group size a friend is anyone in one of the player's parties on that team
            $friend = $type == 'friend';
            $byParty = $friend && ! is_null($groupSize)
                ? " AND (team, party) IN (SELECT team, party FROM hp.games WHERE {$where})"
                : '';

            // Groups about in the order MySQL's scan first met them: by game, then by player. MySQL went by
            // player_table_id within a game, which hp.games doesn't have, so ties in games played can come out differently
            $rows = AnalyticalDb::rows('SELECT team, hero, winner, blizz_id, battletag AS player_id, count() AS games FROM hp.games
                WHERE (replay_id, team) IN (SELECT replay_id, '.($friend ? 'team' : 'toUInt8(1 - team)')." FROM hp.games WHERE {$where}){$byParty}
                GROUP BY team, hero, winner, blizz_id, battletag ORDER BY team, min((replay_id, player_order))");
        }

        // The old join on battletags left out players without a battletags row
        $known = $rows->pluck('player_id')->unique()->chunk(10000)
            ->flatMap(fn ($ids) => DB::table('battletags')->whereIn('player_id', $ids->values()->all())->pluck('player_id'))
            ->flip();
        $rows = $rows->filter(fn ($row) => isset($known[$row->player_id]));

        // Newest battletag for the blizz_id in the region last, so it's the one pluck keeps
        $battletags = [];
        foreach ($rows->pluck('blizz_id')->unique()->chunk(10000) as $ids) {
            $battletags += DB::table('heroesprofile.battletags')
                ->where('region', $region)
                ->whereIn('blizz_id', $ids->values()->all())
                ->orderBy('latest_game')
                ->pluck('battletag', 'blizz_id')
                ->all();
        }

        $result_team_zero = $rows->where('team', 0)->map(fn ($row) => (object) [
            'hero' => $row->hero, 'winner' => $row->winner, 'blizz_id' => $row->blizz_id,
            'battletag' => $battletags[$row->blizz_id] ?? null, 'total' => (int) $row->games,
        ]);
        $result_team_one = $rows->where('team', 1)->map(fn ($row) => (object) [
            'hero' => $row->hero, 'winner' => $row->winner, 'blizz_id' => $row->blizz_id,
            'battletag' => $battletags[$row->blizz_id] ?? null, 'total' => (int) $row->games,
        ]);
        unset($rows, $known, $battletags);

        // Totals as plain integers in one pass. A long career has thousands of
        // team-mates and opponents, and only the top 50 get the full row.
        $players = [];
        foreach ([$result_team_zero, $result_team_one] as $rows) {
            foreach ($rows as $row) {
                $result = $row->winner == 1 ? 'wins' : 'losses';

                $players[$row->blizz_id]['battletag'] ??= $row->battletag;
                $players[$row->blizz_id]['wins'] ??= 0;
                $players[$row->blizz_id]['losses'] ??= 0;
                $players[$row->blizz_id][$result] += $row->total;
                $players[$row->blizz_id]['heroes'][$row->hero]['wins'] ??= 0;
                $players[$row->blizz_id]['heroes'][$row->hero]['losses'] ??= 0;
                $players[$row->blizz_id]['heroes'][$row->hero][$result] += $row->total;
            }
        }
        unset($result_team_zero, $result_team_one, $rows);

        // Private and banned team-mates and opponents are left out entirely. No viewer
        // exception: this runs in the async worker and the result is shared by everyone.
        $players = array_filter($players, function ($player, $playerId) use ($blizz_id, $region) {
            return $playerId != $blizz_id && ! $this->globalDataService->isHiddenFrom($playerId, $region);
        }, ARRAY_FILTER_USE_BOTH);

        uasort($players, fn ($a, $b) => ($b['wins'] + $b['losses']) <=> ($a['wins'] + $a['losses']));
        $players = array_slice($players, 0, 50, true);

        $heroDataByID = $this->globalDataService->getHeroes()->keyBy('id');

        // Same rule as checkIfSiteFlair: only Patreon accounts with site flair enabled.
        $patreonAccounts = BattlenetAccount::without(['patreonAccount', 'userSettings'])
            ->whereHas('patreonAccount', fn ($query) => $query->where('site_flair', 1))
            ->get(['blizz_id', 'region'])
            ->keyBy(fn ($a) => $a->blizz_id.'|'.$a->region);

        $finalResults = [];
        foreach ($players as $playerId => $player) {
            $heroData = null;
            foreach ($player['heroes'] as $hero => $totals) {
                $heroGames = $totals['wins'] + $totals['losses'];

                if ($heroData === null || $heroGames > $heroData['total_games_played']) {
                    $heroData = [
                        'hero' => $heroDataByID[$hero],
                        'total_wins' => $totals['wins'],
                        'total_losses' => $totals['losses'],
                        'total_games_played' => $heroGames,
                    ];
                }
            }

            $gamesPlayed = $player['wins'] + $player['losses'];

            $finalResults[] = [
                'blizz_id' => $playerId,
                'hero' => $heroData['hero']['name'],
                'hero_games' => $heroData['total_games_played'],
                'region' => $region,
                'hp_owner' => $this->globalDataService->showOwnerFlair($playerId, $region),
                'patreon' => $patreonAccounts->has($playerId.'|'.$region)
                    && ! $this->globalDataService->isFlairHidden('patreon', $playerId, $region),
                'battletag' => explode('#', $player['battletag'])[0],
                'total_wins' => $player['wins'],
                'total_losses' => $player['losses'],
                'total_games_played' => $gamesPlayed,
                'win_rate' => $gamesPlayed ? round(($player['wins'] / $gamesPlayed) * 100, 2) : 0,
                'heroData' => $heroData,
            ];
        }

        $latestReplayId = $this->globalDataService->latestPlayerReplayId(
            $blizz_id,
            $region,
            $request['game_type'],
            $request['season'],
            $request['start_date'],
            $request['end_date']
        );

        $paramsHash = hash('sha256', json_encode(GlobalCacheKey::normalize([
            'blizz_id' => $blizz_id,
            'region' => $region,
            'type' => $type,
            'game_type' => $request['game_type'],
            'season' => $request['season'],
            'start_date' => $request['start_date'],
            'end_date' => $request['end_date'],
            'hero' => $request['hero'],
            'game_map' => $request['game_map'],
            'groupsize' => $request['groupsize'],
        ])));

        FriendFoeCache::updateOrCreate(
            ['params_hash' => $paramsHash],
            [
                'blizz_id' => $blizz_id,
                'region' => $region,
                'type' => $type,
                'latest_replayID' => $latestReplayId ?? 0,
                'data' => json_encode($finalResults),
            ]
        );

        return $finalResults;
    }
}
