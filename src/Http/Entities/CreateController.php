<?php

namespace Chikara\Http\Entities;

use Illuminate\Http\JsonResponse;

abstract class CreateController extends Operation
{
    public function __invoke(): JsonResponse
    {
        return $this->formPayload();
    }
}
