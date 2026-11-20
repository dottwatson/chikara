<?php

namespace Chikara\Http\Entities;

use Illuminate\Http\JsonResponse;

abstract class EditController extends Operation
{
    public function __invoke(string $id): JsonResponse
    {
        return $this->formPayload($id);
    }
}
