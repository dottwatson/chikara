@props([
    'actions' => [],
    'start' => false,
])

@if ($actions !== [] || (isset($slot) && ! $slot->isEmpty()))
    <div {{ $attributes->merge(['class' => 'd-flex '.($start ? 'justify-content-start' : 'justify-content-end').' flex-nowrap gap-1']) }}>
        @foreach ($actions as $action)
            {!! $action !!}
        @endforeach
        @isset($slot)
            {{ $slot }}
        @endisset
    </div>
@endif
