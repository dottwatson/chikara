<div class="border rounded p-3 mb-2" data-chikara-row>
    @foreach ($fields as $child)
        <x-form.field
            :field="$child"
            :name="$name.'['.$index.']['.$child->name.']'"
            :value="is_array($row) ? ($row[$child->name] ?? null) : null"
        />
    @endforeach
    <button class="btn btn-sm btn-outline-danger" type="button" data-chikara-remove-row>{{ __('chikara::chikara.remove_row') }}</button>
</div>
