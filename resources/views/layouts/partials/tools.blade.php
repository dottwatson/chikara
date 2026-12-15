<label class="visually-hidden" for="chikara-skin-choice">{{ __('chikara::chikara.skin') }}</label>
<select id="chikara-skin-choice" class="chikara-skin-choice" data-chikara-skin>
    @foreach (\Chikara\Support\Skin::choices() as $name)
        <option value="{{ $name }}">{{ ucfirst($name) }}</option>
    @endforeach
</select>
<button type="button" class="btn btn-sm chikara-tool" data-chikara-theme>{{ __('chikara::chikara.theme') }}</button>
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
