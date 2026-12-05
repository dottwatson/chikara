@props(['form'])

<form method="POST" action="{{ $form->action }}" novalidate @if ($form->enctype() !== null) enctype="{{ $form->enctype() }}" @endif {{ $attributes->class($form->layout === null ? 'col-lg-7' : '') }}>
    @csrf
    @foreach ($form->returns as $choice => $url)
        <input type="hidden" name="return_{{ $choice }}" value="{{ $url }}">
    @endforeach
    @if ($form->method !== 'POST')
        @method($form->method)
    @endif
    @php
        $chikaraTabs = (object) [
            'n' => 0,
            'prefix' => 'chikara-'.substr(sha1($form->action.'|'.$form->method), 0, 8),
        ];
    @endphp
    @include('chikara::components.form.node', [
        'node' => $form->tree(),
        'form' => $form,
        'chikaraTabs' => $chikaraTabs,
    ])
    <div class="d-flex flex-wrap gap-2">
        <div class="btn-group" data-chikara-save>
            <button class="btn btn-primary" type="submit" name="after" value="index" data-chikara-save-submit>{{ __('chikara::chikara.save_back') }}</button>
            <button class="btn btn-primary dropdown-toggle dropdown-toggle-split" type="button" data-bs-toggle="dropdown" data-bs-reference="parent" aria-expanded="false">
                <span class="visually-hidden">{{ __('chikara::chikara.save_choice') }}</span>
            </button>
            <ul class="dropdown-menu">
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
        <script>
            (function () {
                var form = document.currentScript.closest('form');

                if (!form) {
                    return;
                }

                form.addEventListener('submit', function (event) {
                    if (form.checkValidity()) {
                        return;
                    }

                    event.preventDefault();

                    var invalid = form.querySelector(':invalid');
                    var panes = [];
                    var pane = invalid ? invalid.closest('.tab-pane') : null;

                    while (pane && form.contains(pane)) {
                        panes.push(pane);
                        pane = pane.parentElement ? pane.parentElement.closest('.tab-pane') : null;
                    }

                    for (var index = panes.length - 1; index >= 0; index -= 1) {
                        openPane(panes[index]);
                    }

                    form.reportValidity();
                });

                function openPane(pane) {
                    var target = '#' + pane.id;
                    var button = null;

                    form.querySelectorAll('[data-bs-toggle="tab"]').forEach(function (item) {
                        if (item.getAttribute('data-bs-target') === target) {
                            button = item;
                        }
                    });

                    if (button && window.chikaraTab) {
                        window.chikaraTab.getOrCreateInstance(button).show();

                        return;
                    }

                    var content = pane.parentElement;

                    if (content) {
                        Array.prototype.forEach.call(content.children, function (sibling) {
                            if (sibling.classList.contains('tab-pane')) {
                                sibling.classList.remove('show', 'active');
                            }
                        });
                    }

                    pane.classList.add('show', 'active');

                    if (!button) {
                        return;
                    }

                    var list = button.closest('.nav-tabs');

                    if (!list) {
                        return;
                    }

                    list.querySelectorAll('[data-bs-toggle="tab"]').forEach(function (item) {
                        var current = item === button;
                        item.classList.toggle('active', current);
                        item.setAttribute('aria-selected', current ? 'true' : 'false');

                        if (current) {
                            item.removeAttribute('tabindex');
                        } else {
                            item.setAttribute('tabindex', '-1');
                        }
                    });
                }

                form.addEventListener('click', function (event) {
                    var source = event.target;
                    var button = source && source.closest ? source.closest('[data-bs-toggle="tab"]') : null;

                    if (!button || !form.contains(button) || window.chikaraTab) {
                        return;
                    }

                    var selector = button.getAttribute('data-bs-target');
                    var target = selector ? form.querySelector(selector) : null;

                    if (!target) {
                        return;
                    }

                    event.preventDefault();
                    openPane(target);
                });
            })();
        </script>
    </div>
</form>
