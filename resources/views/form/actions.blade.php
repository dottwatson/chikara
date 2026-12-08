<div class="d-flex w-100 flex-wrap justify-content-end align-items-center gap-2">
    @if (! empty($cancelUrl))
        <a class="btn btn-outline-secondary" href="{{ $cancelUrl }}">{{ __('chikara::chikara.cancel') }}</a>
    @endif
    <div class="btn-group" data-chikara-save>
        <button class="btn btn-primary" type="submit" name="after" value="index" @if (! empty($formId)) form="{{ $formId }}" @endif data-chikara-save-submit>{{ __('chikara::chikara.save_back') }}</button>
        <button class="btn btn-primary dropdown-toggle dropdown-toggle-split" type="button" data-bs-toggle="dropdown" data-bs-reference="parent" aria-expanded="false">
            <span class="visually-hidden">{{ __('chikara::chikara.save_choice') }}</span>
        </button>
        <ul class="dropdown-menu dropdown-menu-end">
            <li><button class="dropdown-item active" type="button" data-chikara-save-choice="index" aria-current="true">{{ __('chikara::chikara.save_back') }}</button></li>
            <li><button class="dropdown-item" type="button" data-chikara-save-choice="stay">{{ __('chikara::chikara.save_stay') }}</button></li>
            <li><button class="dropdown-item" type="button" data-chikara-save-choice="create">{{ __('chikara::chikara.save_new') }}</button></li>
        </ul>
        <script>
            (function () {
                var group = document.currentScript.parentElement;
                var saved = 'index';

                try {
                    var stored = localStorage.getItem('chikara-save-after');

                    if (stored === 'index' || stored === 'stay' || stored === 'create') {
                        saved = stored;
                    }
                } catch (error) {}

                var choice = group.querySelector('[data-chikara-save-choice="' + saved + '"]');
                var submit = group.querySelector('[data-chikara-save-submit]');

                if (!choice || !submit) {
                    return;
                }

                submit.value = saved;
                submit.textContent = choice.textContent.trim();
                group.querySelectorAll('[data-chikara-save-choice]').forEach(function (item) {
                    var current = item === choice;
                    item.classList.toggle('active', current);

                    if (current) {
                        item.setAttribute('aria-current', 'true');
                    } else {
                        item.removeAttribute('aria-current');
                    }
                });
            })();
        </script>
    </div>
</div>
