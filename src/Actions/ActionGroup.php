<?php

namespace Chikara\Actions;

use Chikara\Entities\AbilityChecker;

class ActionGroup
{
    /** @var list<EntityAction> */
    private array $header = [];

    /** @var list<EntityAction> */
    private array $row = [];

    public function header(EntityAction ...$actions): void
    {
        array_push($this->header, ...$actions);
    }

    public function row(EntityAction ...$actions): void
    {
        array_push($this->row, ...$actions);
    }

    public function declared(): bool
    {
        return $this->header !== [] || $this->row !== [];
    }

    /**
     * @return list<EntityAction>
     */
    public function headerActions(AbilityChecker $access): array
    {
        return $this->visible($this->header, $access);
    }

    /**
     * @return list<EntityAction>
     */
    public function rowActions(AbilityChecker $access): array
    {
        return $this->visible($this->row, $access);
    }

    public function renderHeader(AbilityChecker $access): string
    {
        return $this->renderGroup($this->headerActions($access), null, true);
    }

    public function renderRow(AbilityChecker $access, string $id, bool $destroy = true): string
    {
        $actions = $this->rowActions($access);

        if (! $destroy) {
            $actions = array_values(array_filter(
                $actions,
                fn (EntityAction $action): bool => ! $action->deletes(),
            ));
        }

        return $this->renderGroup($actions, $id, false);
    }

    /**
     * @param  list<EntityAction>  $actions
     */
    protected function renderGroup(array $actions, ?string $id, bool $header): string
    {
        if ($actions === []) {
            return '';
        }

        return view('chikara::components.action-group', [
            'actions' => array_map(
                fn (EntityAction $action): string => $action->render($id, $header),
                $actions,
            ),
        ])->render();
    }

    /**
     * @param  list<EntityAction>  $actions
     * @return list<EntityAction>
     */
    protected function visible(array $actions, AbilityChecker $access): array
    {
        return array_values(array_filter(
            $actions,
            fn (EntityAction $action): bool => $action->visible($access),
        ));
    }
}
