<?php

namespace Chikara\DataTables\Editors;

use Chikara\DataTables\InlineEditor;
use Illuminate\Database\Eloquent\Model;

/**
 * Inline editor for a time of day.
 *
 * The control is an input of type time. It does not use the date picker. An empty string is
 * stored as null.
 */
class TimeEditor extends InlineEditor
{
    /**
     * Render the time input.
     *
     * @param  mixed  $value  Stored cell value. The table writes it into the input when the editor opens.
     * @return string The input HTML.
     */
    public function render(mixed $value): string
    {
        return view('chikara::inline-editor.time', [
            'name' => $this->name,
            'label' => $this->label,
            'value' => $value,
        ])->render();
    }

    /**
     * Return the rules for a time.
     *
     * Hours and minutes are required. Seconds are accepted when the control sends them.
     *
     * @return list<string> Nullable time, as H:i or H:i:s.
     */
    public function validate(): array
    {
        return ['nullable', 'date_format:H:i,H:i:s'];
    }

    /**
     * Store the submitted time on the column.
     *
     * @param  Model  $model  Row being edited.
     * @param  mixed  $value  Submitted value.
     */
    public function save(Model $model, mixed $value): void
    {
        $this->persist($model, $value);
    }
}
