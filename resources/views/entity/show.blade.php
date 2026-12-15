@extends('chikara::layouts.panel')

@section('title', $title)

@section('content')
    <x-chikara::page-heading :title="$title">
        @if ($editUrl)
            <x-slot:actions>
                <a class="btn btn-primary" href="{{ $editUrl }}">{{ __('chikara::chikara.edit') }}</a>
            </x-slot:actions>
        @endif
    </x-chikara::page-heading>
    <dl class="row col-lg-8">
        @foreach ($fields as $field)
            <dt class="col-sm-4">{{ $field->label }}</dt>
            <dd class="col-sm-8">
                {{ $field->display($model->{$field->name}) }}
            </dd>
        @endforeach
    </dl>
    @foreach ($boards ?? [] as $board)
        @include('chikara::attachments.board', ['board' => $board])
    @endforeach
    <a href="{{ $backUrl }}">{{ __('chikara::chikara.back') }}</a>
@endsection
