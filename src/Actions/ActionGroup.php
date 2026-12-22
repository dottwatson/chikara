<?php

namespace Chikara\Actions;

use Illuminate\Contracts\Support\Htmlable;
use InvalidArgumentException;

/**
 * One list of actions, drawn with one layout.
 *
 * The group does not know whether it sits in a page title or in a row column. add() appends
 * actions or nested groups, and prepend() inserts them at the front, both keeping the argument
 * order. actions() returns that list before any ability check. remove() drops one action by its
 * name, or drops the same action or group object actions() returned. A repeated name is rejected.
 * Rendering drops actions whose named ability the current user does not pass, and drops a nested
 * group that has nothing left to show. The layout decides the container: Gap separates the
 * buttons, Group joins them into one bar, and Dropdown puts them in the menu of one button. Gap
 * is the starting layout. An empty visible list renders as an empty string. A dropdown with no
 * label is rejected when it still has something to show. toHtml() draws the group as page-heading
 * buttons.
 */
class ActionGroup implements Htmlable
{
    private ActionLayout $layout = ActionLayout::Gap;

    private string $label = '';

    /** @var list<Action|self> */
    private array $items = [];

    /**
     * Read or write how this group lays out its actions.
     *
     * @param  ActionLayout  $layout  Layout to store. Omit the argument to read the stored layout, which starts as Gap.
     * @return ActionLayout|static The stored layout when called with no arguments, or this group after a write.
     */
    public function layout(ActionLayout $layout = ActionLayout::Gap): ActionLayout|static
    {
        if (func_num_args() === 0) {
            return $this->layout;
        }

        $this->layout = $layout;

        return $this;
    }

    /**
     * Read or write the label of a dropdown group.
     *
     * @param  string  $label  Text on the button that opens the menu. Empty is rejected. Omit the argument to read the stored text.
     * @return string|static The stored label when called with no arguments, or this group after a write.
     */
    public function label(string $label = ''): string|static
    {
        if (func_num_args() === 0) {
            return $this->label;
        }

        if ($label === '') {
            throw new InvalidArgumentException('L\'etichetta del gruppo è vuota.');
        }

        $this->label = $label;

        return $this;
    }

    /**
     * Append actions or nested groups.
     *
     * @param  Action|self  ...$items  Items added after the ones already stored, in this argument order. A group that already contains this one, an item already stored, or a repeated name is rejected.
     * @return static This group, so the call can be chained.
     */
    public function add(Action|self ...$items): static
    {
        $this->accept($items);
        array_push($this->items, ...$items);

        return $this;
    }

    /**
     * Insert actions or nested groups at the front.
     *
     * @param  Action|self  ...$items  Items placed before the ones already stored. The first argument stays first. A group that already contains this one, an item already stored, or a repeated name is rejected.
     * @return static This group, so the call can be chained.
     */
    public function prepend(Action|self ...$items): static
    {
        $this->accept($items);
        $this->items = [...$items, ...$this->items];

        return $this;
    }

    /**
     * Return the stored actions and nested groups.
     *
     * @return list<Action|self> The list in its current order, before any ability check.
     */
    public function actions(): array
    {
        return $this->items;
    }

    /**
     * Drop one action by name, or drop one stored object.
     *
     * A string searches this group and the groups inside it for an action with that name, and
     * removes the match. An action or group object is removed only when it is a direct item of
     * this group. A name that is not stored, or an object that is not a direct item, leaves the
     * list unchanged.
     *
     * @param  string|Action|self  $target  Action name, or the same object actions() returned.
     * @return static This group, so the call can be chained.
     */
    public function remove(string|Action|self $target): static
    {
        if (is_string($target)) {
            if ($target === '') {
                throw new InvalidArgumentException('Il nome dell\'azione è vuoto.');
            }

            $this->removeNamed($target);

            return $this;
        }

        $this->items = array_values(array_filter(
            $this->items,
            fn (Action|self $item): bool => $item !== $target,
        ));

        return $this;
    }

