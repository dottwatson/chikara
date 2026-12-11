<?php

namespace Chikara\DataTables\Editors;

use Chikara\DataTables\InlineEditor;
use Illuminate\Database\Eloquent\Model;

/**
 * Inline editor for a date and time.
 *
 * The control is a text input marked for the datetime picker. The value submitted by the picker
 * is Y-m-dTH:i, with a 24-hour clock. An empty string is stored as null.
 */
class DateTimeEditor extends InlineEditor
{
    /**
     * Render the datetime input.
     *
     * @param  mixed  $value  Stored cell value. The table writes it into the input when the editor opens.
     * @return string The input HTML.
     */
    public function render(mixed $value): string
    {
        return view('chikara::inline-editor.datetime', [
            'name' => $this->name,
            'label' => $this->label,
            'value' => $value,
        ])->render();
    }

    /**
     * Return the rules for a datetime.
     *
     * @return list<string> Nullable date.
     */
    public function validate(): array
    {
        return ['nullable', 'date'];
    }

    /**
     * Store the submitted datetime on the column.
     *
     * @param  Model  $model  Row being edited.
     * @param  mixed  $value  Submitted value.
     */
    public function save(Model $model, mixed $value): void
    {
        $this->persist($model, $value);
    }
}
