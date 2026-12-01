@extends('layouts.app', $bladeGlobals)  
@section('title', __('Community Support'))
{{-- Only shown while the site is turned off for maintenance; never a page to land on from search --}}
@section('robots', 'noindex, nofollow')
@section('meta_keywords', 'heroes profile, home page, hero statistics, player data')
@section('meta_description', 'Explore hero statistics, player data, and more on Heroes Profile, your source for in-depth insights into the Heroes of the Storm community.')
@section('content')
  <community-support
    :patreonearnings="{{ json_encode($patreonEarnings) }}"
    :patreongoal="{{ json_encode($patreonGoal) }}"
  >
  </community-support>
@endsection
