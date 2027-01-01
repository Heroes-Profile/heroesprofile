<?php

namespace App\Http\Controllers\Esports\CCL;

use App\Http\Controllers\Controller;
use App\Models\CCL\CCLTeam;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class CCLController extends Controller
{
    public function show(Request $request)
    {
        $defaultseason = CCLTeam::max('season');

        return view('Esports.CCL.cclMain')
            ->with([
                'bladeGlobals' => $this->globalDataService->getBladeGlobals(),
                'heroes' => $this->globalDataService->getHeroes(),
                'defaultseason' => $defaultseason,
                'filters' => $this->globalDataService->getFilterData(),
                'talentimages' => $this->globalDataService->getPreloadTalentImageUrls(),
                'urlparameters' => $request->query(),
                'organizations' => $this->organizations(),
            ]);
    }

    /** Every organization with its season, so the dropdown lists the chosen season's teams. */
    public function organizations()
    {
        return CCLTeam::select('team_name', 'season')
            ->distinct()
            ->orderBy('team_name')
            ->get()
            ->map(function ($team) {
                return [
                    'code' => $team->team_name,
                    'name' => $team->team_name,
                    'season' => $team->season,
                ];
            });
    }

    public function getOrganizationData(Request $request)
    {
        $validationRules = [
            'season' => ['required', Rule::in(CCLTeam::distinct()->pluck('season')->all())],
        ];

        $validator = Validator::make($request->all(), $validationRules);

        // JSON in every environment, not a redirect home that hands the page the home page's HTML. Still a 200, as /api/v1
        // has always answered it (the old design reads it)
        if ($validator->fails()) {
            return [
                'data' => $request->all(),
                'status' => 'failure to validate inputs',
            ];
        }

        return CCLTeam::where('season', $request['season'])->get();
    }
}
