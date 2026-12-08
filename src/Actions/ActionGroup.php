<?php

namespace Chikara\Actions;

use Chikara\Entities\AbilityChecker;

/**
 * Two lists of actions: one for the list header and one for each row.
 *
 * header() and row() append actions. Rendering drops actions whose named ability the current user
 * does not pass, then renders the remaining ones through chikara::components.action-group. An
 * empty visible list renders as an empty string.
 */
class ActionGroup
{
    /** @var list<EntityAction> */
    private array $header = [];

    /** @var list<EntityAction> */
    private array $row = [];

    /**
     * Append actions to the header list.
     *
     * @param  EntityAction  ...$actions  Actions added after the ones already stored.
     */
    public function header(EntityAction ...$actions): void
    {
        array_push($this->header, ...$actions);
    }

    /**
     * Append actions to the per-row list.
     *
     * @param  EntityAction  ...$actions  Actions added after the ones already stored.
     */
    public function row(EntityAction ...$actions): void
    {
        array_push($this->row, ...$actions);
    }

    /**
     * Return the header actions the current user may see.
     *
     * @param  AbilityChecker  $access  Check applied to each action ability.
     * @return list<EntityAction> Visible header actions, in the order they were added.
     */
    public function headerActions(AbilityChecker $access): array
    {
        return $this->visible($this->header, $access);
    }

    /**
     * Return the row actions the current user may see.
     *
     * @param  AbilityChecker  $access  Check applied to each action ability.
     * @return list<EntityAction> Visible row actions, in the order they were added.
     */
    public function rowActions(AbilityChecker $access): array
    {
        return $this->visible($this->row, $access);
    }

    /**
     * Render the visible header actions.
     *
     * @param  AbilityChecker  $access  Check applied before rendering.
     * @return string Rendered HTML, or an empty string when nothing is visible.
     */
    public function renderHeader(AbilityChecker $access): string
    {
        return $this->renderGroup($this->headerActions($access), null, true);
    }

    /**
     * Render the visible row actions for one record.
     *
     * @param  AbilityChecker  $access  Check applied before rendering.
     * @param  string  $id  Row id passed to each action so "__ID__" in its URL can be replaced.
     * @return string Rendered HTML, or an empty string when nothing is visible.
     */
    public function renderRow(AbilityChecker $access, string $id): string
    {
        return $this->renderGroup($this->rowActions($access), $id, false);
    }

    /**
     * Render one already-filtered action list.
     *
     * @param  list<EntityAction>  $actions  Actions to render. An empty list returns an empty string.
     * @param  string|null  $id  Row id forwarded to each action, or null for a header group.
     * @param  bool  $header  True when the actions belong to the list header.
     * @return string Rendered HTML from chikara::components.action-group.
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
     * Keep the actions $access allows.
     *
     * @param  list<EntityAction>  $actions  Actions to filter.
     * @param  AbilityChecker  $access  Check applied to each action.
     * @return list<EntityAction> The allowed actions, reindexed from zero.
     */
    protected function visible(array $actions, AbilityChecker $access): array
    {
        return array_values(array_filter(
            $actions,
            fn (EntityAction $action): bool => $action->visible($access),
        ));
    }
}
