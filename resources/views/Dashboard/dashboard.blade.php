@extends('layouts.app', $bladeGlobals)
@section('title', $title ?? __('Dashboard'))
{{-- Only a published board is for search engines --}}
@empty($board['published_id'])
@section('robots', 'noindex, nofollow')
@endempty
@section('meta_keywords', 'dashboard')
@section('meta_description', $description ?? 'Your Heroes Profile dashboard')
{{-- The canvas fills the window under the nav --}}
@section('no_ads', true)
@section('no_footer', true)
{{-- The site's nav hidden over the board (its toggle in DashboardPage), from the first paint --}}
@section('body_class', $hideNav ? 'dashboard-nav-hidden' : '')
@section('content')
  <dashboard-page
    :cards="{{ json_encode($cards) }}"
    :arrows="{{ json_encode($arrows) }}"
    :card-types="{{ json_encode($cardTypes) }}"
    :filters="{{ json_encode($filters) }}"
    :regionsmap="{{ json_encode($regions) }}"
    :own-player="{{ json_encode($ownPlayer) }}"
    :board="{{ json_encode($board) }}"
    :hide-nav="{{ json_encode($hideNav) }}"
    :boards="{{ json_encode($boards) }}"
    :readonly="{{ json_encode($readonly) }}"
    :show-analytics="{{ json_encode($showAnalytics) }}"
    :analytics="{{ json_encode($analytics) }}"
    :page-defaults="{{ json_encode($pageDefaults) }}"
  >
  </dashboard-page>
@endsection
