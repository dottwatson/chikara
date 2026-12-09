@php
    $saveChoices = array_values(array_intersect(
        ['index', 'stay', 'create'],
        $saveChoices ?? ['index', 'stay', 'create'],
    ));
    $saveLabels = [
        'index' => __('chikara::chikara.save_back'),
        'stay' => __('chikara::chikara.save_stay'),
        'create' => __('chikara::chikara.save_new'),
    ];
    $defaultChoice = $saveChoices[0] ?? null;
@endphp
<div class="d-flex w-100 flex-wrap justify-content-end align-items-center gap-2">
    @if (! empty($cancelUrl))
        <a class="btn btn-outline-secondary" href="{{ $cancelUrl }}">{{ __('chikara::chikara.cancel') }}</a>
    @endif
    @if ($defaultChoice !== null)
        <div class="btn-group" data-chikara-save>
            <button class="btn btn-primary" type="submit" name="after" value="{{ $defaultChoice }}" @if (! empty($formId)) form="{{ $formId }}" @endif data-chikara-save-submit>{{ $saveLabels[$defaultChoice] }}</button>
            @if (count($saveChoices) > 1)
                <button class="btn btn-primary dropdown-toggle dropdown-toggle-split" type="button" data-bs-toggle="dropdown" data-bs-reference="parent" aria-expanded="false">
                    <span class="visually-hidden">{{ __('chikara::chikara.save_choice') }}</span>
                </button>
                <ul class="dropdown-menu dropdown-menu-end">
                    @foreach ($saveChoices as $choice)
                        <li><button class="dropdown-item{{ $choice === $defaultChoice ? ' active' : '' }}" type="button" data-chikara-save-choice="{{ $choice }}" @if ($choice === $defaultChoice) aria-current="true" @endif>{{ $saveLabels[$choice] }}</button></li>
                    @endforeach
                </ul>
            @endif
            <script>
                (function () {
                    var group = document.currentScript.parentElement;
                    var submit = group.querySelector('[data-chikara-save-submit]');
                    var saved = submit ? submit.value : '';

                    try {
                        var stored = localStorage.getItem('chikara-save-after');

                        if (stored && group.querySelector('[data-chikara-save-choice="' + stored + '"]')) {
                            saved = stored;
                        }
                    } catch (error) {}

                    var choice = group.querySelector('[data-chikara-save-choice="' + saved + '"]');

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
    @endif
</div>
