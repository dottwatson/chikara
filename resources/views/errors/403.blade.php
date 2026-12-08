@extends('chikara::layouts.panel')

@section('title', '403')

@section('content')
    <x-chikara::page-heading title="403" />
    <p>{{ __('This action is unauthorized.') }}</p>
@endsection
