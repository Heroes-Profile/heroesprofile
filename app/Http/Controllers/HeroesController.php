<?php

namespace App\Http\Controllers;

use App\Models\Hero;
use App\Rules\HeroInputValidation;
use App\Services\HeroPageService;
use App\Services\LocalizedGameStrings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Validator;

class HeroesController extends Controller
{
    public function index(HeroPageService $heroPageService)
    {
        return view('Heroes.heroesIndex')
            ->with([
                'bladeGlobals' => $this->globalDataService->getBladeGlobals(),
                'heroes' => $heroPageService->getIndex(),
            ]);
    }

    public function show(Request $request, HeroPageService $heroPageService, LocalizedGameStrings $localizedGameStrings, $hero)
    {
        $validator = Validator::make(['hero' => $hero], [
            'hero' => ['required', new HeroInputValidation],
        ]);

        if ($validator->fails()) {
            return redirect('/Heroes');
        }

        $heroModel = $this->globalDataService->getHeroModel($hero);
        $herodata = $this->heroData($heroModel, $heroPageService, $localizedGameStrings);
        $metadata = $herodata['metadata'];

        $summary = $heroModel->name.($metadata && $metadata->title ? ', '.$metadata->title.',' : '')
            .' is a'.(preg_match('/^[AEIOU]/i', $heroModel->new_role ?? '') ? 'n ' : ' ').($heroModel->new_role ?? '').' hero in Heroes of the Storm.';
        // The description is game markup (<n/> line breaks, <c> colours, <img> icons); the meta tag wants plain text
        $description = trim(preg_replace('/\s+/', ' ', strip_tags(str_replace('<n/>', ' ', $metadata->description ?? ''))));
        $art = 'images/heroes_rectangle_large/'.$heroModel->short_name.'.jpg';

        return view('Heroes.heroPage')
            ->with([
                'bladeGlobals' => $this->globalDataService->getBladeGlobals(),
                'heroname' => $heroModel->name,
                'herodata' => $herodata,
                'metadescription' => trim($summary.' '.$description).' Every ability and talent tooltip, plus base stats at any level from 1 to 30.',
                'ogimage' => file_exists(public_path($art)) ? asset($art) : null,
                'urlparameters' => $request->all(),
            ]);
    }

    /** A hero's page data, for its cards on the dashboard. */
    public function board(Request $request, HeroPageService $heroPageService, LocalizedGameStrings $localizedGameStrings): JsonResponse
    {
        $request->validate(['hero' => ['required', 'string', new HeroInputValidation]]);

        return response()->json($this->heroData($this->globalDataService->getHeroModel($request['hero']), $heroPageService, $localizedGameStrings));
    }

    /** In the site's language. */
    private function heroData(Hero $hero, HeroPageService $heroPageService, LocalizedGameStrings $localizedGameStrings): array
    {
        $herodata = $heroPageService->getHero($hero);

        $locale = App::getLocale();
        if ($locale !== 'en') {
            $herodata['talents'] = $localizedGameStrings->localizeTalents($herodata['talents']->toArray(), $locale);
            $herodata['abilities'] = $localizedGameStrings->localizeAbilities($herodata['abilities']->toArray(), $locale, $hero->name);
            $herodata['localized'] = $localizedGameStrings->hero($locale, $hero->id);
        }

        return $herodata;
    }
}
