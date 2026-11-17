@props([
    'name',
    'label',
    'value' => null,
    'required' => false,
])

@php
    $errorKey = str_replace(['[', ']'], ['.', ''], $name);
    $fieldId = 'field-'.trim((string) preg_replace('/[^A-Za-z0-9_-]+/', '-', $name), '-');
    $checked = \Chikara\Form\Field::isOn($value);
@endphp

<div class="mb-3">
    <div class="form-check form-switch">
        <input type="hidden" name="{{ $name }}" value="0">
        <input
            type="checkbox"
            class="form-check-input @error($errorKey) is-invalid @enderror"
            role="switch"
            name="{{ $name }}"
            id="{{ $fieldId }}"
            value="1"
            @checked($checked)
            {{ $attributes }}
        >
        <label class="form-check-label" for="{{ $fieldId }}">{{ $label }}</label>
        @error($errorKey)
            <div class="invalid-feedback">{{ $message }}</div>
        @enderror
    </div>
</div>
