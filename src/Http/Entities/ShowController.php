<?php

namespace Chikara\Http\Entities;

use Illuminate\Http\JsonResponse;

abstract class ShowController extends Operation
{
    public function __invoke(string $id): JsonResponse
    {
        return $this->recordPayload($id);
    }
}
