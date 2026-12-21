@extends('chikara::layouts.panel')

@section('title', $title)

@section('content')
    <x-chikara::page-heading :title="$title">
        @if (($actions ?? '') !== '')
            <x-slot:actions>
                {!! $actions !!}
            </x-slot:actions>
        @endif
    </x-chikara::page-heading>
    {!! $form !!}
@endsection
