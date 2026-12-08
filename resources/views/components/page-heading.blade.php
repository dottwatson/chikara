@props(['title'])

<div {{ $attributes->class('d-flex flex-wrap justify-content-between align-items-center gap-2 border-bottom pb-3 mb-4') }}>
    <h1 class="h3 mb-0">{{ $title }}</h1>
    @isset($actions)
        <div class="d-flex flex-wrap align-items-center gap-2">
            {{ $actions }}
        </div>
    @endisset
</div>
