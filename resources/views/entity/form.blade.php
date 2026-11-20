@extends('chikara::layouts.panel')

@section('title', $title)

@section('content')
    <h1 class="h3 mb-3">{{ $title }}</h1>
    @php($formLayout = $layout ?? null)
    <form method="POST" action="{{ $action }}"@if ($formLayout === null) class="col-lg-7"@endif>
        @csrf
        @foreach (($returns ?? []) as $choice => $url)
            <input type="hidden" name="return_{{ $choice }}" value="{{ $url }}">
        @endforeach
        @if ($method !== 'POST')
            @method($method)
        @endif
        @if ($formLayout === null)
            @foreach ($fields as $field)
                <x-form.field :field="$field" :value="old($field->name, $model?->{$field->name})" />
            @endforeach
        @else
            @foreach ($formLayout as $row)
                <div class="row">
                    @foreach ($row as $column)
                        <div class="col-12 col-lg">
                            @foreach ($column as $group)
                                @if (count($group) > 1)
                                    <div class="row">
                                        @foreach ($group as $field)
                                            <div class="col-12 col-lg">
                                                <x-form.field :field="$field" :value="old($field->name, $model?->{$field->name})" />
                                            </div>
                                        @endforeach
                                    </div>
                                @else
                                    @foreach ($group as $field)
                                        <x-form.field :field="$field" :value="old($field->name, $model?->{$field->name})" />
                                    @endforeach
                                @endif
                            @endforeach
                        </div>
                    @endforeach
                </div>
            @endforeach
        @endif
        <div class="d-flex flex-wrap gap-2">
            <div class="btn-group" data-chikara-save>
                <button class="btn btn-primary" type="submit" name="after" value="index" data-chikara-save-submit>{{ __('chikara::chikara.save_back') }}</button>
                <button class="btn btn-primary dropdown-toggle dropdown-toggle-split" type="button" data-bs-toggle="dropdown" data-bs-reference="parent" aria-expanded="false">
                    <span class="visually-hidden">{{ __('chikara::chikara.save_choice') }}</span>
                </button>
                <ul class="dropdown-menu">
                    <li><button class="dropdown-item active" type="button" data-chikara-save-choice="index" aria-current="true">{{ __('chikara::chikara.save_back') }}</button></li>
                    <li><button class="dropdown-item" type="button" data-chikara-save-choice="stay">{{ __('chikara::chikara.save_stay') }}</button></li>
                    <li><button class="dropdown-item" type="button" data-chikara-save-choice="create">{{ __('chikara::chikara.save_new') }}</button></li>
                </ul>
                <script>
                    (function () {
                        var group = document.currentScript.parentElement;
                        var saved = 'index';

                        try {
                            var stored = localStorage.getItem('chikara-save-after');

                            if (stored === 'index' || stored === 'stay' || stored === 'create') {
                                saved = stored;
                            }
                        } catch (error) {}

                        var choice = group.querySelector('[data-chikara-save-choice="' + saved + '"]');
                        var submit = group.querySelector('[data-chikara-save-submit]');

                        if (!choice || !submit) {
                            return;
                        }

                        submit.value = saved;
                        submit.textContent = choice.textContent.trim();
                        group.querySelectorAll('[data-chikara-save-choice]').forEach(function (item) {
                            var current = item === choice;
                            item.classList.toggle('active', current);

                            if (current) {
                                item.setAttribute('aria-current', 'true');
                            } else {
                                item.removeAttribute('aria-current');
                            }
                        });
                    })();
                </script>
            </div>
            <a class="btn btn-link" href="{{ $cancelUrl }}">{{ __('chikara::chikara.back') }}</a>
            <script>
                (function () {
                    var form = document.currentScript.closest('form');

                    if (!form) {
                        return;
                    }

                    form.addEventListener('submit', function (event) {
                        if (!form.checkValidity()) {
                            event.preventDefault();
                            form.reportValidity();
                        }
                    });
                })();
            </script>
        </div>
    </form>
@endsection
