@php
    $field = $attribute->field();
    $name = $attribute->name;
    $errorKey = str_replace(['[', ']'], ['.', ''], $name);
    $fieldId = 'field-'.trim((string) preg_replace('/[^A-Za-z0-9_-]+/', '-', $name), '-');
    $multiple = $field->multiple();
    $allowsEmpty = $field->allowsEmpty();
    $selected = $field->selected($value);
    $choices = $field->choices();
    $defaults = [
        'name' => $field->inputName(),
        'id' => $fieldId,
        'class' => 'form-select'.($errors->has($errorKey) ? ' is-invalid' : ''),
    ];

    if ($multiple) {
        $defaults['multiple'] = true;
    }

    if (! $allowsEmpty) {
        $defaults['required'] = true;
    }

    $options = [];

    foreach ($choices as $key => $label) {
        $options[] = ['value' => (string) $key, 'label' => $label];
    }

    $known = array_column($options, 'value');

    foreach ($selected as $current) {
        if (! in_array($current, $known, true)) {
            $options[] = ['value' => $current, 'label' => $current];
        }
    }
@endphp

<div class="mb-3">
    <label class="form-label" for="{{ $fieldId }}">{{ $field->caption() }}
        @if (! $allowsEmpty)
            <span class="text-danger" data-chikara-required aria-hidden="true">*</span>
        @endif
    </label>
    <select {!! $field->html($defaults) !!}>
        @if ($allowsEmpty && ! $multiple)
            <option value="" @selected($selected === [])>{{ __('chikara::chikara.choose') }}</option>
        @endif
        @foreach ($options as $choice)
            <option value="{{ $choice['value'] }}" @selected(in_array($choice['value'], $selected, true))>{{ $choice['label'] }}</option>
        @endforeach
    </select>
    @error($errorKey)
        <div class="invalid-feedback">{{ $message }}</div>
    @enderror
    @if ($field->hint)
        <div class="form-text">{{ $field->hint }}</div>
    @endif
</div>
