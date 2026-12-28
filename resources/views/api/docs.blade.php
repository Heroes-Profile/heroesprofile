@extends('layouts.api')

@section('title', __('API Docs: Endpoints, Parameters & Responses'))
@section('meta_description', __('Every endpoint in the Heroes Profile API for Heroes of the Storm data: its parameters, response shape and quota key.'))

@push('head')
  <link rel="alternate" type="application/atom+xml" title="Heroes Profile API change log" href="{{ url('/Api/Docs/changelog.atom') }}">
@endpush

@section('content')
  <api-docs
    :spec="{{ json_encode($spec) }}"
    :authenticated="{{ json_encode($authenticated) }}"
    :account="{{ json_encode($account) }}"
    :variables="{{ json_encode($variables) }}"
    :changelog="{{ json_encode($changelog) }}"
  ></api-docs>
@endsection
