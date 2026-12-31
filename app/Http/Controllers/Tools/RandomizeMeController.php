<?php

namespace App\Http\Controllers\Tools;

use App\Http\Controllers\Global\GlobalsInputValidationController;
use App\Models\HeroesDataTalent;
use App\Models\Map;
use App\Rules\HeroInputValidation;
use App\Support\AnalyticalDb;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class RandomizeMeController extends GlobalsInputValidationController
{
    /** The maps, for its cards on the dashboard. */
    public function board(): JsonResponse
    {
        return response()->json(['maps' => $this->maps()]);
    }

    /** ARAM rolls an ARAM map, Storm League one in the ranked rotation. */
    private function maps(): Collection
    {
        return $this->globalDataService->getMaps()->map(fn ($map) => [
            'name' => $map->name,
            'type' => $map->type,
            'ranked_rotation' => (int) $map->ranked_rotation,
        ])->values();
    }

    public function show(Request $request)
    {
        return view('Tools.randomizeMe')
            ->with([
                'heroes' => $this->globalDataService->getHeroes(),
                'maps' => $this->maps(),
                'defaulttimeframe' => $this->globalDataService->getDefaultTimeframe(),
                'bladeGlobals' => $this->globalDataService->getBladeGlobals(),
            ]);
    }

    public function getRandomBuild(Request $request)
    {
        $validationRules = [
            'hero' => ['required', new HeroInputValidation],
            'game_type' => ['nullable', Rule::in(['sl', 'qm', 'ar'])],
        ];

        $validator = Validator::make($request->all(), $validationRules);

        if ($validator->fails()) {
            return response()->json([
                'errors' => $validator->errors()->all(),
            ], 422);
        }

        $heroName = $request['hero'];
        $heroId = $this->globalDataService->getHeroFilterValue($heroName);

        $gameType = $request['game_type'] ? $this->globalDataService->getGameTypeFilterValues($request['game_type']) : null;

        // A build from the rolled mode when the hero has one, otherwise from any mode
        $rows = $gameType ? $this->recentBuilds($heroId, $gameType) : collect();
        if ($rows->isEmpty()) {
            $rows = $this->recentBuilds($heroId, null);
        }

        if ($rows->isEmpty()) {
            return response()->json(['build' => null]);
        }

        $talentData = HeroesDataTalent::all()->keyBy('talent_id');
        $gameTypeMap = $this->globalDataService->getGameTypeIDtoString();
        $regionMap = $this->globalDataService->getRegionIDtoString();
        $mapData = Map::all()->keyBy('map_id');

        // mt_rand, unlike Collection::random(), can be seeded by tests
        $row = $rows->values()[mt_rand(0, $rows->count() - 1)];

        $build = [
            'level_one' => $row->level_one ? $talentData[$row->level_one] ?? null : null,
            'level_four' => $row->level_four ? $talentData[$row->level_four] ?? null : null,
            'level_seven' => $row->level_seven ? $talentData[$row->level_seven] ?? null : null,
            'level_ten' => $row->level_ten ? $talentData[$row->level_ten] ?? null : null,
            'level_thirteen' => $row->level_thirteen ? $talentData[$row->level_thirteen] ?? null : null,
            'level_sixteen' => $row->level_sixteen ? $talentData[$row->level_sixteen] ?? null : null,
            'level_twenty' => $row->level_twenty ? $talentData[$row->level_twenty] ?? null : null,
            'game_type' => $gameTypeMap[$row->game_type]->name ?? null,
            'region' => $regionMap[$row->region] ?? null,
            'game_map' => $mapData[$row->game_map]->name ?? null,
            // The game the build was taken from, for its Review game link
            'replay_id' => $row->replayID,
        ];

        return response()->json(['build' => $build]);
    }

    private function recentBuilds($heroId, $gameType)
    {
        $gameTypes = $gameType ? 'game_type IN ('.AnalyticalDb::ints($gameType).')' : 'game_type != 0';

        // Fully ordered, so the same games give the same candidates
        return AnalyticalDb::rows('SELECT level_one, level_four, level_seven, level_ten, level_thirteen, level_sixteen, level_twenty,
                game_type, region, game_map, replay_id AS replayID
            FROM hp.games
            WHERE hero = '.(int) $heroId.' AND '.$gameTypes." AND game_date >= '".now()->subDays(30)->toDateTimeString()."'
                AND is_duplicate = 0 AND level_twenty != 0
            ORDER BY game_date DESC, replay_id DESC, blizz_id
            LIMIT 1000");
    }
}
