@props(['form', 'cancelUrl' => null, 'fragment' => null, 'embed' => null])

@php
    $formId = $attributes->get('id');
@endphp

<form method="POST" action="{{ $form->action }}" novalidate @if ($form->enctype() !== null) enctype="{{ $form->enctype() }}" @endif @if (is_array($fragment)) data-chikara-fragment @endif @if (is_array($fragment) && array_key_exists('refresh', $fragment)) data-chikara-refresh="{{ $fragment['refresh'] }}" @endif {{ $attributes }}>
    @csrf
    @if (is_string($form->attachmentDraft) && $form->attachmentDraft !== '')
        <input type="hidden" name="attachment_draft" value="{{ $form->attachmentDraft }}">
    @endif
    @if (is_string($embed) && $embed !== '')
        <input type="hidden" name="_chikara_embed" value="{{ $embed }}">
    @endif
    @if (is_array($fragment))
        <input type="hidden" name="_chikara_fragment" value="1">
        @if (array_key_exists('refresh', $fragment))
            <input type="hidden" name="_chikara_refresh" value="{{ $fragment['refresh'] }}">
        @endif
    @endif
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
    @include('chikara::form.actions', ['formId' => $formId, 'cancelUrl' => $cancelUrl, 'saveChoices' => array_keys($form->returns)])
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
</form>
