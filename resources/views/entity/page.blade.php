@extends('chikara::layouts.panel')

@section('title', $title)

@section('content')
    <h1 class="h3 mb-3">{{ $title }}</h1>
    <x-dynamic-component :component="$form->view" :form="$form" />
    <a class="btn btn-link" href="{{ $cancelUrl }}">{{ __('chikara::chikara.back') }}</a>
@endsection
