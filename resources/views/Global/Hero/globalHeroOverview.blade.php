@extends('layouts.app', $bladeGlobals)

@section('title', __(':hero Win Rate & Stats', ['hero' => $inputhero['name']]))
@section('meta_description', 'All-time and current win rate for ' . $inputhero['name'] . ' in Heroes of the Storm: every patch since launch, average stats, best maps and matchups.')
@section('meta_keywords', 'heroes of the storm hero stats, hots hero win rate, hero win rate history, hero patch history, heroes of the storm statistics')

@section('content')
  <global-hero-overview
    :heroes="{{ json_encode($heroes) }}"
    :filters="{{ json_encode($filters) }}"
    :inputhero="{{ json_encode($inputhero) }}"
    :gametypedefault="{{ json_encode($gametypedefault) }}"
    :defaulttimeframetype="{{ json_encode($defaulttimeframetype) }}"
    :defaulttimeframe="{{ json_encode($defaulttimeframe) }}"
    :patreon-user="{{ json_encode(session('patreonSubscriberAdFree')) }}"
    :urlparameters="{{ json_encode($urlparameters) }}"
  >
  </global-hero-overview>
@endsection
