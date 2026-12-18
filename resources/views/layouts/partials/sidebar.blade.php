<aside id="chikara-sidebar" class="chikara-sidebar offcanvas-lg offcanvas-start" tabindex="-1" aria-label="{{ config('chikara.name') }}">
    <div class="offcanvas-header">
        <span class="offcanvas-title">{{ config('chikara.name') }}</span>
        <button type="button" class="btn-close" data-bs-dismiss="offcanvas" data-bs-target="#chikara-sidebar" aria-label="{{ __('chikara::chikara.close') }}"></button>
    </div>
    <div class="offcanvas-body">
        <button
            type="button"
            class="chikara-sidebar-collapse d-none d-lg-inline-flex"
            data-chikara-sidebar
            data-label-expanded="{{ __('chikara::chikara.collapse_sidebar') }}"
            data-label-collapsed="{{ __('chikara::chikara.expand_sidebar') }}"
            aria-pressed="false"
            aria-label="{{ __('chikara::chikara.collapse_sidebar') }}"
        >
            <i class="ti ti-chevrons-left" aria-hidden="true"></i>
        </button>
        @unless ($chikaraTopbar)
            <div class="chikara-sidebar-brand d-none d-lg-block">
                @include('chikara::layouts.partials.brand', ['class' => 'chikara-sidebar-brand-link'])
            </div>
        @endunless
        <ul class="chikara-sidebar-menu">
            @foreach (\Chikara\Menu\MenuItem::present(\Chikara\Chikara::sidebarItems()) as $item)
                @if ($item->isDivider())
                    <li class="chikara-sidebar-divider" role="presentation">
                        @include('chikara::layouts.partials.menu-divider', ['item' => $item, 'dropdown' => false])
                    </li>
                @else
                    <li class="chikara-sidebar-item">
                        @if ($item->children !== [])
                            <button
                                class="chikara-sidebar-link {{ $item->branchCurrent() ? 'active' : '' }}"
                                type="button"
                                data-bs-toggle="collapse"
                                data-bs-target="#chikara-side-{{ $loop->index }}"
                                aria-expanded="{{ $item->branchCurrent() ? 'true' : 'false' }}"
                                aria-controls="chikara-side-{{ $loop->index }}"
                            >
                                <span class="chikara-nav-icon" aria-hidden="true">
                                    @if ($icon = $item->iconClass())
                                        <i class="{{ $icon }}"></i>
                                    @else
                                        <span class="chikara-sidebar-fallback">{{ mb_substr($item->label, 0, 1) }}</span>
                                    @endif
                                </span>
                                <span class="chikara-sidebar-label">{{ $item->label }}</span>
                                <i class="ti ti-chevron-down chikara-sidebar-caret" aria-hidden="true"></i>
                            </button>
                            <ul class="chikara-sidebar-children collapse {{ $item->branchCurrent() ? 'show' : '' }}" id="chikara-side-{{ $loop->index }}">
                                @foreach (\Chikara\Menu\MenuItem::present($item->children) as $child)
                                    <li @class(['chikara-sidebar-divider' => $child->isDivider()]) @if ($child->isDivider()) role="presentation" @endif>
                                        @if ($child->isDivider())
                                            @include('chikara::layouts.partials.menu-divider', ['item' => $child, 'dropdown' => false])
                                        @else
                                            <a class="chikara-sidebar-link {{ $child->current() ? 'active' : '' }}" href="{{ $child->url() }}" @if ($child->current()) aria-current="page" @endif>
                                                <span class="chikara-nav-icon" aria-hidden="true">
                                                    @if ($icon = $child->iconClass())
                                                        <i class="{{ $icon }}"></i>
                                                    @endif
                                                </span>
                                                <span class="chikara-sidebar-label">{{ $child->label }}</span>
                                            </a>
                                        @endif
                                    </li>
                                @endforeach
                            </ul>
                        @else
                            <a class="chikara-sidebar-link {{ $item->current() ? 'active' : '' }}" href="{{ $item->url() }}" @if ($item->current()) aria-current="page" @endif>
                                <span class="chikara-nav-icon" aria-hidden="true">
                                    @if ($icon = $item->iconClass())
                                        <i class="{{ $icon }}"></i>
                                    @else
                                        <span class="chikara-sidebar-fallback">{{ mb_substr($item->label, 0, 1) }}</span>
                                    @endif
                                </span>
                                <span class="chikara-sidebar-label">{{ $item->label }}</span>
                            </a>
                        @endif
                        <div class="chikara-sidebar-flyout">
                            @if ($item->children === [])
                                <a class="chikara-sidebar-link" href="{{ $item->url() }}">{{ $item->label }}</a>
                            @else
                                <div class="chikara-sidebar-flyout-title">{{ $item->label }}</div>
                                <ul class="chikara-sidebar-children">
                                    @foreach (\Chikara\Menu\MenuItem::present($item->children) as $child)
                                        <li @class(['chikara-sidebar-divider' => $child->isDivider()]) @if ($child->isDivider()) role="presentation" @endif>
                                            @if ($child->isDivider())
                                                @include('chikara::layouts.partials.menu-divider', ['item' => $child, 'dropdown' => false])
                                            @else
                                                <a class="chikara-sidebar-link {{ $child->current() ? 'active' : '' }}" href="{{ $child->url() }}" @if ($child->current()) aria-current="page" @endif>
                                                    @if ($icon = $child->iconClass())
                                                        <i class="{{ $icon }} chikara-nav-icon" aria-hidden="true"></i>
                                                    @endif
                                                    <span>{{ $child->label }}</span>
                                                </a>
                                            @endif
                                        </li>
                                    @endforeach
                                </ul>
                            @endif
                        </div>
                    </li>
                @endif
            @endforeach
        </ul>
        @unless ($chikaraTopbar)
            <div class="chikara-sidebar-tools">
                @include('chikara::layouts.partials.tools', ['chikaraUserMenuUp' => true])
            </div>
        @endunless
    </div>
</aside>
