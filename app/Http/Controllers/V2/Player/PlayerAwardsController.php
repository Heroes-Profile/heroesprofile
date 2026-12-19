<?php

namespace App\Http\Controllers\V2\Player;

use App\Http\Controllers\Controller;
use App\Models\Award;
use App\Models\GameType;
use App\Models\Map;
use App\Rules\DateInputValidation;
use App\Rules\GameMapInputValidation;
use App\Rules\GameTypeInputValidation;
use App\Rules\HeroInputByIDValidation;
use App\Rules\RoleInputValidation;
use App\Rules\SeasonInputValidation;
use App\Support\AnalyticalDb;
use App\Support\AnalyticalDbPlayerFilters;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Validator;

class PlayerAwardsController extends Controller
{
    // Replays before this have no match awards recorded
    private const AWARD_TRACKING_REPLAY_ID = 10355545;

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

        return view('Player.awards')->with([
            'bladeGlobals' => $this->globalDataService->getBladeGlobals(),
            'playerloadsetting' => $this->globalDataService->getPlayerLoadSettings(),
            'gametypedefault' => $this->globalDataService->getPlayerGameTypeDefault(),
            'battletag' => $battletag,
            'blizz_id' => $blizz_id,
            'region' => $region,
            'filters' => $this->globalDataService->getFilterData(),
            'patreon' => $this->globalDataService->checkIfSiteFlair($blizz_id, $region),
        ]);
    }

    private function validationRules(): array
    {
        return [
            'battletag' => 'required|string',
            'blizz_id' => 'required|integer',
            'region' => 'required|integer',
            'game_type' => ['required', new GameTypeInputValidation],
            'hero' => ['sometimes', 'nullable', new HeroInputByIDValidation],
            'role' => ['sometimes', 'nullable', new RoleInputValidation],
            'game_map' => ['sometimes', 'nullable', new GameMapInputValidation],
            'season' => ['sometimes', 'nullable', new SeasonInputValidation],
            'start_date' => ['sometimes', 'nullable', new DateInputValidation],
            'end_date' => ['sometimes', 'nullable', new DateInputValidation],
        ];
    }

    /**
     * Every game with one award under the same filters, newest first.
     */
    public function getAwardGames(Request $request)
    {
        $validator = Validator::make($request->all(), array_merge($this->validationRules(), [
            // Without one, every award: the page's Recent Awards
            'award_id' => 'nullable|integer',
            'pagination_page' => 'required|integer|min:1',
            // The site's Recent Awards asks for 8; the API keeps 100
            'per_page' => 'nullable|integer|in:8,100',
        ]));

        if ($validator->fails()) {
            return [
                'data' => $request->all(),
                'errors' => $validator->errors()->all(),
                'status' => 'failure to validate inputs',
            ];
        }

        $lookups = $this->rowLookups();
        $perPage = (int) ($request['per_page'] ?? 100);
        $page = (int) $request['pagination_page'];
        $where = $this->analyticalDbWhere($request).' AND '
            .$this->analyticalDbAwardIn($request['award_id'] ? [$request['award_id']] : $lookups['awards']->keys()->all());

        $total = (int) AnalyticalDb::rows('SELECT count() AS total FROM hp.games WHERE '.$where)->first()->total;
        $rows = $total === 0 ? collect() : $this->analyticalDbAwardRows($where, $perPage, ($page - 1) * $perPage);

        // As the query builder's paginate() builds it
        return (new LengthAwarePaginator($rows, $total, $perPage, $page, ['path' => Paginator::resolveCurrentPath(), 'pageName' => 'page']))
            ->through(fn ($row) => $this->formatAwardRow($row, $lookups));
    }

    /** baseQuery on hp.games: its scores join is has_scores, heroes.new_role is the role column */
    private function analyticalDbWhere(Request $request): string
    {
        $where = AnalyticalDbPlayerFilters::where((int) $request['blizz_id'], (int) $request['region'],
            GameType::whereIn('short_name', (array) $request['game_type'])->pluck('type_id')->all(),
            $request['season'], $request['start_date'], $request['end_date'])
            .' AND has_scores = 1 AND replay_id > '.self::AWARD_TRACKING_REPLAY_ID;
        if ($request['hero']) {
            $where .= ' AND hero = '.(int) $request['hero'];
        }
        if ($request['role']) {
            $where .= " AND role = '".addslashes($request['role'])."'";
        }
        if ($request['game_map']) {
            $where .= ' AND game_map IN ('.AnalyticalDb::ints(Map::whereIn('name', (array) $request['game_map'])->pluck('map_id')->all()).')';
        }

        return $where;
    }

    // match_award is a string, as scores.match_award is
    private function analyticalDbAwardIn(array $awardIds): string
    {
        return 'match_award IN ('.collect($awardIds)->map(fn ($id) => "'".(int) $id."'")->implode(', ').')';
    }

    // An alias named game_date would replace the column in the WHERE's date filters
    private function analyticalDbAwardRows(string $where, int $limit, int $offset = 0)
    {
        return AnalyticalDb::rows('SELECT replay_id AS replayID, toString(game_date) AS game_date_string, game_type, game_map, hero, winner, match_award
            FROM hp.games WHERE '.$where.' ORDER BY replay_id DESC LIMIT '.$limit.' OFFSET '.$offset)
            ->map(fn ($row) => (object) [
                'replayID' => $row->replayID,
                'game_date' => $row->game_date_string,
                'game_type' => $row->game_type,
                'game_map' => $row->game_map,
                'hero' => $row->hero,
                'winner' => $row->winner,
                'match_award' => $row->match_award,
            ]);
    }

    public function getData(Request $request)
    {
        $validator = Validator::make($request->all(), $this->validationRules());

        if ($validator->fails()) {
            return [
                'data' => $request->all(),
                'errors' => $validator->errors()->all(),
                'status' => 'failure to validate inputs',
            ];
        }

        return response()->json($this->awardsResponse($this->analyticalDbAwards($request)));
    }

    /** mergeAwards' state from hp.games, every game at once */
    private function analyticalDbAwards(Request $request): array
    {
        $where = $this->analyticalDbWhere($request);
        $awardWhere = $where.' AND '.$this->analyticalDbAwardIn(Award::pluck('award_id')->all());

        return [
            'total_games' => (int) AnalyticalDb::rows('SELECT count() AS total FROM hp.games WHERE '.$where)->first()->total,
            'counts' => AnalyticalDb::rows('SELECT match_award, count() AS total FROM hp.games WHERE '.$awardWhere.' GROUP BY match_award')
                ->mapWithKeys(fn ($row) => [(int) $row->match_award => (int) $row->total])
                ->all(),
            'recent' => $this->analyticalDbAwardRows($awardWhere, 5)->map(fn ($row) => (array) $row)->all(),
        ];
    }

    private function awardsResponse(array $state): array
    {
        $lookups = $this->rowLookups();
        $totalGames = $state['total_games'];

        $awardTotals = $lookups['awards']->map(function ($award) use ($state, $totalGames) {
            $count = (int) ($state['counts'][$award->award_id] ?? 0);

            return [
                'award_id' => $award->award_id,
                'title' => $award->title,
                'icon' => $award->icon,
                'description' => $award->description,
                'count' => $count,
                'rate' => $totalGames > 0 ? round(($count / $totalGames) * 100, 2) : 0,
            ];
        })->sortByDesc('count')->values();

        $recentAwards = collect($state['recent'])
            ->map(fn ($row) => $this->formatAwardRow((object) $row, $lookups));

        return [
            'total_games' => $totalGames,
            'awards' => $awardTotals,
            'recent_awards' => $recentAwards,
        ];
    }

    private function rowLookups(): array
    {
        return [
            'game_types' => $this->globalDataService->getGameTypeIDtoString(),
            'maps' => Map::all()->keyBy('map_id'),
            'heroes' => $this->globalDataService->getHeroes()->keyBy('id'),
            'awards' => Award::all()->keyBy('award_id'),
        ];
    }

    private function formatAwardRow($row, array $lookups): array
    {
        return [
            'replayID' => $row->replayID,
            'game_date' => $row->game_date,
            'game_type' => $lookups['game_types'][$row->game_type],
            'game_map' => $lookups['maps'][$row->game_map],
            'hero' => $lookups['heroes'][$row->hero],
            'winner' => $row->winner,
            'award' => $lookups['awards'][$row->match_award],
        ];
    }
}
