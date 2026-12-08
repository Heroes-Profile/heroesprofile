@extends('layouts.app', $bladeGlobals)

@if ($userinput)
  @section('title', __('Best :hero Builds & Talent Stats — Patch :patch', ['hero' => $userinput["name"], 'patch' => $majorpatch]))
  @php
    $metaDescription = ($herogames
        ? $userinput["name"] . ' builds from ' . number_format($herogames) . ' games on patch ' . $majorpatch
        : 'Best ' . $userinput["name"] . ' builds for Heroes of the Storm on patch ' . $majorpatch)
      . ', from the largest Heroes of the Storm replay database.'
      . ($topbuild && data_get($topbuild, 'games_played')
        ? ' The top build wins ' . data_get($topbuild, 'win_rate') . '% over ' . number_format(data_get($topbuild, 'games_played')) . ' games.'
        : '')
      . ' Talent win rates at every level.';
  @endphp
  @section('meta_description', $metaDescription)
@else
  @section('title', __('Heroes of the Storm Talent Stats & Builds'))
  @section('meta_description', 'Heroes of the Storm talent win rates and builds for every hero, by patch, hero level, game mode, map and rank. Pick a hero to see its best builds.')
@endif

@section('meta_keywords', 'heroes of the storm talents, hots talents, talent stats, talent win rates, talent builds, hero talents, heroes of the storm builds')
@section('content')
  <global-talents-stats
    :heroes="{{ json_encode($heroes) }}"
    :inputhero="{{ json_encode($userinput)}}"
    :filters="{{ json_encode($filters) }}"
    :defaulttimeframe="{{ json_encode($defaulttimeframe) }}"
    :gametypedefault="{{ json_encode($gametypedefault) }}"
    :defaultbuildtype="{{ json_encode($defaultbuildtype) }}"
    :defaulttimeframetype="{{ json_encode($defaulttimeframetype) }}"
    :talentimages="{{ json_encode($talentimages) }}"
    :advancedfiltering="{{ json_encode($advancedfiltering) }}"
    :talentstatsstyle="{{ json_encode($talentstatsstyle) }}"
    :patreon-user="{{ json_encode(session('patreonSubscriberAdFree')) }}"
    :urlparameters="{{ json_encode($urlparameters) }}"
    :initialtalentdata="{{ json_encode($initialtalentdata) }}"
    :initialbuilddata="{{ json_encode($initialbuilddata) }}"

  >
    {{-- Crawlers get the heading and builds in the HTML; Vue drops it on mount --}}
    <div v-pre class="sr-only">
      <h1 class="text-xl md:text-3xl">{{ $userinput ? __(':hero Builds & Talent Stats', ['hero' => $userinput["name"]]) : __('Hero Builds & Talent Stats') }}</h1>
      @if ($userinput && $initialbuilddata)
        <h2 class="heading mt-4 mb-2">Top {{ $userinput["name"] }} Builds, Patch {{ $defaulttimeframe[0] }}</h2>
        <ol class="text-sm">
          @foreach ($initialbuilddata as $build)
            <li class="mb-1">
              {{ collect(['level_one', 'level_four', 'level_seven', 'level_ten', 'level_thirteen', 'level_sixteen', 'level_twenty'])
                  ->map(fn ($level) => data_get($build, $level . '.title') ?: data_get($build, $level . '.talent_name'))
                  ->filter()
                  ->implode(' / ') }}
              - {{ data_get($build, 'win_rate') }}% win rate over {{ number_format(data_get($build, 'games_played')) }} games
            </li>
          @endforeach
        </ol>
      @endif
    </div>
  </global-talents-stats>
@endsection
