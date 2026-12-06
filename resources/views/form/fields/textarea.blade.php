@php
    $name = $attribute->name;
    $errorKey = str_replace(['[', ']'], ['.', ''], $name);
    $fieldId = 'field-'.trim((string) preg_replace('/[^A-Za-z0-9_-]+/', '-', $name), '-');
    $required = ! $attribute->nullable && ! $attribute->hasDefault;
    $printed = $value === null ? '' : (string) $value;
    $rows = $attribute->field()->settings['rows'] ?? 3;
    $defaults = [
        'name' => $name,
        'id' => $fieldId,
        'class' => 'form-control'.($errors->has($errorKey) ? ' is-invalid' : ''),
        'rows' => is_numeric($rows) && (int) $rows > 0 ? (string) (int) $rows : '3',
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
            <textarea {!! $attribute->field()->html($defaults) !!}>{{ $printed }}</textarea>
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
