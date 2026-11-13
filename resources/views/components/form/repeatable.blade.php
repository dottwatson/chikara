@props([
    'name',
    'label',
    'fields' => [],
    'value' => null,
])

@php
    $errorKey = str_replace(['[', ']'], ['.', ''], $name);
    $rows = is_array($value) ? $value : [];
    $children = array_values(array_filter(
        $fields,
        fn ($child): bool => $child instanceof \Chikara\Form\Field && \Chikara\Support\Authorizes::can($child->ability),
    ));
    $next = 0;

    foreach (array_keys($rows) as $key) {
        if (is_int($key) || (is_string($key) && ctype_digit($key))) {
            $next = max($next, ((int) $key) + 1);
        }
    }

    $token = '__'.uniqid('row').'__';
@endphp

<div class="mb-3" data-chikara-repeatable data-chikara-next="{{ $next }}" data-chikara-token="{{ $token }}">
    <div class="form-label">{{ $label }}</div>
    <div data-chikara-rows>
        @foreach ($rows as $index => $row)
            @include('chikara::components.form.repeatable-row', [
                'name' => $name,
                'fields' => $children,
                'index' => $index,
                'row' => $row,
            ])
        @endforeach
    </div>
    <template>
        @include('chikara::components.form.repeatable-row', [
            'name' => $name,
            'fields' => $children,
            'index' => $token,
            'row' => [],
        ])
    </template>
    <button class="btn btn-sm btn-outline-primary" type="button" data-chikara-add-row>{{ __('chikara::chikara.add_row') }}</button>
    @error($errorKey)
        <div class="invalid-feedback d-block">{{ $message }}</div>
    @enderror
</div>
