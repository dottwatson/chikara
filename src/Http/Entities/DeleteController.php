<?php

namespace Chikara\Http\Entities;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

abstract class DeleteController extends Operation
{
    public function __invoke(Request $request, string $id): RedirectResponse
    {
        return $this->deleteRecord($request, $id);
    }
}
