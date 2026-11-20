<?php

namespace Chikara\Http\Lists;

use Illuminate\Contracts\Support\Responsable;
use Illuminate\Http\Request;

interface ServesRows
{
    public function rows(Request $request): Responsable;
}
