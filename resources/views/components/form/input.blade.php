@props([
    'name',
    'label',
    'type' => 'text',
    'value' => null,
    'required' => false,
    'hint' => null,
])

@php
    $errorKey = str_replace(['[', ']'], ['.', ''], $name);
    $fieldId = 'field-'.trim((string) preg_replace('/[^A-Za-z0-9_-]+/', '-', $name), '-');
    $printed = $value;

    if ($type === 'password') {
        $printed = '';
    } elseif ($value instanceof \DateTimeInterface && $type === 'datetime-local') {
        $printed = $value->format('Y-m-d\TH:i');
    } elseif ($type === 'datetime-local' && is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}[ T]\d{2}:\d{2}/', $value) === 1) {
        $printed = substr(str_replace(' ', 'T', $value), 0, 16);
    } elseif ($value instanceof \DateTimeInterface && $type === 'time') {
        $printed = $value->format('H:i');
    } elseif ($value instanceof \DateTimeInterface && $type === 'date') {
        $printed = $value->format('Y-m-d');
    }

    $picker = $type === 'datetime-local';
    $control = $picker ? 'text' : $type;
@endphp

<div class="mb-3">
    <label class="form-label" for="{{ $fieldId }}">{{ $label }}
        @if ($required)
            <span class="text-danger" data-chikara-required aria-hidden="true">*</span>
        @endif
    </label>
    <input
        type="{{ $control }}"
        name="{{ $name }}"
        id="{{ $fieldId }}"
        value="{{ $printed }}"
        class="form-control @error($errorKey) is-invalid @enderror"
        @if ($picker) data-chikara-picker="datetime" autocomplete="off" @endif
        @if ($required) required @endif
        {{ $attributes }}
    >
    @error($errorKey)
        <div class="invalid-feedback">{{ $message }}</div>
    @enderror
    @if ($hint)
        <div class="form-text">{{ $hint }}</div>
    @endif
</div>
