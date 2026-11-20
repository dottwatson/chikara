<?php

namespace Chikara\Http\Entities;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

abstract class SoftDeleteController extends Operation
{
    public function __invoke(Request $request, string $id): RedirectResponse
    {
        return $this->softDeleteRecord($request, $id);
    }
}
