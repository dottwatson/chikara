<?php

namespace Chikara\DataTables\Editors;

use Chikara\DataTables\InlineEditor;
use Illuminate\Database\Eloquent\Model;

/**
 * Inline editor for a short string.
 *
 * The control is a single-line text input. An empty string is stored as null.
 */
class TextEditor extends InlineEditor
{
    /**
     * Render the text input.
     *
     * @param  mixed  $value  Stored cell value. The table writes it into the input when the editor opens.
     * @return string The input HTML.
     */
    public function render(mixed $value): string
    {
        return view('chikara::inline-editor.text', [
            'name' => $this->name,
            'label' => $this->label,
            'value' => $value,
        ])->render();
    }

    /**
     * Return the rules for a short string.
     *
     * @return list<string> Nullable string. No maximum length is added here.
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
