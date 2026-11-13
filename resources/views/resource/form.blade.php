@extends('chikara::layouts.panel')

@section('title', $title)

@section('content')
    <h1 class="h3 mb-3">{{ $title }}</h1>
    <form method="POST" action="{{ $action }}" class="col-lg-7">
        @csrf
        @if ($method !== 'POST')
            @method($method)
        @endif
        @foreach ($fields as $field)
            <x-form.field :field="$field" :value="old($field->name, $model?->{$field->name})" />
        @endforeach
        <div class="d-flex flex-wrap gap-2">
            <button class="btn btn-primary" type="submit" name="after" value="index">{{ __('chikara::chikara.save_back') }}</button>
            <button class="btn btn-outline-primary" type="submit" name="after" value="stay">{{ __('chikara::chikara.save_stay') }}</button>
            <button class="btn btn-outline-primary" type="submit" name="after" value="create">{{ __('chikara::chikara.save_new') }}</button>
            <a class="btn btn-link" href="{{ $cancelUrl }}">{{ __('chikara::chikara.back') }}</a>
        </div>
    </form>
@endsection
