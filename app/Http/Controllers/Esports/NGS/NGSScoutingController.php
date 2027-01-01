<?php

namespace App\Http\Controllers\Esports\NGS;

use App\Http\Controllers\Controller;
use App\Models\NGS\NGSTeam;
use App\Rules\NGSDivisionInputValidation;
use App\Rules\NGSSeasonInputValidation;
use App\Support\AnalyticalDb;
use App\Support\NgsScoutingReport;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** A scouting report on one NGS team, for the dashboard's NGS Scouting board. */
class NGSScoutingController extends Controller
{
    /** How far back their Storm League games go */
    private const RECENT_DAYS = 90;

    public function report(Request $request): JsonResponse
    {
        $input = $this->input($request);
        $mine = ($input['mine'] ?? null) && $input['mine'] !== $input['team'] ? $this->scout($input['mine'], $input['season'], null) : null;

        return response()->json($this->scout($input['team'], $input['season'], $input['division'])->toArray($mine));
    }

    /** What their players have picked in Storm League lately, by blizz_id. Private profiles are left out */
    public function stormLeague(Request $request): JsonResponse
    {
        $input = $this->input($request);
        $restricted = $this->globalDataService->restrictedAccountKeys();
        $accounts = array_filter($this->scout($input['team'], $input['season'], $input['division'])->accounts(), fn ($account) => ! isset($restricted[implode('|', $account)]));
        if (! $accounts) {
            return response()->json(['days' => self::RECENT_DAYS, 'players' => (object) []]);
        }
        $heroes = $this->globalDataService->getHeroes()->keyBy('id');
        $pairs = implode(', ', array_map(fn ($account) => sprintf('(%d, %d)', ...$account), $accounts));
        $rows = AnalyticalDb::rows('SELECT blizz_id, hero, count() AS games, sum(winner) AS wins FROM hp.games
            WHERE blizz_id IN ('.AnalyticalDb::ints(array_column($accounts, 0)).') AND (blizz_id, region) IN ('.$pairs.") AND game_type = 5 AND is_duplicate = 0
              AND game_date >= '".now()->subDays(self::RECENT_DAYS)->toDateTimeString()."'
            GROUP BY blizz_id, hero ORDER BY games DESC, hero");

        return response()->json(['days' => self::RECENT_DAYS, 'players' => (object) $rows->groupBy('blizz_id')->map(fn ($played) => [
            'games' => $played->sum('games'),
            'heroes' => $played->take(4)->map(fn ($row) => ['hero' => $heroes[$row->hero], 'games' => (int) $row->games, 'wins' => (int) $row->wins, 'win_rate' => round($row->wins / $row->games * 100, 2)])->values(),
        ])->all()]);
    }

    private function input(Request $request): array
    {
        $input = $request->validate([
            'team' => 'required|string|max:200',
            'mine' => 'nullable|string|max:200',
            'season' => ['nullable', new NGSSeasonInputValidation],
            'division' => ['nullable', new NGSDivisionInputValidation],
        ]);

        return ['season' => (int) ($input['season'] ?? NGSTeam::max('season')), 'division' => $input['division'] ?? null] + $input;
    }

    private function scout(string $team, int $season, ?string $division): NgsScoutingReport
    {
        return new NgsScoutingReport($team, $season, $division, $this->globalDataService->getHeroes());
    }
}
