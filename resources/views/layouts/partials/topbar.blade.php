<nav class="navbar navbar-expand-lg chikara-navbar chikara-topbar">
    <div class="container-fluid">
        @if ($chikaraSidebar)
            <div class="d-lg-none">
                @include('chikara::layouts.partials.brand')
            </div>
            @include('chikara::layouts.partials.sidebar-toggle')
        @else
            @include('chikara::layouts.partials.brand')
        @endif
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#chikara-nav" aria-controls="chikara-nav" aria-expanded="false">
            <span class="navbar-toggler-icon"></span>
        </button>
        <div class="collapse navbar-collapse" id="chikara-nav">
            <ul class="navbar-nav me-auto">
                @foreach (\Chikara\Menu\MenuItem::present(\Chikara\Chikara::topbarItems()) as $item)
                    @if ($item->isDivider())
                        <li class="nav-item chikara-topbar-divider" role="presentation">
                            @include('chikara::layouts.partials.menu-divider', ['item' => $item, 'dropdown' => false])
                        </li>
                    @elseif ($item->children !== [])
                        <li class="nav-item dropdown">
                            <a class="nav-link dropdown-toggle d-flex align-items-center gap-2 {{ $item->branchCurrent() ? 'active' : '' }}" href="#" role="button" data-bs-toggle="dropdown">
                                @if ($icon = $item->iconClass())
                                    <i class="{{ $icon }} chikara-nav-icon" aria-hidden="true"></i>
                                @endif
                                {{ $item->label }}
                            </a>
                            <ul class="dropdown-menu">
                                @foreach (\Chikara\Menu\MenuItem::present($item->children) as $child)
                                    <li @if ($child->isDivider()) role="presentation" @endif>
                                        @if ($child->isDivider())
                                            @include('chikara::layouts.partials.menu-divider', ['item' => $child, 'dropdown' => true])
                                        @else
                                            <a class="dropdown-item d-flex align-items-center gap-2 {{ $child->current() ? 'active' : '' }}" href="{{ $child->url() }}" @if ($child->current()) aria-current="page" @endif>
                                                @if ($icon = $child->iconClass())
                                                    <i class="{{ $icon }} chikara-nav-icon" aria-hidden="true"></i>
                                                @endif
                                                {{ $child->label }}
                                            </a>
                                        @endif
                                    </li>
                                @endforeach
                            </ul>
                        </li>
                    @else
                        <li class="nav-item">
                            <a class="nav-link d-flex align-items-center gap-2 {{ $item->current() ? 'active' : '' }}" href="{{ $item->url() }}" @if ($item->current()) aria-current="page" @endif>
                                @if ($icon = $item->iconClass())
                                    <i class="{{ $icon }} chikara-nav-icon" aria-hidden="true"></i>
                                @endif
                                {{ $item->label }}
                            </a>
                        </li>
                    @endif
                @endforeach
            </ul>
            <div class="d-flex align-items-center gap-2">
                @include('chikara::layouts.partials.tools')
            </div>
        </div>
    </div>
</nav>
