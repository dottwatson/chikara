@extends('chikara::layouts.panel')

@section('title', __('chikara::chikara.dashboard'))

@section('content')
    <x-chikara::page-heading :title="config('chikara.name')" />
@endsection
