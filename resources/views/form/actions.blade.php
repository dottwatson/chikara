<div class="d-flex w-100 flex-wrap justify-content-end align-items-center gap-2">
    @if (! empty($cancelUrl))
        <a class="btn btn-outline-secondary" href="{{ $cancelUrl }}">{{ __('chikara::chikara.cancel') }}</a>
    @endif
    @include('chikara::form.save', ['formId' => $formId ?? null, 'saveChoices' => $saveChoices ?? ['index', 'stay', 'create']])
</div>
