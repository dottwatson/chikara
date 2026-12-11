<?php

namespace Chikara\DataTables\Editors;

use Chikara\DataTables\InlineEditor;
use Illuminate\Database\Eloquent\Model;

/**
 * Inline editor for a decimal column.
 *
 * The control is a text input with a decimal input mode. It is not a number input. Float and
 * double columns stay on NumberEditor. An empty string is stored as null.
 */
class DecimalEditor extends InlineEditor
{
    /**
     * Render the decimal input.
     *
     * @param  mixed  $value  Stored cell value. The table writes it into the input when the editor opens.
     * @return string The input HTML.
     */
    public function render(mixed $value): string
    {
        return view('chikara::inline-editor.decimal', [
            'name' => $this->name,
            'label' => $this->label,
            'value' => $value,
        ])->render();
    }

    /**
     * Return the rules for a decimal.
     *
     * No scale is applied: the column scale is not known here, and a fixed scale would reject
     * values the column accepts.
     *
     * @return list<string> Nullable numeric.
     */
    public function validate(): array
    {
        return ['nullable', 'numeric'];
    }

    /**
     * Store the submitted decimal on the column.
     *
     * @param  Model  $model  Row being edited.
     * @param  mixed  $value  Submitted value.
     */
    public function save(Model $model, mixed $value): void
    {
        $this->persist($model, $value);
    }
}
