<form method="POST" action="{{ $action }}" data-chikara-fragment @if (array_key_exists('refresh', $fragment)) data-chikara-refresh="{{ $fragment['refresh'] }}" @endif>
    @csrf
    @method('DELETE')
    <input type="hidden" name="_chikara_fragment" value="1">
    @if (is_string($embed ?? null) && $embed !== '')
        <input type="hidden" name="_chikara_embed" value="{{ $embed }}">
    @endif
    @if (array_key_exists('refresh', $fragment))
        <input type="hidden" name="_chikara_refresh" value="{{ $fragment['refresh'] }}">
    @endif
    <p>{{ __('chikara::chikara.delete_confirm') }}</p>
    <button class="btn btn-danger" type="submit">{{ __('chikara::chikara.delete') }}</button>
</form>
