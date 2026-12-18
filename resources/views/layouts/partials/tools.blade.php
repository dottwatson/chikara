@if (\Chikara\Chikara::aiAllowed())
    <button type="button" class="chikara-tool chikara-ai-open" data-bs-toggle="offcanvas" data-bs-target="#chikara-ai" aria-controls="chikara-ai" aria-label="{{ __('chikara::chikara.assistant.open') }}">
        <i class="ti ti-sparkles" aria-hidden="true"></i>
    </button>
@endif
<label class="visually-hidden" for="chikara-skin-choice">{{ __('chikara::chikara.skin') }}</label>
<select id="chikara-skin-choice" class="chikara-skin-choice" data-chikara-skin>
    @foreach (\Chikara\Support\Skin::choices() as $name)
        <option value="{{ $name }}">{{ ucfirst($name) }}</option>
    @endforeach
</select>
<div class="chikara-theme" role="group" aria-label="{{ __('chikara::chikara.theme') }}">
    <button type="button" class="chikara-tool" data-chikara-theme="light" aria-pressed="false" aria-label="{{ __('chikara::chikara.theme_light') }}">
        <i class="ti ti-sun" aria-hidden="true"></i>
    </button>
    <button type="button" class="chikara-tool" data-chikara-theme="dark" aria-pressed="false" aria-label="{{ __('chikara::chikara.theme_dark') }}">
        <i class="ti ti-moon" aria-hidden="true"></i>
    </button>
    <button type="button" class="chikara-tool" data-chikara-theme="system" aria-pressed="false" aria-label="{{ __('chikara::chikara.theme_system') }}">
        <i class="ti ti-device-desktop" aria-hidden="true"></i>
    </button>
</div>
@php
    $chikaraUserMenuUp = (bool) ($chikaraUserMenuUp ?? false);
    $chikaraUser = auth(\Chikara\Chikara::guardName())->user();
    $chikaraUserName = trim((string) data_get($chikaraUser, 'name', ''));
    $chikaraUserEmail = trim((string) data_get($chikaraUser, 'email', ''));
    $chikaraUserLabel = $chikaraUserName !== '' ? $chikaraUserName : $chikaraUserEmail;
    $chikaraUserParts = preg_split('/\s+/u', $chikaraUserLabel, -1, PREG_SPLIT_NO_EMPTY) ?: [];
    $chikaraUserInitials = '';

    foreach (array_slice($chikaraUserParts, 0, 2) as $chikaraUserPart) {
        $chikaraUserInitials .= mb_strtoupper(mb_substr($chikaraUserPart, 0, 1));
    }
@endphp
<div @class(['dropdown', 'chikara-user', 'dropup' => $chikaraUserMenuUp])>
    <button
        type="button"
        class="chikara-user-toggle"
        data-bs-toggle="dropdown"
        aria-expanded="false"
        aria-label="{{ $chikaraUserLabel !== '' ? $chikaraUserLabel : __('chikara::chikara.user_menu') }}"
        @if ($chikaraUserLabel !== '') title="{{ $chikaraUserLabel }}" @endif
        @if ($chikaraUserMenuUp) data-bs-popper-config='{"strategy":"fixed"}' @endif
    >
        @if ($chikaraUserInitials !== '')
            {{ $chikaraUserInitials }}
        @else
            <i class="ti ti-user" aria-hidden="true"></i>
        @endif
    </button>
    <ul @class(['dropdown-menu', 'chikara-user-menu', 'dropdown-menu-end' => ! $chikaraUserMenuUp])>
        @if ($chikaraUserLabel !== '')
            <li class="chikara-user-identity">
                <div class="chikara-user-name">{{ $chikaraUserLabel }}</div>
                @if ($chikaraUserEmail !== '' && $chikaraUserEmail !== $chikaraUserLabel)
                    <div class="chikara-user-email">{{ $chikaraUserEmail }}</div>
                @endif
            </li>
            <li><hr class="dropdown-divider"></li>
        @endif
        <li>
            <a class="dropdown-item {{ request()->routeIs('chikara.account') ? 'active' : '' }}" href="{{ route('chikara.account') }}">{{ __('chikara::chikara.account') }}</a>
        </li>
        <li><hr class="dropdown-divider"></li>
        <li>
            <form method="POST" action="{{ route('chikara.logout') }}">
                @csrf
                <button class="dropdown-item" type="submit">{{ __('chikara::chikara.logout') }}</button>
            </form>
        </li>
    </ul>
</div>
