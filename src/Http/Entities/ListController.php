<?php

namespace Chikara\Http\Entities;

use Illuminate\Contracts\Support\Responsable;
use Illuminate\Http\Request;

abstract class ListController extends Operation
{
    public function __invoke(Request $request): Responsable
    {
        return $this->rows($request);
    }
}
