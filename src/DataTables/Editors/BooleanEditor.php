<?php

namespace Chikara\DataTables\Editors;

use Chikara\DataTables\InlineEditor;
use Illuminate\Database\Eloquent\Model;

/**
 * Inline editor for a boolean.
 *
 * The control is a yes or no select. An empty string is stored as null.
 */
class BooleanEditor extends InlineEditor
{
    /**
     * Render the yes or no select.
     *
     * @param  mixed  $value  Stored cell value. The table selects the matching option when the editor opens.
     * @return string The select HTML.
     */
    public function render(mixed $value): string
    {
        return view('chikara::inline-editor.boolean', [
            'name' => $this->name,
            'label' => $this->label,
            'value' => $value,
        ])->render();
    }

    /**
     * Return the rules for a boolean.
     *
     * @return list<string> Nullable boolean.
     */
    public function validate(): array
    {
        return ['nullable', 'boolean'];
    }

    /**
     * Store the submitted boolean on the column.
     *
     * @param  Model  $model  Row being edited.
     * @param  mixed  $value  Submitted value.
     */
    public function save(Model $model, mixed $value): void
    {
        $this->persist($model, $value);
    }
}
