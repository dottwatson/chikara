@extends('chikara::layouts.panel')

@section('title', '419')

@section('content')
    <x-chikara::page-heading title="419" />
    <p><a href="{{ route('chikara.login') }}">{{ __('chikara::chikara.auth.login') }}</a></p>
@endsection
