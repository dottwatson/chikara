<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" @if (\Chikara\Support\Locales::rtl(app()->getLocale())) dir="rtl" @endif data-default-theme="{{ config('chikara.theme', 'light') }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', config('chikara.name')) — {{ config('chikara.name') }}</title>
    <script{!! app()->bound('csp-nonce') && is_string($_chikaraNonce = app('csp-nonce')) && $_chikaraNonce !== '' ? ' nonce="'.e($_chikaraNonce).'"' : '' !!}>
        (function () {
            var map = @json(\Chikara\Support\Skin::stylesheets());
            var fallback = @json((string) config('chikara.skin', 'neutral'));
            var first = true;

            function cssUrl(href) {
                return String(href).replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/</g, '&lt;');
            }

            function setLink(slot, href) {
                var id = 'chikara-skin-' + slot;
                var node = document.getElementById(id);
                if (!href) {
                    if (node) node.remove();
                    return;
                }
                if (!node) {
                    node = document.createElement('link');
                    node.id = id;
                    node.rel = 'stylesheet';
                    var marker = document.getElementById('chikara-php-skin');
                    if (marker) marker.before(node);
                    else document.head.appendChild(node);
                }
                if (node.getAttribute('href') !== href) node.setAttribute('href', href);
            }

            window.chikaraApplySkin = function (name) {
                if (!map[name]) name = map[fallback] ? fallback : 'neutral';
                var skin = map[name];
                if (!skin) return;
                if (first) {
                    first = false;
                    if (skin.base) document.write('<link id="chikara-skin-base" rel="stylesheet" href="' + cssUrl(skin.base) + '">');
                    if (skin.extra) document.write('<link id="chikara-skin-extra" rel="stylesheet" href="' + cssUrl(skin.extra) + '">');
                } else {
                    setLink('base', skin.base);
                    setLink('extra', skin.extra);
                }
                window.chikaraSkinPhp = !!skin.php;
                var marker = document.getElementById('chikara-php-skin');
                if (marker) marker.disabled = !skin.php;
                document.documentElement.dataset.chikaraSkin = name;
            };

            var storedSkin = localStorage.getItem('chikara-skin');
            window.chikaraApplySkin(storedSkin && map[storedSkin] ? storedSkin : fallback);

            var themeMedia = window.matchMedia('(prefers-color-scheme: dark)');

            function chikaraThemePreference() {
                var saved = localStorage.getItem('chikara-theme');
                if (saved === 'light' || saved === 'dark' || saved === 'system') {
                    return saved;
                }
                var configured = document.documentElement.dataset.defaultTheme || 'light';
                if (configured === 'light' || configured === 'dark' || configured === 'system') {
                    return configured;
                }
                return 'system';
            }

            function chikaraApplyStoredTheme() {
                var mode = chikaraThemePreference();
                var resolved = mode === 'light' || mode === 'dark' ? mode : (themeMedia.matches ? 'dark' : 'light');
                document.documentElement.setAttribute('data-bs-theme', resolved);
            }

            chikaraApplyStoredTheme();
            themeMedia.addEventListener('change', function () {
                if (chikaraThemePreference() === 'system') {
                    document.documentElement.setAttribute('data-bs-theme', themeMedia.matches ? 'dark' : 'light');
                }
            });
            if (localStorage.getItem('chikara-sidebar-collapsed') === '1') {
                document.documentElement.classList.add('chikara-sidebar-collapsed');
            }
        })();
        window.chikara = { loginUrl: @json(route('chikara.login')) };
    </script>
    <style id="chikara-php-skin">{!! \Chikara\Support\Skin::css() !!}</style>
    <script{!! isset($_chikaraNonce) && is_string($_chikaraNonce) && $_chikaraNonce !== '' ? ' nonce="'.e($_chikaraNonce).'"' : '' !!}>
        if (!window.chikaraSkinPhp) {
            var chikaraPhpSkin = document.getElementById('chikara-php-skin');
            if (chikaraPhpSkin) chikaraPhpSkin.disabled = true;
        }
    </script>
    {!! \Chikara\Support\Assets::render([\Chikara\Support\Assets::PANEL_STYLE, \Chikara\Support\Assets::PANEL_SCRIPT]) !!}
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
        @if (\Chikara\Chikara::aiAllowed())
            @include('chikara::layouts.partials.assistant')
        @endif
    @else
        <main class="container py-4">
            @if (session('status'))
                <div class="alert alert-success">{{ session('status') }}</div>
            @endif
            @yield('content')
        </main>
    @endauth
    @stack('scripts')
</body>
</html>
