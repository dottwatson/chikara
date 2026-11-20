<?php

namespace Chikara\Http\Entities\View;

use Chikara\Http\Entities\Operation;
use Illuminate\View\View;

abstract class ViewEditController extends Operation
{
    public function __invoke(string $id): View
    {
        return Present::form(
            $this->form($id),
            (string) $this->screenUrl('view.list'),
            $this->returns($id),
        );
    }

    /**
     * @return array<string, string>
     */
    protected function returns(string $id): array
    {
        return [
            'index' => (string) $this->screenUrl('view.list'),
            'stay' => route($this->routeName('view.edit'), ['id' => $id]),
            'create' => (string) $this->screenUrl('view.create'),
        ];
    }
}
