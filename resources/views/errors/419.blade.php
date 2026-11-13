@extends('chikara::layouts.panel')

@section('title', '419')

@section('content')
    <h1 class="h3">419</h1>
    <p><a href="{{ route('login') }}">{{ __('chikara::chikara.auth.login') }}</a></p>
@endsection
