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
        })();
        window.chikara = { loginUrl: @json(route('login')) };
    </script>
</head>
<body>
    @auth
        <nav class="navbar navbar-expand-lg chikara-navbar">
            <div class="container-fluid">
                <a class="navbar-brand d-flex align-items-center gap-2" href="{{ route('dashboard') }}">
                    @if (config('chikara.logo'))
                        <img src="{{ config('chikara.logo') }}" alt="" class="chikara-logo chikara-logo-light">
                    @endif
                    @if (config('chikara.logo_dark') ?: config('chikara.logo'))
                        <img src="{{ config('chikara.logo_dark') ?: config('chikara.logo') }}" alt="" class="chikara-logo chikara-logo-dark">
                    @endif
                    <span>{{ config('chikara.name') }}</span>
                </a>
                <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#chikara-nav" aria-controls="chikara-nav" aria-expanded="false">
                    <span class="navbar-toggler-icon"></span>
                </button>
                <div class="collapse navbar-collapse" id="chikara-nav">
                    <ul class="navbar-nav me-auto">
                        @foreach (\Chikara\Chikara::menuItems() as $item)
                            @if ($item->visible())
                                @if ($item->children !== [])
                                    <li class="nav-item dropdown">
                                        <a class="nav-link dropdown-toggle" href="#" role="button" data-bs-toggle="dropdown">{{ $item->label }}</a>
                                        <ul class="dropdown-menu">
                                            @foreach ($item->children as $child)
                                                @if ($child->visible())
                                                    <li><a class="dropdown-item" href="{{ $child->url() }}">{{ $child->label }}</a></li>
                                                @endif
                                            @endforeach
                                        </ul>
                                    </li>
                                @else
                                    <li class="nav-item">
                                        <a class="nav-link" href="{{ $item->url() }}">{{ $item->label }}</a>
                                    </li>
                                @endif
                            @endif
                        @endforeach
                    </ul>
                    <div class="d-flex align-items-center gap-2">
                        <button type="button" class="btn btn-sm btn-outline-light" data-chikara-theme>{{ __('chikara::chikara.theme') }}</button>
                        <a class="btn btn-sm btn-outline-light" href="{{ route('chikara.account') }}">{{ __('chikara::chikara.account') }}</a>
                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <button class="btn btn-sm btn-outline-light" type="submit">{{ __('chikara::chikara.logout') }}</button>
                        </form>
                    </div>
                </div>
            </div>
        </nav>
    @endauth

    <main class="container py-4">
        @if (session('status'))
            <div class="alert alert-success">{{ session('status') }}</div>
        @endif
        @yield('content')
    </main>
</body>
</html>