    /**
     * Render the visible actions.
     *
     * @param  string|null  $id  Row id passed to each action so "__ID__" in its URL can be replaced. Null leaves the token in place.
     * @param  bool  $header  True draws header buttons. False draws row buttons. Defaults to false.
     * @param  bool  $joined  True when this group is one segment of a parent Group layout. Defaults to false.
     * @param  bool  $start  True aligns a row Gap group to the start. Header groups stay at the end. Defaults to false.
     * @return string Rendered HTML, or an empty string when nothing is visible.
     */
    public function render(?string $id = null, bool $header = false, bool $joined = false, bool $start = false): string
    {
        $visible = $this->visible($this->items);

        if ($visible === []) {
            return '';
        }

        if ($this->layout === ActionLayout::Dropdown && $this->label === '') {
            throw new InvalidArgumentException('L\'etichetta del gruppo è vuota.');
        }

        $view = match ($this->layout) {
            ActionLayout::Gap => 'chikara::components.action-group',
            ActionLayout::Group => 'chikara::components.action-joined',
            ActionLayout::Dropdown => 'chikara::components.action-dropdown',
        };

        return view($view, [
            'actions' => $this->layout === ActionLayout::Dropdown
                ? $this->menuItems($visible, $id, $header, $start)
                : $this->renderChildren($visible, $id, $header, $start),
            'label' => $this->label,
            'header' => $header,
            'joined' => $joined,
            'start' => $start && ! $header,
        ])->render();
    }

    /**
     * Decide whether this list still has something to show.
     *
     * @return bool True when an action is allowed or a nested group still has a visible item.
     */
    public function hasVisible(): bool
    {
        return $this->visible($this->items) !== [];
    }

    /**
     * Render the group as page-heading buttons.
     *
     * @return string The same HTML as render(header: true).
     */
    public function toHtml(): string
    {
        return $this->render(header: true);
    }

    /**
     * Render the group by calling toHtml().
     *
     * @return string Rendered HTML. Throws the same exceptions as render().
     */
    public function __toString(): string
    {
        return $this->toHtml();
    }

    /**
     * Store items after rejecting a cycle, a repeat, or a name already used.
     *
     * @param  list<Action|self>  $items  Items about to be stored.
     */
    private function accept(array $items): void
    {
        $seen = $this->names();

        foreach ($items as $item) {
            $this->guard($item);

            if ($this->overlaps($item)) {
                throw new InvalidArgumentException('L\'azione è già nel gruppo.');
            }

            foreach ($this->itemNames($item) as $name) {
                if (in_array($name, $seen, true)) {
                    throw new InvalidArgumentException("Il nome [{$name}] è già usato.");
                }

                $seen[] = $name;
            }
        }
    }

    /**
     * Reject a group that would contain this one.
     *
     * @param  Action|self  $item  Item about to be stored.
     */
    private function guard(Action|self $item): void
    {
        if ($item instanceof Action) {
            return;
        }

        if ($item === $this || $item->contains($this)) {
            throw new InvalidArgumentException('Il gruppo di azioni contiene se stesso.');
        }
    }

