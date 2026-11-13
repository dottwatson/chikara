@props([
    'name',
    'label',
    'value' => null,
    'required' => false,
])

@php
    $errorKey = str_replace(['[', ']'], ['.', ''], $name);
    $fieldId = 'field-'.trim((string) preg_replace('/[^A-Za-z0-9_-]+/', '-', $name), '-');
    $date = '';

    if ($value instanceof \DateTimeInterface) {
        $date = $value->format('Y-m-d');
    } elseif (is_string($value) && $value !== '') {
        $date = substr($value, 0, 10);
    }
@endphp

<div class="mb-3">
    <label class="form-label" for="{{ $fieldId }}">{{ $label }}</label>
    <input
        type="date"
        name="{{ $name }}"
        id="{{ $fieldId }}"
        value="{{ $date }}"
        class="form-control @error($errorKey) is-invalid @enderror"
        @if ($required) required @endif
        {{ $attributes }}
    >
    @error($errorKey)
        <div class="invalid-feedback">{{ $message }}</div>
    @enderror
</div>
