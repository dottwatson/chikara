@php
    $field = $attribute->field();
    $name = $attribute->name;
    $errorKey = str_replace(['[', ']'], ['.', ''], $name);
    $fieldId = 'field-'.trim((string) preg_replace('/[^A-Za-z0-9_-]+/', '-', $name), '-');
    $multiple = $field->isMultiple();
    $allowsEmpty = $field->allowsEmpty();
    $selected = $field->selectedKeys($value);
    $options = $field->options($value);
    $defaults = [
        'name' => $field->inputName(),
        'id' => $fieldId,
        'class' => 'form-select'.($errors->has($errorKey) ? ' is-invalid' : ''),
        'data-chikara-search' => true,
        'data-chikara-search-url' => (string) ($field->settings['url'] ?? ''),
        'data-placeholder' => __('chikara::chikara.choose'),
    ];

    if ($multiple) {
        $defaults['multiple'] = true;
    }

    if (! $allowsEmpty) {
        $defaults['required'] = true;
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
            <option value="" @selected($selected === [])></option>
        @endif
        @foreach ($options as $choice)
            <option value="{{ $choice['value'] }}" @selected(in_array($choice['value'], $selected, true))>{{ $choice['label'] }}</option>
        @endforeach
    </select>
    @error($errorKey)
        <div class="invalid-feedback d-block">{{ $message }}</div>
    @enderror
    @if ($field->hint)
        <div class="form-text">{{ $field->hint }}</div>
    @endif
</div>
