@extends('chikara::layouts.panel')

@section('title', '404')

@section('content')
    <x-chikara::page-heading title="404" />
    <p>{{ __('Not Found') }}</p>
@endsection
