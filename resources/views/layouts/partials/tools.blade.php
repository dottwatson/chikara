<button type="button" class="btn btn-sm btn-outline-light" data-chikara-theme>{{ __('chikara::chikara.theme') }}</button>
<a class="btn btn-sm btn-outline-light" href="{{ route('chikara.account') }}">{{ __('chikara::chikara.account') }}</a>
<form method="POST" action="{{ route('logout') }}">
    @csrf
    <button class="btn btn-sm btn-outline-light" type="submit">{{ __('chikara::chikara.logout') }}</button>
</form>
