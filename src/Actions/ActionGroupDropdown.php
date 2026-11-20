<?php

namespace Chikara\Actions;

use InvalidArgumentException;

class ActionGroupDropdown extends ActionGroup
{
    private string $label;

    public function __construct(?string $label = null)
    {
        if ($label === '') {
            throw new InvalidArgumentException('L\'etichetta dell\'azione è vuota.');
        }

        $this->label = $label ?? __('chikara::chikara.actions');
    }

    /**
     * @param  list<EntityAction>  $actions
     */
    protected function renderGroup(array $actions, ?string $id, bool $header): string
    {
        if ($actions === []) {
            return '';
        }

        return view('chikara::components.action-group-dropdown', [
            'label' => $this->label,
            'header' => $header,
            'actions' => array_map(
                fn (EntityAction $action): string => $action->renderMenu($id),
                $actions,
            ),
        ])->render();
    }
}
