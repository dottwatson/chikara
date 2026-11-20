@props([
    'label',
    'actions' => [],
    'header' => false,
])

{{-- La lista ha scrollX: Popper fixed evita che il menu venga tagliato. --}}
@if ($actions !== [])
    <div {{ $attributes->merge(['class' => 'dropdown']) }}>
        <button
            type="button"
            class="{{ $header ? 'btn btn-primary' : 'btn btn-sm btn-outline-secondary' }} dropdown-toggle"
            data-bs-toggle="dropdown"
            data-bs-popper-config='{"strategy":"fixed"}'
            aria-expanded="false"
        >
            <i class="ti ti-dots-vertical" aria-hidden="true"></i>
            {{ $label }}
        </button>
        <div class="dropdown-menu dropdown-menu-end">
            @foreach ($actions as $action)
                {!! $action !!}
            @endforeach
        </div>
    </div>
@endif
