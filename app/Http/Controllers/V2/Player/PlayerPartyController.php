<?php

namespace App\Http\Controllers\V2\Player;

use App\Http\Controllers\Controller;
use App\Http\Controllers\V2\Player\Concerns\IncrementalPlayerCache;
use App\Models\GameType;
use App\Rules\DateInputValidation;
use App\Rules\GameMapInputValidation;
use App\Rules\GameTypeInputValidation;
use App\Rules\HeroInputByIDValidation;
use App\Rules\SeasonInputValidation;
use App\Support\AnalyticalDb;
use App\Support\AnalyticalDbPlayerFilters;
use App\Support\GlobalCacheKey;
use App\Support\PartyCombinations;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class PlayerPartyController extends Controller
{
    use IncrementalPlayerCache;

    private const CACHE_TTL_SECONDS = 1200;

    private const CACHE_VERSION = 2;

    public function show(Request $request, $battletag, $blizz_id, $region)
    {
        $validationRules = [
            'battletag' => 'required|string',
            'blizz_id' => 'required|integer',
            'region' => 'required|integer',
        ];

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

        return view('Player.party')->with([
            'bladeGlobals' => $this->globalDataService->getBladeGlobals(),
            'playerloadsetting' => $this->globalDataService->getPlayerLoadSettings(),
            'battletag' => $battletag,
            'blizz_id' => $blizz_id,
            'region' => $region,
            'gametypedefault' => $this->globalDataService->getPlayerGameTypeDefault(),
            'filters' => $this->globalDataService->getFilterData(),
            'patreon' => $this->globalDataService->checkIfSiteFlair($blizz_id, $region),
            'urlparameters' => $request->query(),
        ]);
    }

    public function getPartyData(Request $request)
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
        ];

        $validator = Validator::make($request->all(), $validationRules);

        if ($validator->fails()) {
            return [
                'data' => $request->all(),
                'errors' => $validator->errors()->all(),
                'status' => 'failure to validate inputs',
            ];
        }

        return response()->json($this->partyResponse($this->analyticalDbCombos($request)));
    }

    /**
     * mergeCombos' state from analyticaldb's hp.games, whose rows already carry both teams' stack makeup. A game with
     * a player missing party data (old replays) is left out, as mergeCombos leaves it out.
     */
    private function analyticalDbCombos(Request $request): array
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

        $state = [];
        foreach (AnalyticalDb::rows("SELECT team_stack_value AS ally, enemy_stack_value AS enemy,
                countIf(winner = 1) AS wins, countIf(winner = 0) AS losses
            FROM hp.games WHERE {$where} AND replay_id NOT IN (
                SELECT replay_id FROM hp.games WHERE stack_size IS NULL AND replay_id IN (SELECT replay_id FROM hp.games WHERE {$where}))
            GROUP BY ally, enemy") as $row) {
            $state[$row->ally.'|'.$row->enemy] = array_filter(['wins' => (int) $row->wins, 'losses' => (int) $row->losses]);
        }

        return $state;
    }

    public function executePartyData(Request $request)
    {
        $state = $this->buildState(
            $this->paramsHash($request),
            (int) $request['blizz_id'],
            (int) $request['region'],
            $this->fetchRows($request),
            $this->mergeCombos(...)
        );

        return $this->partyResponse($state);
    }

    // One row per player in each of the player's games added after $since up to $until
    private function fetchRows(Request $request): callable
    {
        return function (?string $since, string $until) use ($request) {
            return DB::table('replay')
                ->select('replay.replayID', 'self.team AS self_team', 'self.winner', 'everyone.team', 'everyone.stack_size')
                ->join('player AS self', 'self.replayID', '=', 'replay.replayID')
                ->join('player AS everyone', 'everyone.replayID', '=', 'replay.replayID')
                ->where('self.blizz_id', $request['blizz_id'])
                ->where('replay.region', $request['region'])
                ->tap(fn ($query) => $this->applyFilters($query, $request, 'self'))
                ->tap(fn ($query) => $this->globalDataService->excludeDuplicateReplays($query))
                ->when($since, fn ($query) => $query->where('replay.date_added', '>', $since))
                ->where('replay.date_added', '<=', $until)
                ->get();
        };
    }

    // ['ally combo|enemy combo' => [wins|losses => games]]
    private function mergeCombos(?array $state, $rows): array
    {
        $state ??= [];

        // Players per group size on each team, as 5-stack, 4, 3, 2, solo.
        $games = [];
        foreach ($rows as $row) {
            $game = &$games[$row->replayID];
            $game ??= [
                'self_team' => $row->self_team,
                'winner' => $row->winner,
                'teams' => [[0, 0, 0, 0, 0], [0, 0, 0, 0, 0]],
            ];

            // Old replays have no party data. Leaving those players out means
            // the team won't add up to five, so the game is skipped on read.
            if ($row->stack_size === null || $row->stack_size === '') {
                unset($game);

                continue;
            }

            // A solo player is stored as stack_size 0 or 1.
            $size = max((int) $row->stack_size, 1);
            if ($size <= 5 && isset($game['teams'][$row->team])) {
                $game['teams'][$row->team][5 - $size]++;
            }
            unset($game);
        }

        foreach ($games as $game) {
            $combo = implode('', $game['teams'][$game['self_team']]).'|'.implode('', $game['teams'][1 - $game['self_team']]);
            $result = $game['winner'] == 1 ? 'wins' : 'losses';

            $state[$combo][$result] = ($state[$combo][$result] ?? 0) + 1;
        }

        return $state;
    }

    private function applyFilters($query, Request $request, string $player)
    {
        $gameType = GameType::whereIn('short_name', (array) $request['game_type'])->pluck('type_id')->toArray();
        $gameMap = $request['game_map'] ? $this->globalDataService->getGameMapFilterValues((array) $request['game_map']) : null;
        $hero = $request['hero'];

        return $query
            ->whereIn('replay.game_type', $gameType)
            ->tap(function ($query) use ($request) {
                $this->globalDataService->applySeasonsOrDateRange($query, $request['season'], $request['start_date'], $request['end_date']);
            })
            ->when(! is_null($gameMap), fn ($query) => $query->whereIn('replay.game_map', $gameMap))
            ->when(! is_null($hero), fn ($query) => $query->where($player.'.hero', $hero));
    }

    private function partyResponse(array $state): array
    {
        $returnData = [];

        foreach ($state as $combo => $counts) {
            [$allyCombo, $enemyCombo] = explode('|', $combo);

            // Games whose party sizes don't add up to a known setup are left out.
            $comboType = PartyCombinations::SECTIONS[$allyCombo] ?? null;
            if (! $comboType || ! isset(PartyCombinations::NAMES[$enemyCombo])) {
                continue;
            }

            $returnData[$comboType][$combo] = [
                'ally_combo' => $allyCombo,
                'enemy_combo' => $enemyCombo,
                'wins' => $counts['wins'] ?? 0,
                'losses' => $counts['losses'] ?? 0,
                'win_rate' => 0,
                'stack_size_name' => PartyCombinations::name($enemyCombo),
            ];
        }

        // Same section order as the global endpoint, solo first.
        $returnData = array_filter(array_merge(array_fill_keys(PartyCombinations::SECTIONS, null), $returnData));

        foreach ($returnData as &$combos) {
            ksort($combos);
            foreach ($combos as &$combo) {
                $gamesPlayed = $combo['wins'] + $combo['losses'];
                $combo['win_rate'] = $gamesPlayed ? round(($combo['wins'] / $gamesPlayed) * 100, 2) : 0;
            }
            unset($combo);
        }
        unset($combos);

        return $returnData;
    }

    private function paramsHash(Request $request): string
    {
        return hash('sha256', json_encode(GlobalCacheKey::normalize([
            'page' => 'party',
            'version' => self::CACHE_VERSION,
            'season_dates' => $this->seasonFilterKey($request['season']),
            'blizz_id' => $request['blizz_id'],
            'region' => $request['region'],
            'game_type' => $request['game_type'],
            'season' => $request['season'],
            'start_date' => $request['start_date'],
            'end_date' => $request['end_date'],
            'hero' => $request['hero'],
            'game_map' => $request['game_map'],
        ])));
    }
}
