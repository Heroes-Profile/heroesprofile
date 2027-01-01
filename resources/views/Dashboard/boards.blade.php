@extends('layouts.app', $bladeGlobals)
@section('title', __('Dashboard Boards'))
@section('meta_keywords', 'Heroes of the Storm, dashboard, boards, hero guides, builds, statistics')
@section('meta_description', 'Heroes of the Storm dashboards made by other players: hero guides, builds, drafting, maps and more, with live statistics')
@section('content')
  <dashboard-boards
    :found="{{ json_encode($found) }}"
    :picked="{{ json_encode($picked) }}"
    :heroes="{{ json_encode($heroes) }}"
    :maps="{{ json_encode($maps) }}"
    :tags="{{ json_encode($tags) }}"
    :patreon-user="{{ json_encode(session('patreonSubscriberAdFree')) }}"
  >
  </dashboard-boards>
@endsection
