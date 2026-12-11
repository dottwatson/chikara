<?php

namespace Chikara\DataTables\Editors;

use Chikara\DataTables\InlineEditor;
use Illuminate\Database\Eloquent\Model;

/**
 * Inline editor for a date.
 *
 * The control is a text input marked for the date picker. The value submitted by the picker is
 * Y-m-d. An empty string is stored as null.
 */
class DateEditor extends InlineEditor
{
    /**
     * Render the date input.
     *
     * @param  mixed  $value  Stored cell value. The table writes it into the input when the editor opens.
     * @return string The input HTML.
     */
    public function render(mixed $value): string
    {
        return view('chikara::inline-editor.date', [
            'name' => $this->name,
            'label' => $this->label,
            'value' => $value,
        ])->render();
    }

    /**
     * Return the rules for a date.
     *
     * @return list<string> Nullable date.
     */
    public function validate(): array
    {
        return ['nullable', 'date'];
    }

    /**
     * Store the submitted date on the column.
     *
     * @param  Model  $model  Row being edited.
     * @param  mixed  $value  Submitted value.
     */
    public function save(Model $model, mixed $value): void
    {
        $this->persist($model, $value);
    }
}
