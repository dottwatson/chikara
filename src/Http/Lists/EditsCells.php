<?php

namespace Chikara\Http\Lists;

use Illuminate\Contracts\Support\Responsable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * List engine that saves one cell from the inline editor.
 *
 * EntityController::inlineRecord() returns 404 when the engine does not implement this interface.
 * The controller already checked canInline before calling this.
 */
interface EditsCells
{
    /**
     * Validate and store one edited cell.
     *
     * @param  Request  $request  The inline request. It carries the column name and the submitted value.
     * @param  Model  $model  The row being edited, already loaded and scoped.
     * @return Responsable The JSON result of the cell save.
     */
    public function saveCell(Request $request, Model $model): Responsable;
}
