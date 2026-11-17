@props([
    'field',
    'value' => null,
    'name' => null,
])

@php
    $name = $name ?: $field->name;
@endphp

@if ($field->component() === 'form.select')
    <x-form.select
        :name="$name"
        :label="$field->label"
        :value="$value"
        :required="$field->required"
        :options="$field->options"
    />
@elseif ($field->component() === 'form.date')
    <x-form.date
        :name="$name"
        :label="$field->label"
        :value="$value"
        :required="$field->required"
    />
@elseif ($field->component() === 'form.money')
    <x-form.money
        :name="$name"
        :label="$field->label"
        :value="$value"
        :required="$field->required"
    />
@elseif ($field->component() === 'form.switch')
    <x-form.switch
        :name="$name"
        :label="$field->label"
        :value="$value"
        :required="$field->required"
    />
@elseif ($field->component() === 'form.repeatable')
    <x-form.repeatable
        :name="$name"
        :label="$field->label"
        :fields="$field->fields"
        :value="$value"
    />
@else
    <x-form.input
        :name="$name"
        :label="$field->label"
        :type="$field->type"
        :value="$value"
        :required="$field->required"
    />
@endif
