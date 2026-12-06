@php
    $name = $attribute->name;
    $errorKey = str_replace(['[', ']'], ['.', ''], $name);
    $fieldId = 'field-'.trim((string) preg_replace('/[^A-Za-z0-9_-]+/', '-', $name), '-');
    $required = ! $attribute->nullable && ! $attribute->hasDefault;
    $date = '';

    if ($value instanceof \DateTimeInterface) {
        $date = $value->format('Y-m-d');
    } elseif (is_string($value) && $value !== '') {
        $date = substr($value, 0, 10);
    }

    $defaults = [
        'type' => 'text',
        'name' => $name,
        'id' => $fieldId,
        'value' => $date,
        'class' => 'form-control'.($errors->has($errorKey) ? ' is-invalid' : ''),
        'data-chikara-picker' => 'date',
        'autocomplete' => 'off',
    ];

    if ($required) {
        $defaults['required'] = true;
    }
@endphp

<div class="mb-3">
    <label class="{{ $attribute->field()->labelClass('form-label') }}" for="{{ $fieldId }}">{{ $attribute->field()->caption() }}
        @if ($attribute->field()->showsRequired($defaults))
            <span class="text-danger" data-chikara-required aria-hidden="true">*</span>
        @endif
    </label>
    <x-chikara::form.group :field="$attribute->field()">
        <x-slot:control>
            <input {!! $attribute->field()->html($defaults) !!}>
        </x-slot:control>
        <x-slot:error>
            @error($errorKey)
                <div class="invalid-feedback">{{ $message }}</div>
            @enderror
        </x-slot:error>
    </x-chikara::form.group>
    @if ($attribute->field()->hint)
        <div class="form-text">{{ $attribute->field()->hint }}</div>
    @endif
</div>
