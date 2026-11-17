@props([
    'name',
    'label',
    'value' => null,
    'required' => false,
])

@php
    $errorKey = str_replace(['[', ']'], ['.', ''], $name);
    $fieldId = 'field-'.trim((string) preg_replace('/[^A-Za-z0-9_-]+/', '-', $name), '-');
@endphp

<div class="mb-3">
    <label class="form-label" for="{{ $fieldId }}">{{ $label }}
        @if ($required)
            <span class="text-danger" data-chikara-required aria-hidden="true">*</span>
        @endif
    </label>
    <input
        type="text"
        inputmode="decimal"
        name="{{ $name }}"
        id="{{ $fieldId }}"
        value="{{ $value }}"
        class="form-control @error($errorKey) is-invalid @enderror"
        @if ($required) required @endif
        {{ $attributes }}
    >
    @error($errorKey)
        <div class="invalid-feedback">{{ $message }}</div>
    @enderror
</div>
