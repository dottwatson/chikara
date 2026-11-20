<?php

namespace Chikara\Http\Lists;

use Illuminate\Contracts\Support\Responsable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

interface EditsCells
{
    public function saveCell(Request $request, Model $model): Responsable;
}
