@props(['field'])

@php
    $prefix = $field->prefixMarkup();
    $suffix = $field->suffixMarkup();
@endphp

@if ($prefix === null && $suffix === null)
    {{ $control }}
    @isset($error)
        {{ $error }}
    @endisset
@else
    <div class="{{ $field->groupClass('input-group has-validation') }}">
        @if ($prefix !== null)
            <span class="input-group-text">{!! $prefix !!}</span>
        @endif
        {{ $control }}
        @if ($suffix !== null)
            <span class="input-group-text">{!! $suffix !!}</span>
        @endif
        @isset($error)
            {{ $error }}
        @endisset
    </div>
@endif
