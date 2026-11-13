<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-default-theme="{{ config('chikara.theme', 'light') }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', config('chikara.name')) — {{ config('chikara.name') }}</title>
    @if (file_exists(public_path('build/manifest.json')) || file_exists(public_path('hot')))
        @vite(['vendor/dottwatson/chikara/resources/css/chikara.css', 'vendor/dottwatson/chikara/resources/js/chikara.js'])
    @endif
    <style>{!! \Chikara\Support\Skin::css() !!}</style>
    <script>
        (function () {
            var stored = localStorage.getItem('chikara-theme');
            var theme = stored || document.documentElement.dataset.defaultTheme || 'light';
            document.documentElement.setAttribute('data-bs-theme', theme);
            if (localStorage.getItem('chikara-sidebar-collapsed') === '1') {
                document.documentElement.classList.add('chikara-sidebar-collapsed');
            }
        })();
        window.chikara = { loginUrl: @json(route('login')) };
    </script>
</head>
<body>
    @auth
        @php
            $chikaraTopbar = \Chikara\Chikara::topbarEnabled();
            $chikaraSidebar = \Chikara\Chikara::sidebarEnabled();
        @endphp
        <div class="chikara-shell">
            @if ($chikaraTopbar)
                <header class="chikara-header">
                    @if ($chikaraSidebar)
                        <div class="chikara-brand-bar">
                            @include('chikara::layouts.partials.brand', ['class' => 'chikara-brand-link'])
                        </div>
                    @endif
                    @include('chikara::layouts.partials.topbar')
                </header>
            @endif
            <div class="chikara-frame">
                @if ($chikaraSidebar)
                    <div class="chikara-side">
                        @include('chikara::layouts.partials.sidebar')
                    </div>
                @endif
                <div class="chikara-content">
                    @if ($chikaraSidebar && ! $chikaraTopbar)
                        <div class="chikara-sidebar-toggle d-lg-none">
                            @include('chikara::layouts.partials.sidebar-toggle')
                        </div>
                    @endif
                    @if (! $chikaraTopbar && ! $chikaraSidebar)
                        <div class="chikara-tools-bar" data-bs-theme="dark">
                            @include('chikara::layouts.partials.tools')
                        </div>
                    @endif
                    <main class="{{ $chikaraSidebar ? 'container-fluid' : 'container' }} py-4">
                        @if (session('status'))
                            <div class="alert alert-success">{{ session('status') }}</div>
                        @endif
                        @yield('content')
                    </main>
                </div>
            </div>
        </div>
    @else
        <main class="container py-4">
            @if (session('status'))
                <div class="alert alert-success">{{ session('status') }}</div>
            @endif
            @yield('content')
        </main>
    @endauth
</body>
</html>
