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
        'data-chikara-search' => true,
        'data-placeholder' => __('chikara::chikara.choose'),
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
    <label class="{{ $field->labelClass('form-label') }}" for="{{ $fieldId }}">{{ $field->caption() }}
        @if (! $allowsEmpty)
            <span class="text-danger" data-chikara-required aria-hidden="true">*</span>
        @endif
    </label>
    <x-chikara::form.group :field="$field">
        <x-slot:control>
            <select {!! $field->html($defaults) !!}>
                @if ($allowsEmpty && ! $multiple)
                    <option value="" @selected($selected === [])></option>
                @endif
                @foreach ($options as $choice)
                    <option value="{{ $choice['value'] }}" @selected(in_array($choice['value'], $selected, true))>{{ $choice['label'] }}</option>
                @endforeach
            </select>
        </x-slot:control>
        <x-slot:error>
            @error($errorKey)
                <div class="invalid-feedback d-block">{{ $message }}</div>
            @enderror
        </x-slot:error>
    </x-chikara::form.group>
    @if ($field->hint)
        <div class="form-text">{{ $field->hint }}</div>
    @endif
</div>
