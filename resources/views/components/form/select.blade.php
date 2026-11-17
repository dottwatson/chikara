@props([
    'name',
    'label',
    'value' => null,
    'required' => false,
    'options' => [],
])

@php
    $errorKey = str_replace(['[', ']'], ['.', ''], $name);
    $fieldId = 'field-'.trim((string) preg_replace('/[^A-Za-z0-9_-]+/', '-', $name), '-');
    $current = $value === null ? '' : (string) $value;
@endphp

<div class="mb-3">
    <label class="form-label" for="{{ $fieldId }}">{{ $label }}
        @if ($required)
            <span class="text-danger" data-chikara-required aria-hidden="true">*</span>
        @endif
    </label>
    <select
        name="{{ $name }}"
        id="{{ $fieldId }}"
        class="form-select @error($errorKey) is-invalid @enderror"
        @if ($required) required @endif
        {{ $attributes }}
    >
        @unless (array_key_exists('', $options))
            <option value="" @selected($current === '')>{{ __('chikara::chikara.choose') }}</option>
        @endunless
        @foreach ($options as $optionValue => $optionLabel)
            <option value="{{ $optionValue }}" @selected((string) $optionValue === $current)>{{ $optionLabel }}</option>
        @endforeach
        @if ($current !== '' && ! array_key_exists($current, $options))
            <option value="{{ $current }}" selected>{{ $current }}</option>
        @endif
    </select>
    @error($errorKey)
        <div class="invalid-feedback">{{ $message }}</div>
    @enderror
</div>
