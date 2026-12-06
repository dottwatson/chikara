@php
    $field = $attribute->field();
    $name = $attribute->name;
    $errorKey = str_replace(['[', ']'], ['.', ''], $name);
    $fieldId = 'field-'.trim((string) preg_replace('/[^A-Za-z0-9_-]+/', '-', $name), '-');
    $multiple = $field->multiple();
    $allowsEmpty = $field->allowsEmpty();
    $selected = $field->selected($value);
    $choices = $field->choices();
    $inputName = $field->inputName();
    $inputType = $multiple ? 'checkbox' : 'radio';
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
    <div class="{{ $field->labelClass('form-label') }}">{{ $field->caption() }}
        @if (! $allowsEmpty)
            <span class="text-danger" data-chikara-required aria-hidden="true">*</span>
        @endif
    </div>
    <div class="chikara-choices{{ $errors->has($errorKey) ? ' is-invalid' : '' }}" style="--chikara-cols: {{ $field->columns() }}">
        @foreach ($options as $index => $choice)
            @php
                $defaults = [
                    'type' => $inputType,
                    'class' => 'form-check-input'.($errors->has($errorKey) ? ' is-invalid' : ''),
                    'name' => $inputName,
                    'id' => $fieldId.'-'.$index,
                    'value' => $choice['value'],
                ];

                if (in_array($choice['value'], $selected, true)) {
                    $defaults['checked'] = true;
                }
            @endphp
            <div class="form-check">
                <input {!! $field->html($defaults) !!}>
                <label class="form-check-label" for="{{ $fieldId }}-{{ $index }}">{{ $choice['label'] }}</label>
            </div>
        @endforeach
    </div>
    @error($errorKey)
        <div class="invalid-feedback d-block">{{ $message }}</div>
    @enderror
    @if ($field->hint)
        <div class="form-text">{{ $field->hint }}</div>
    @endif
</div>
