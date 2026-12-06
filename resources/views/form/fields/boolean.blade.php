@php
    $name = $attribute->name;
    $errorKey = str_replace(['[', ']'], ['.', ''], $name);
    $fieldId = 'field-'.trim((string) preg_replace('/[^A-Za-z0-9_-]+/', '-', $name), '-');
    $checked = \Chikara\Form\Field::isOn($value);
    $defaults = [
        'type' => 'checkbox',
        'class' => 'form-check-input'.($errors->has($errorKey) ? ' is-invalid' : ''),
        'role' => 'switch',
        'name' => $name,
        'id' => $fieldId,
        'value' => '1',
    ];

    if ($checked) {
        $defaults['checked'] = true;
    }
@endphp

<div class="mb-3">
    <div class="form-check form-switch">
        <input type="hidden" name="{{ $name }}" value="0">
        <input {!! $attribute->field()->html($defaults) !!}>
        <label class="{{ $attribute->field()->labelClass('form-check-label') }}" for="{{ $fieldId }}">{{ $attribute->field()->caption() }}</label>
        @error($errorKey)
            <div class="invalid-feedback">{{ $message }}</div>
        @enderror
    </div>
    @if ($attribute->field()->hint)
        <div class="form-text">{{ $attribute->field()->hint }}</div>
    @endif
</div>
