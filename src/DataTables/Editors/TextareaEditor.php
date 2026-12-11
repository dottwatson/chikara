<?php

namespace Chikara\DataTables\Editors;

use Chikara\DataTables\InlineEditor;
use Illuminate\Database\Eloquent\Model;

/**
 * Inline editor for a long string, including json and array values edited as text.
 *
 * The control is a textarea. An empty string is stored as null.
 */
class TextareaEditor extends InlineEditor
{
    /**
     * Render the textarea.
     *
     * @param  mixed  $value  Stored cell value. The table writes it into the textarea when the editor opens.
     * @return string The textarea HTML.
     */
    public function render(mixed $value): string
    {
        return view('chikara::inline-editor.textarea', [
            'name' => $this->name,
            'label' => $this->label,
            'value' => $value,
        ])->render();
    }

    /**
     * Return the rules for a long string.
     *
     * @return list<string> Nullable string. Json text is accepted as a string, the same way the textarea submits it.
     */
    public function validate(): array
    {
        return ['nullable', 'string'];
    }

    /**
     * Store the submitted string on the column.
     *
     * @param  Model  $model  Row being edited.
     * @param  mixed  $value  Submitted value.
     */
    public function save(Model $model, mixed $value): void
    {
        $this->persist($model, $value);
    }
}