    /**
     * Report whether this item, or something inside it, is already stored here.
     *
     * @param  Action|self  $needle  Item about to be stored.
     * @return bool True when the same object already sits in this group or in a group it stores.
     */
    private function overlaps(Action|self $needle): bool
    {
        if ($this->holds($needle)) {
            return true;
        }

        if ($needle instanceof self) {
            foreach ($needle->actions() as $child) {
                if ($this->overlaps($child)) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Search this group's list for the same object.
     *
     * @param  Action|self  $needle  Object to find.
     * @return bool True when $needle is a direct item or sits inside a stored group.
     */
    private function holds(Action|self $needle): bool
    {
        foreach ($this->items as $item) {
            if ($item === $needle || ($item instanceof self && $item->holds($needle))) {
                return true;
            }
        }

        return false;
    }

    /**
     * Search this group's list for $group.
     *
     * @param  self  $group  Group to find in this one or in a group it stores.
     * @return bool True when $group is this group or sits inside its list.
     */
    private function contains(self $group): bool
    {
        if ($group === $this) {
            return true;
        }

        foreach ($this->items as $item) {
            if ($item instanceof self && $item->contains($group)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Collect the action names stored in this group.
     *
     * @return list<string> Names of actions in this list and in nested groups. Unnamed actions are skipped.
     */
    private function names(): array
    {
        $names = [];

        foreach ($this->items as $item) {
            array_push($names, ...$this->itemNames($item));
        }

        return $names;
    }

    /**
     * Collect the action names carried by one item.
     *
     * @param  Action|self  $item  Action or nested group.
     * @return list<string> The action's name when it has one, or the names inside a nested group.
     */
    private function itemNames(Action|self $item): array
    {
        if ($item instanceof Action) {
            $name = $item->name();

            return is_string($name) && $name !== '' ? [$name] : [];
        }

        return $item->names();
    }

    /**
     * Drop the action with this name from this group and from groups inside it.
     *
     * @param  string  $name  Action name. A missing name leaves the list unchanged.
     */
    private function removeNamed(string $name): void
    {
        $kept = [];

        foreach ($this->items as $item) {
            if ($item instanceof Action && $item->name() === $name) {
                continue;
            }

            if ($item instanceof self) {
                $item->removeNamed($name);
            }

            $kept[] = $item;
        }

        $this->items = $kept;
    }

    /**
     * Render the visible items of a dropdown.
     *
     * A nested group drawn as one button bar is marked so its menu row can be centered. An action
     * and any other nested group stay on the normal row.
     *
     * @param  list<Action|self>  $items  Items already filtered.
     * @param  string|null  $id  Row id forwarded to each action, or null when the token stays in the URL.
     * @param  bool  $header  True when the items are drawn as header buttons.
     * @param  bool  $start  True aligns nested row groups to the start.
     * @return list<array{html: string, center: bool}> One entry per item, in the same order.
     */
    private function menuItems(array $items, ?string $id, bool $header, bool $start): array
    {
        $entries = [];

        foreach ($items as $item) {
            $entries[] = [
                'html' => $item instanceof Action
                    ? $item->render($id, $header, true)
                    : $item->render($id, $header, false, $start),
                'center' => $item instanceof self && $item->layout() === ActionLayout::Group,
            ];
        }

        return $entries;
    }

    /**
     * Render each visible item.
     *
     * @param  list<Action|self>  $items  Items already filtered.
     * @param  string|null  $id  Row id forwarded to each action, or null when the token stays in the URL.
     * @param  bool  $header  True when the items are drawn as header buttons.
     * @param  bool  $start  True aligns nested row groups to the start.
     * @return list<string> Rendered HTML fragments, in the same order as $items.
     */
    private function renderChildren(array $items, ?string $id, bool $header, bool $start): array
    {
        $menu = $this->layout === ActionLayout::Dropdown;
        $joined = $this->layout === ActionLayout::Group;
        $html = [];

        foreach ($items as $item) {
            if ($item instanceof Action) {
                $html[] = $item->render($id, $header, $menu);

                continue;
            }

            $html[] = $item->render($id, $header, $joined, $start);
        }

        return $html;
    }

    /**
     * Keep the items the current user may see.
     *
     * @param  list<Action|self>  $items  Items to filter.
     * @return list<Action|self> The allowed items, reindexed from zero.
     */
    private function visible(array $items): array
    {
        return array_values(array_filter(
            $items,
            function (Action|self $item): bool {
                if ($item instanceof Action) {
                    return $item->visible();
                }

                return $item->hasVisible();
            },
        ));
    }
}
