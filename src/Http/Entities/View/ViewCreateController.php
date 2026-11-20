<?php

namespace Chikara\Http\Entities\View;

use Chikara\Http\Entities\Operation;
use Illuminate\View\View;

abstract class ViewCreateController extends Operation
{
    public function __invoke(): View
    {
        return Present::form(
            $this->form(),
            (string) $this->screenUrl('view.list'),
            $this->returns(),
        );
    }

    /**
     * @return array<string, string>
     */
    protected function returns(): array
    {
        return [
            'index' => (string) $this->screenUrl('view.list'),
            'stay' => (string) $this->screenUrl('view.edit', true),
            'create' => (string) $this->screenUrl('view.create'),
        ];
    }
}
