<?php

namespace App\Http\Controllers;

use App\Models\Battletag;
use App\Models\Map;
use App\Rules\BattletagInputProhibitCharacters;
use App\Support\AnalyticalDb;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class BattletagSearchController extends Controller
{
    public function show(Request $request, $userinput, $type)
    {
        $validationRules = [
            'userinput' => ['required', 'string', 'max:255', new BattletagInputProhibitCharacters],
            'type' => ['required', 'string', 'in:all,battlenet,alt'],
        ];

        $validator = Validator::make(compact('userinput', 'type'), $validationRules);

        if ($validator->fails()) {
            if (config('app.env') === 'production') {
                return \Redirect::to('/');
            } else {
                return [
                    'data' => compact('userinput', 'type'),
                    'errors' => $validator->errors()->all(),
                    'status' => 'failure to validate inputs',
                ];
            }
        }

        return view('searchedBattletagHolding')->with(['userinput' => $userinput, 'type' => $type, 'bladeGlobals' => $this->globalDataService->getBladeGlobals()]);
    }

    public function battletagSearch(Request $request)
    {
        $validator = Validator::make($request->only('userinput'), ['userinput' => ['required', 'string', new BattletagInputProhibitCharacters]]);

        if ($validator->fails()) {
            return [
                'data' => $request->all(),
                'errors' => $validator->errors()->all(),
                'status' => 'failure to validate inputs',
            ];
        }

        $data = $this->searchForBattletag($request['userinput']);

        foreach ($data as $item) {
            unset($item->battletag);
        }

        return $data;
    }

    public function friendFoeSearch(Request $request)
    {
        $validator = Validator::make($request->only(['userinput', 'region', 'blizz_id']), [
            'userinput' => ['required', 'string', new BattletagInputProhibitCharacters],
            'region' => ['required', 'integer'],
            // The profile being filtered: only players who shared a game with it come back
            'blizz_id' => ['nullable', 'integer'],
        ]);

        if ($validator->fails()) {
            return [
                'data' => $request->all(),
                'errors' => $validator->errors()->all(),
                'status' => 'failure to validate inputs',
            ];
        }

        $region = (int) $request['region'];
        $data = $this->searchForBattletag($request['userinput'], $region);

        if ($request['blizz_id'] && $data !== []) {
            $data = $this->playedWith($data, (int) $request['blizz_id'], $region);
        }

        foreach ($data as $item) {
            unset($item->battletag);
        }

        return $data;
    }

    /**
     * Keeps the accounts that were in a game with the profile player (same team or not), each with how many,
     * most games together first. The profile player itself is left out, and so are custom games.
     */
    private function playedWith(array $accounts, int $blizzId, int $region): array
    {
        $candidateIds = array_values(array_unique(array_map(fn ($account) => $account->blizz_id, $accounts)));

        // The candidates' rows in games the profile player was in, both sides read through by_player
        $together = AnalyticalDb::rows('SELECT blizz_id, count() AS games FROM hp.games
            WHERE blizz_id IN ('.AnalyticalDb::ints($candidateIds).') AND blizz_id != '.$blizzId.' AND region = '.$region.' AND game_type != 0
              AND replay_id IN (SELECT replay_id FROM hp.games WHERE blizz_id = '.$blizzId.' AND region = '.$region.' AND is_duplicate = 0)
            GROUP BY blizz_id')->pluck('games', 'blizz_id');

        $kept = [];
        foreach ($accounts as $account) {
            if ((int) $account->region === $region && isset($together[$account->blizz_id])) {
                $account->gamesTogether = (int) $together[$account->blizz_id];
                $kept[] = $account;
            }
        }

        usort($kept, fn ($a, $b) => $b->gamesTogether - $a->gamesTogether);

        return $kept;
    }

    private function searchForBattletag($input, ?int $region = null)
    {
        $rows = Battletag::select('blizz_id', 'battletag', 'region', 'latest_game')
            ->when(
                str_contains($input, '#'),
                fn ($q) => $q->where('battletag', $input),
                fn ($q) => $q->where('battletag', 'LIKE', $input.'#%')
            )
            ->when($region, fn ($q) => $q->where('region', $region))
            ->orderByDesc('latest_game')
            ->limit(500)
            ->get();

        $restricted = $this->globalDataService->restrictedAccountKeys();
        $accounts = [];

        foreach ($rows as $row) {
            $key = $row->blizz_id.'|'.$row->region;

            // Newest first, so the first row seen for an account is its current battletag.
            if (isset($restricted[$key]) || isset($accounts[$key])) {
                continue;
            }

            $accounts[$key] = $row;

            if (count($accounts) === 50) {
                break;
            }
        }

        if ($accounts === []) {
            return [];
        }

        $pairs = implode(', ', array_map(fn ($a) => '('.(int) $a->blizz_id.', '.(int) $a->region.')', $accounts));
        $blizzIds = array_values(array_unique(array_map(fn ($a) => $a->blizz_id, $accounts)));

        // Each account's non-custom games and its latest one; the blizz_id list lets by_player seek
        $stats = AnalyticalDb::rows('SELECT blizz_id, region, count() AS games, toString(max(game_date)) AS latest,
                argMax(replay_id, (game_date, replay_id)) AS replayID, argMax(hero, (game_date, replay_id)) AS hero,
                argMax(game_map, (game_date, replay_id)) AS game_map
            FROM hp.games
            WHERE blizz_id IN ('.AnalyticalDb::ints($blizzIds).') AND (blizz_id, region) IN ('.$pairs.')
              AND game_type != 0 AND is_duplicate = 0
            GROUP BY blizz_id, region')
            ->keyBy(fn ($row) => $row->blizz_id.'|'.$row->region);
        $latest = $stats;

        $heroData = $this->globalDataService->getHeroes()->keyBy('id');
        $maps = Map::all()->keyBy('map_id');
        $regions = $this->globalDataService->getRegionIDtoString();

        $returnData = [];

        foreach ($accounts as $key => $item) {
            $games = (int) ($stats[$key]->games ?? 0);

            if ($games === 0) {
                continue;
            }

            $item->totalGamesPlayed = $games;
            $item->latestMap = $maps[$latest[$key]->game_map ?? null] ?? null;
            $item->latestHero = $heroData[$latest[$key]->hero ?? null] ?? null;
            $item->latestReplayID = $latest[$key]->replayID ?? null;
            // Latest non-custom game
            $item->latest_game = $stats[$key]->latest;
            $item->battletagShort = explode('#', $item->battletag)[0];
            $item->regionName = $regions[$item->region] ?? null;

            $returnData[] = $item;
        }

        usort($returnData, fn ($a, $b) => $b->totalGamesPlayed - $a->totalGamesPlayed);

        return $returnData;
    }
}
