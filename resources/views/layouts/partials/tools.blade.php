<label class="visually-hidden" for="chikara-skin-choice">{{ __('chikara::chikara.skin') }}</label>
<select id="chikara-skin-choice" class="chikara-skin-choice" data-chikara-skin>
    @foreach (\Chikara\Support\Skin::choices() as $name)
        <option value="{{ $name }}">{{ ucfirst($name) }}</option>
    @endforeach
</select>
<button type="button" class="btn btn-sm chikara-tool" data-chikara-theme>{{ __('chikara::chikara.theme') }}</button>
<a class="btn btn-sm chikara-tool" href="{{ route('chikara.account') }}">{{ __('chikara::chikara.account') }}</a>
<form method="POST" action="{{ route('chikara.logout') }}">
    @csrf
    <button class="btn btn-sm chikara-tool" type="submit">{{ __('chikara::chikara.logout') }}</button>
</form>
