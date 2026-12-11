<?php

namespace Chikara\DataTables\Editors;

use Chikara\DataTables\InlineEditor;
use Illuminate\Database\Eloquent\Model;

/**
 * Inline editor for an email field.
 *
 * Used when the attribute field type is email, not for every string column. An empty string is
 * stored as null.
 */
class EmailEditor extends InlineEditor
{
    /**
     * Render the email input.
     *
     * @param  mixed  $value  Stored cell value. The table writes it into the input when the editor opens.
     * @return string The input HTML.
     */
    public function render(mixed $value): string
    {
        return view('chikara::inline-editor.email', [
            'name' => $this->name,
            'label' => $this->label,
            'value' => $value,
        ])->render();
    }

    /**
     * Return the rules for an email.
     *
     * @return list<string> Nullable email.
     */
    public function validate(): array
    {
        return ['nullable', 'email'];
    }

    /**
     * Store the submitted email on the column.
     *
     * @param  Model  $model  Row being edited.
     * @param  mixed  $value  Submitted value.
     */
    public function save(Model $model, mixed $value): void
    {
        $this->persist($model, $value);
    }
}
