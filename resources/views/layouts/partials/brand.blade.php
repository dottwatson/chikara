<a class="{{ $class ?? 'navbar-brand' }} d-flex align-items-center gap-2" href="{{ route('chikara.dashboard') }}">
    @if (config('chikara.logo'))
        <img src="{{ config('chikara.logo') }}" alt="" class="chikara-logo chikara-logo-light">
    @endif
    @if (config('chikara.logo_dark') ?: config('chikara.logo'))
        <img src="{{ config('chikara.logo_dark') ?: config('chikara.logo') }}" alt="" class="chikara-logo chikara-logo-dark">
    @endif
    <span class="chikara-brand-mark" aria-hidden="true">{{ mb_substr((string) config('chikara.name'), 0, 1) }}</span>
    <span class="chikara-brand-name">{{ config('chikara.name') }}</span>
</a>
