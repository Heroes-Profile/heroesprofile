<?php

/*
 * Frozen copy of app/Http/Controllers/BattletagSearchController.php before the analyticaldb port (MySQL path only), for
 * php artisan analyticaldb:parity. Caching off, counted up to the newest game. Delete with the parity command.
 */

namespace App\Parity\Legacy;

use App\Http\Controllers\Controller;
use App\Models\Battletag;
use App\Models\Map;
use App\Rules\BattletagInputProhibitCharacters;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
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
     * most games together first. The profile player itself is left out.
     */
    private function playedWith(array $accounts, int $blizzId, int $region): array
    {
        $candidateIds = array_values(array_unique(array_map(fn ($account) => $account->blizz_id, $accounts)));

        $together = DB::connection('heroesprofile')->table('player as me')
            ->join('player as ff', 'ff.replayID', '=', 'me.replayID')
            ->join('replay', 'replay.replayID', '=', 'me.replayID')
            ->where('me.blizz_id', $blizzId)
            ->where('replay.region', $region)
            ->whereIn('ff.blizz_id', $candidateIds)
            ->where('ff.blizz_id', '<>', $blizzId)
            ->tap(fn ($query) => $this->globalDataService->excludeDuplicateReplays($query))
            ->groupBy('ff.blizz_id')
            ->select('ff.blizz_id', DB::raw('COUNT(*) AS games'))
            ->pluck('games', 'ff.blizz_id');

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

        // Separate whereIn lists rather than OR'd (blizz_id, region) pairs, so MySQL can
        // seek player.blizzid_hero. That can match pairs outside $accounts; they are
        // dropped once the rows are keyed.
        $blizzIds = array_values(array_unique(array_map(fn ($a) => $a->blizz_id, $accounts)));
        $regionIds = array_values(array_unique(array_map(fn ($a) => $a->region, $accounts)));
        $rowKey = fn ($row) => $row->blizz_id.'|'.$row->region;

        $stats = DB::connection('heroesprofile')->table('player')
            ->join('replay', 'replay.replayID', '=', 'player.replayID')
            ->whereIn('player.blizz_id', $blizzIds)
            ->whereIn('replay.region', $regionIds)
            ->where('replay.game_type', '<>', 0) // Exclude custom games
            ->tap(fn ($query) => $this->globalDataService->excludeDuplicateReplays($query))
            ->groupBy('player.blizz_id', 'replay.region')
            ->select('player.blizz_id', 'replay.region', DB::raw('COUNT(*) AS games'), DB::raw('MAX(replay.game_date) AS latest'))
            ->get()
            ->keyBy($rowKey)
            ->intersectByKeys($accounts);

        $latest = $stats->isEmpty() ? collect() : DB::connection('heroesprofile')->table('player')
            ->join('replay', 'replay.replayID', '=', 'player.replayID')
            ->whereIn('player.blizz_id', $blizzIds)
            ->whereIn('replay.region', $regionIds)
            ->whereIn('replay.game_date', $stats->pluck('latest')->unique()->values()->all())
            ->where('replay.game_type', '<>', 0)
            ->tap(fn ($query) => $this->globalDataService->excludeDuplicateReplays($query))
            ->select('player.blizz_id', 'replay.region', 'replay.replayID', 'replay.game_date', 'player.hero', 'replay.game_map')
            ->get()
            ->filter(fn ($row) => isset($stats[$rowKey($row)]) && $row->game_date == $stats[$rowKey($row)]->latest)
            ->unique($rowKey)
            ->keyBy($rowKey);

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
