<?php

namespace Chikara\Http\Entities\View;

use Chikara\Http\Entities\Operation;
use Illuminate\View\View;

abstract class ViewShowController extends Operation
{
    public function __invoke(string $id): View
    {
        return Present::record(
            $this->record($id),
            $this->permitted('update') ? route($this->routeName('view.edit'), ['id' => $id]) : null,
            (string) $this->screenUrl('view.list'),
        );
    }
}
