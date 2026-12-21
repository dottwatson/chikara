@props([
    'label',
    'icon',
    'url',
    'method' => 'GET',
    'header' => false,
    'menu' => false,
    'outline' => false,
    'target' => null,
])

@php
    $icon = $icon === '' ? '' : \Chikara\Actions\Action::iconName($icon);
    $method = strtoupper($method);
    $class = $menu
        ? ($method === 'DELETE' ? 'dropdown-item text-danger' : 'dropdown-item')
        : ($header
            ? ($outline ? 'btn btn-outline-secondary' : 'btn btn-primary')
            : ($method === 'DELETE' ? 'btn btn-sm btn-outline-danger' : 'btn btn-sm btn-outline-secondary'));
@endphp

@if ($method === 'DELETE')
    <form method="POST" action="{{ $url }}" data-chikara-delete @unless ($menu) class="d-inline" @endunless>
        @csrf
        @method('DELETE')
        <button type="submit" class="{{ $class }}">
            @if ($icon !== '')
                <i class="ti ti-{{ $icon }}" @if ($label !== '') aria-hidden="true" @endif></i>
            @endif
            @if ($label !== '')
                {{ $label }}
            @endif
        </button>
    </form>
@else
    <a class="{{ $class }}" href="{{ $url }}" @if ($target) target="{{ $target }}" rel="noopener noreferrer" @endif>
        @if ($icon !== '')
            <i class="ti ti-{{ $icon }}" @if ($label !== '') aria-hidden="true" @endif></i>
        @endif
        @if ($label !== '')
            {{ $label }}
        @endif
    </a>
@endif
