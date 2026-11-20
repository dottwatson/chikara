<?php

namespace Chikara\Http\Entities;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

abstract class StoreController extends Operation
{
    public function __invoke(Request $request): RedirectResponse
    {
        return $this->storeRecord($request);
    }
}
