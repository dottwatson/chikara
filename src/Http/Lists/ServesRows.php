<?php

namespace Chikara\Http\Lists;

use Illuminate\Contracts\Support\Responsable;
use Illuminate\Http\Request;

/**
 * List engine that answers the rows route with JSON.
 *
 * EntityController::rows() returns 404 when the engine does not implement this interface.
 */
interface ServesRows
{
    /**
     * Build the JSON response for one page of the list.
     *
     * @param  Request  $request  The incoming rows request, including paging, search, and filters.
     * @return Responsable The JSON body the list table consumes.
     */
    public function rows(Request $request): Responsable;
}
