@props([
    'actions' => [],
])

@if ($actions !== [])
    <div class="btn-group" role="group">
        @foreach ($actions as $action)
            {!! $action !!}
        @endforeach
    </div>
@endif
