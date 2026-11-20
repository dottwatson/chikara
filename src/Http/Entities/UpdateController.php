<?php

namespace Chikara\Http\Entities;

use Illuminate\Contracts\Support\Responsable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

abstract class UpdateController extends Operation
{
    public function __invoke(Request $request, string $id): RedirectResponse
    {
        return $this->updateRecord($request, $id);
    }

    public function inline(Request $request, string $id): Responsable
    {
        return $this->inlineRecord($request, $id);
    }
}
