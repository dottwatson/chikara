@props([
    'actions' => [],
    'label',
    'header' => false,
    'joined' => false,
    'start' => false,
])

@php
    $toggle = $header
        ? 'btn btn-primary dropdown-toggle'
        : 'btn btn-sm btn-outline-secondary dropdown-toggle';
@endphp

@if ($actions !== [])
    <div @class(['btn-group' => $joined, 'dropdown' => ! $joined]) @if ($joined) role="group" @endif>
        <button type="button" class="{{ $toggle }}" data-bs-toggle="dropdown" aria-expanded="false">
            {{ $label }}
        </button>
        <ul @class(['dropdown-menu', 'dropdown-menu-end' => ! $start])>
            @foreach ($actions as $action)
                @if ($action['center'])
                    <li class="text-center">{!! $action['html'] !!}</li>
                @else
                    <li>{!! $action['html'] !!}</li>
                @endif
            @endforeach
        </ul>
    </div>
@endif
