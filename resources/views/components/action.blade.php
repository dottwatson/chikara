@props([
    'label',
    'icon',
    'url',
    'method' => 'GET',
    'header' => false,
    'menu' => false,
    'target' => null,
])

@php
    $icon = \Chikara\Actions\EntityAction::iconName($icon);
    $method = strtoupper($method);
    $class = $header
        ? 'btn btn-primary'
        : ($method === 'DELETE' ? 'btn btn-sm btn-outline-danger' : 'btn btn-sm btn-outline-secondary');
@endphp

@if ($menu)
    @if ($method === 'DELETE')
        <form method="POST" action="{{ $url }}" data-chikara-delete>
            @csrf
            @method('DELETE')
            <button type="submit" class="dropdown-item text-danger">
                <i class="ti ti-{{ $icon }}" aria-hidden="true"></i>
                {{ $label }}
            </button>
        </form>
    @else
        <a class="dropdown-item" href="{{ $url }}" @if ($target) target="{{ $target }}" rel="noopener noreferrer" @endif>
            <i class="ti ti-{{ $icon }}" aria-hidden="true"></i>
            {{ $label }}
        </a>
    @endif
@elseif ($method === 'DELETE')
    <form method="POST" action="{{ $url }}" data-chikara-delete class="d-inline">
        @csrf
        @method('DELETE')
        <button type="submit" class="{{ $class }}">
            <i class="ti ti-{{ $icon }}" aria-hidden="true"></i>
            {{ $label }}
        </button>
    </form>
@else
    <a class="{{ $class }}" href="{{ $url }}" @if ($target) target="{{ $target }}" rel="noopener noreferrer" @endif>
        <i class="ti ti-{{ $icon }}" aria-hidden="true"></i>
        {{ $label }}
    </a>
@endif
