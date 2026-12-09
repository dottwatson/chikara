@extends('chikara::layouts.panel')

@section('title', $title)

@section('content')
    @php
        $chikaraFormId = 'chikara-form-'.substr(sha1($form->action.'|'.$form->method), 0, 8);
    @endphp
    <x-chikara::page-heading :title="$title">
        <x-slot:actions>
            @include('chikara::form.actions', ['formId' => $chikaraFormId, 'cancelUrl' => $cancelUrl, 'saveChoices' => array_keys($form->returns)])
        </x-slot:actions>
    </x-chikara::page-heading>
    <x-dynamic-component :component="$form->view" :form="$form" :id="$chikaraFormId" :cancel-url="$cancelUrl" />
@endsection
