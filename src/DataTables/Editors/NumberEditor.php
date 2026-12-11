<?php

namespace Chikara\DataTables\Editors;

use Chikara\DataTables\InlineEditor;
use Illuminate\Database\Eloquent\Model;

/**
 * Inline editor for an integer, and for float and double columns.
 *
 * The control is a number input. Decimal columns use DecimalEditor instead. An empty string is
 * stored as null.
 */
class NumberEditor extends InlineEditor
{
    /**
     * Render the number input.
     *
     * @param  mixed  $value  Stored cell value. The table writes it into the input when the editor opens.
     * @return string The input HTML.
     */
    public function render(mixed $value): string
    {
        return view('chikara::inline-editor.number', [
            'name' => $this->name,
            'label' => $this->label,
            'value' => $value,
        ])->render();
    }

    /**
     * Return the rules for a number.
     *
     * Numeric covers integers and the float and double columns that stay on this editor.
     *
     * @return list<string> Nullable numeric.
     */
    public function validate(): array
    {
        return ['nullable', 'numeric'];
    }

    /**
     * Store the submitted number on the column.
     *
     * @param  Model  $model  Row being edited.
     * @param  mixed  $value  Submitted value.
     */
    public function save(Model $model, mixed $value): void
    {
        $this->persist($model, $value);
    }
}
