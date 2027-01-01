<?php

namespace App\Http\Controllers;

use App\Http\Controllers\V2\Player\PlayerHeroesMapsRolesController;
use App\Models\GameType;
use App\Support\AnalyticalDb;
use App\Support\AnalyticalDbPlayerFilters;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;

/**
 * Every stat card on a dashboard in one query: each card's player and filters become a condition, each condition's
 * sums are taken side by side in a single pass over hp.games, grouped by hero, map and role at once (grouping sets).
 * Counted as the player hero, map and role pages count (games with scores and talents).
 */
class DashboardStatsController extends Controller
{
    private const MAX_REQUESTS = 200;

    private const MAX_KEYS = 50;

    private const GROUPS = ['none' => null, 'hero' => 'hero', 'map' => 'game_map', 'role' => 'role'];

    private const ROLES = ['Bruiser', 'Healer', 'Melee Assassin', 'Ranged Assassin', 'Support', 'Tank'];

    private const GAME_TYPES = ['qm', 'ud', 'hl', 'tl', 'sl', 'ar'];

    // Solo is stored as stack_size 0 or 1
    private const STACK_SIZES = ['one' => [0, 1], 'two' => [2], 'three' => [3], 'four' => [4], 'five' => [5]];

    public function stats(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'requests' => 'required|array|max:'.self::MAX_REQUESTS,
            'requests.*.id' => 'required|string|max:100',
            'requests.*.blizz_id' => 'required|integer',
            'requests.*.region' => 'required|integer',
            'requests.*.game_type' => 'nullable|array',
            'requests.*.game_type.*' => 'string|in:'.implode(',', self::GAME_TYPES),
            'requests.*.season' => 'nullable|array',
            'requests.*.season.*' => 'integer',
            'requests.*.start_date' => 'nullable|date',
            'requests.*.end_date' => 'nullable|date',
            'requests.*.hero' => 'nullable|string|max:100',
            'requests.*.game_map' => 'nullable|string|max:100',
            'requests.*.role' => 'nullable|string|in:'.implode(',', self::ROLES),
            'requests.*.stack_size' => 'nullable|string|in:'.implode(',', array_keys(self::STACK_SIZES)),
            'requests.*.group' => 'required|string|in:'.implode(',', array_keys(self::GROUPS)),
            'requests.*.keys' => 'nullable|array|max:'.self::MAX_KEYS,
            'requests.*.keys.*' => 'string|max:100',
            'requests.*.stats' => 'required|array|max:60',
            'requests.*.stats.*' => 'string|max:60',
        ]);
        if ($validator->fails()) {
            return response()->json(['status' => 'invalid', 'errors' => $validator->errors()], 422);
        }

        $heroIds = $this->globalDataService->getHeroes()->pluck('id', 'name');
        $heroNames = $heroIds->flip();
        $mapIds = $this->globalDataService->getAllMapsKeyed()->mapWithKeys(fn ($map) => [$map->name => $map->map_id]);
        $mapNames = $mapIds->flip();
        $gameTypes = GameType::whereIn('short_name', self::GAME_TYPES)->pluck('type_id', 'short_name');
        $viewer = Auth::user();

        $results = [];
        $conditions = [];
        $plans = [];
        foreach ($request->input('requests') as $ask) {
            // Private and banned accounts, as the player data routes refuse them
            if ($this->globalDataService->isHiddenFrom($ask['blizz_id'], $ask['region'], $viewer)) {
                $results[$ask['id']] = ['error' => 'private'];

                continue;
            }

            $stats = array_values(array_filter($ask['stats'], fn ($stat) => $this->statParts($stat) !== null));
            $condition = $this->condition($ask, $gameTypes, $heroIds, $mapIds);
            if ($condition === null) {
                $results[$ask['id']] = ['error' => 'unknown hero or map'];

                continue;
            }
            $index = array_search($condition, $conditions, true);
            if ($index === false) {
                $conditions[] = $condition;
                $index = count($conditions) - 1;
            }
            $plans[] = ['ask' => $ask, 'stats' => $stats, 'condition' => $index];
        }

        if ($plans) {
            $rows = $this->query($conditions, $plans);
            foreach ($plans as $plan) {
                $results[$plan['ask']['id']] = $this->answer($plan, $rows, $heroIds, $mapIds, $heroNames, $mapNames);
            }
        }

        return response()->json(['status' => 'success', 'results' => (object) $results]);
    }

    /** One card's player and filters as a WHERE; null when it names a hero or map that doesn't exist */
    private function condition(array $ask, $gameTypes, $heroIds, $mapIds): ?string
    {
        $types = collect($ask['game_type'] ?? [])->map(fn ($type) => $gameTypes[$type] ?? null)->filter()->values()->all();
        $where = AnalyticalDbPlayerFilters::where((int) $ask['blizz_id'], (int) $ask['region'], $types ?: $gameTypes->values()->all(),
            $ask['season'] ?? [], $ask['start_date'] ?? null, $ask['end_date'] ?? null);

        if (! empty($ask['hero'])) {
            if (! isset($heroIds[$ask['hero']])) {
                return null;
            }
            $where .= ' AND hero = '.(int) $heroIds[$ask['hero']];
        }
        if (! empty($ask['game_map'])) {
            if (! isset($mapIds[$ask['game_map']])) {
                return null;
            }
            $where .= ' AND game_map = '.(int) $mapIds[$ask['game_map']];
        }
        if (! empty($ask['role'])) {
            $where .= " AND role = '".addslashes($ask['role'])."'";
        }
        if (! empty($ask['stack_size'])) {
            $where .= ' AND ifNull(stack_size, 0) IN ('.AnalyticalDb::ints(self::STACK_SIZES[$ask['stack_size']]).')';
        }

        return '('.$where.')';
    }

    /** A stat's sums: [kind, column]; wins, losses, games_played, win_rate, kda, kdr, avg_/sum_/max_ of a hero page stat */
    private function statParts(string $stat): ?array
    {
        if (in_array($stat, ['wins', 'losses', 'games_played', 'win_rate'], true)) {
            return ['record', null];
        }
        if ($stat === 'kda') {
            return ['ratio', ['takedowns', 'deaths']];
        }
        if ($stat === 'kdr') {
            return ['ratio', ['kills', 'deaths']];
        }
        if (preg_match('/^(avg|sum|max)_([a-z_]+)$/', $stat, $match) && in_array($match[2], PlayerHeroesMapsRolesController::STATS, true)) {
            return [$match[1], $match[2]];
        }

        return null;
    }

    private function column(string $stat): string
    {
        return $stat === 'game_length' ? AnalyticalDbPlayerFilters::playedLength() : $stat;
    }

    private function query(array $conditions, array $plans): array
    {
        return AnalyticalDb::rows($this->sql($conditions, $plans))->map(fn ($row) => $row->toArray())->all();
    }

    /** The one query: per condition, the sums every card on it asked for, under each grouping asked for */
    private function sql(array $conditions, array $plans): string
    {
        $columns = [];
        $needed = [];
        foreach ($plans as $plan) {
            $c = $plan['condition'];
            $needed[$c]['record'] = true;
            foreach ($plan['stats'] as $stat) {
                [$kind, $column] = $this->statParts($stat);
                if ($kind === 'ratio') {
                    $needed[$c]['sum'][$column[0]] = true;
                    $needed[$c]['sum'][$column[1]] = true;
                } elseif ($kind !== 'record') {
                    $needed[$c][$kind === 'max' ? 'max' : 'sum'][$column] = true;
                    if ($kind === 'avg') {
                        $needed[$c]['count'][$column] = true;
                    }
                }
            }
        }
        foreach ($needed as $c => $parts) {
            $condition = $conditions[$c];
            $columns[] = "countIf(winner = 1 AND {$condition}) AS c{$c}_wins, countIf(winner = 0 AND {$condition}) AS c{$c}_losses";
            foreach (array_keys($parts['sum'] ?? []) as $stat) {
                $columns[] = 'ifNull(sumIf('.$this->column($stat).", {$condition}), 0) AS c{$c}_sum_{$stat}";
            }
            foreach (array_keys($parts['count'] ?? []) as $stat) {
                $columns[] = 'countIf('.$this->column($stat)." IS NOT NULL AND {$condition}) AS c{$c}_count_{$stat}";
            }
            foreach (array_keys($parts['max'] ?? []) as $stat) {
                $columns[] = 'maxIf('.$this->column($stat).", {$condition}) AS c{$c}_max_{$stat}";
            }
        }

        $groups = collect($plans)->pluck('ask.group')->unique()->map(fn ($group) => self::GROUPS[$group]);
        $sets = $groups->map(fn ($group) => '('.$group.')')->implode(', ');
        // Only what's grouped by can be selected
        $select = $groups->filter()->concat($columns)->implode(', ');

        return 'SELECT '.$select.'
            FROM hp.games
            WHERE ('.implode(' OR ', $conditions).') AND has_scores = 1 AND has_talents = 1
            GROUP BY GROUPING SETS ('.$sets.')
            SETTINGS group_by_use_nulls = 1';
    }

    /** A card's numbers: { key => { stat => value } }; key '_' with no grouping */
    private function answer(array $plan, array $rows, $heroIds, $mapIds, $heroNames, $mapNames): array
    {
        $ask = $plan['ask'];
        $c = $plan['condition'];
        $group = self::GROUPS[$ask['group']];
        $wanted = null;
        if (! empty($ask['keys'])) {
            $wanted = collect($ask['keys'])->map(fn ($key) => match ($ask['group']) {
                'hero' => $heroIds[$key] ?? null,
                'map' => $mapIds[$key] ?? null,
                default => $key,
            })->filter(fn ($key) => $key !== null)->map(fn ($key) => (string) $key)->all();
        }

        $answer = [];
        foreach ($rows as $row) {
            // The grouping set a row came from: only its own key is filled
            $filled = array_keys(array_filter(['hero' => $row['hero'] ?? null, 'game_map' => $row['game_map'] ?? null, 'role' => $row['role'] ?? null], fn ($value) => $value !== null));
            if ($filled !== ($group ? [$group] : [])) {
                continue;
            }
            if ($group && $wanted !== null && ! in_array((string) $row[$group], $wanted, true)) {
                continue;
            }
            $wins = (int) $row["c{$c}_wins"];
            $losses = (int) $row["c{$c}_losses"];
            if ($wins + $losses === 0) {
                continue;
            }
            $key = match ($ask['group']) {
                'hero' => $heroNames[(int) $row['hero']] ?? (string) $row['hero'],
                'map' => $mapNames[(int) $row['game_map']] ?? (string) $row['game_map'],
                'role' => $row['role'],
                default => '_',
            };
            $values = [];
            foreach ($plan['stats'] as $stat) {
                $values[$stat] = $this->value($stat, $row, $c, $wins, $losses);
            }
            $answer[$key] = $values;
        }

        return $answer;
    }

    private function value(string $stat, array $row, int $c, int $wins, int $losses): float|int|null
    {
        $games = $wins + $losses;
        [$kind, $column] = $this->statParts($stat);

        return match (true) {
            $stat === 'wins' => $wins,
            $stat === 'losses' => $losses,
            $stat === 'games_played' => $games,
            $stat === 'win_rate' => round(100 * $wins / $games, 2),
            $kind === 'ratio' => round((float) $row["c{$c}_sum_{$column[0]}"] / max(1, (float) $row["c{$c}_sum_{$column[1]}"]), 2),
            $kind === 'sum' => (float) $row["c{$c}_sum_{$column}"],
            $kind === 'max' => $row["c{$c}_max_{$column}"] === null ? null : (float) $row["c{$c}_max_{$column}"],
            default => ((int) $row["c{$c}_count_{$column}"]) > 0
                ? round((float) $row["c{$c}_sum_{$column}"] / (int) $row["c{$c}_count_{$column}"], 2)
                : null,
        };
    }
}
