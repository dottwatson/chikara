<?php

namespace Chikara\Menu;

use Closure;
use InvalidArgumentException;

/**
 * Stores the menu and returns it sorted for each bar.
 *
 * flush() drops every placement and clears the menu name recorded on each item. group() reuses a
 * group with the same label on the same bar. link() and external() add a top-level item that starts
 * on the top bar at order 0. divider() adds a rule or a section title on one bar, also at order 0.
 * topbarItems() and sidebarItems() return items whose placement is that bar or "both", sorted by
 * order and then by registration sequence. Children of each item are sorted the same way.
 */
final class MenuRegistry
{
    /** @var list<MenuPlacement> */
    private array $placements = [];

    /** @var array<string, MenuGroup> */
    private array $groups = [];

    private int $sequence = 0;

    /**
     * Drop the stored menu and release every item.
     */
    public function flush(): void
    {
        foreach ($this->placements as $placement) {
            $placement->item->release();
        }

        $this->placements = [];
        $this->groups = [];
        $this->sequence = 0;
    }

    /**
     * Return the group for this label, creating it the first time.
     *
     * @param  string  $label  Group label. Together with $position it is the lookup key.
     * @param  int  $order  Sort number stored on the item and on its placement. An existing group keeps its order.
     * @param  string  $position  Bar of a new group: "topbar", "sidebar", or "both". Defaults to "topbar". Any other value throws InvalidArgumentException.
     * @return MenuGroup The existing or new group.
     */
    public function group(string $label, int $order, string $position = 'topbar'): MenuGroup
    {
        $position = MenuLink::named($position);
        $key = $position."\0".$label;

        if (isset($this->groups[$key])) {
            return $this->groups[$key];
        }

        $item = MenuItem::make($label);
        $item->order = $order;
        $placement = $this->place($item, $position, $order);
        $group = new MenuGroup($item, $placement);
        $this->groups[$key] = $group;

        return $group;
    }

    /**
     * Add a top-level internal link on the top bar at order 0.
     *
     * @param  string  $label  Text of the entry.
     * @param  string|Closure  $url  A URL string, or a closure that returns the URL when the menu is rendered.
     * @return MenuLink The new link.
     */
    public function link(string $label, string|Closure $url): MenuLink
    {
        return $this->entry($label, $url);
    }

    /**
     * Add a top-level http or https link on the top bar at order 0.
     *
     * @param  string  $label  Text of the entry.
     * @param  string  $url  Absolute http or https URL. Any other value throws InvalidArgumentException.
     * @return MenuLink The new link.
     */
    public function external(string $label, string $url): MenuLink
    {
        if (preg_match('#^https?://#', $url) !== 1) {
            throw new InvalidArgumentException('Il link esterno vuole un URL http o https.');
        }

        return $this->entry($label, $url);
    }

    /**
     * Add a divider on one bar at order 0.
     *
     * @param  string|null  $caption  Section title, or null for a rule with no text. An empty string throws InvalidArgumentException from MenuItem::divider().
     * @param  string  $position  "topbar", "sidebar", or "both". Any other value throws InvalidArgumentException.
     */
    public function divider(?string $caption, string $position): void
    {
        $this->place(MenuItem::divider($caption), MenuLink::named($position), 0);
    }

    /**
     * Return the top-bar items, sorted.
     *
     * @return list<MenuItem> Items placed on the top bar or on both bars.
     */
    public function topbarItems(): array
    {
        return $this->itemsFor('topbar');
    }

    /**
     * Return the side-bar items, sorted.
     *
     * @return list<MenuItem> Items placed on the side bar or on both bars.
     */
    public function sidebarItems(): array
    {
        return $this->itemsFor('sidebar');
    }

    /**
     * Create a top-level item and place it on the top bar at order 0.
     *
     * @param  string  $label  Text of the entry.
     * @param  string|Closure  $url  URL string or a closure that returns the URL.
     * @return MenuLink The new link.
     */
    private function entry(string $label, string|Closure $url): MenuLink
    {
        $item = MenuItem::make($label, $url);

        return new MenuLink($item, $this->place($item, 'topbar', 0));
    }

    /**
     * Record a placement and advance the registration sequence.
     *
     * @param  MenuItem  $item  Item being placed.
     * @param  string  $position  "topbar", "sidebar", or "both".
     * @param  int  $order  Developer sort number.
     * @return MenuPlacement The stored placement. Its sequence is the current counter, then the counter increments.
     */
    private function place(MenuItem $item, string $position, int $order): MenuPlacement
    {
        $placement = new MenuPlacement($item, $position, $order, $this->sequence++);
        $this->placements[] = $placement;

        return $placement;
    }

    /**
     * Collect and sort the items visible on one bar.
     *
     * @param  string  $bar  "topbar" or "sidebar". Placements with that position or "both" are included.
     * @return list<MenuItem> Items sorted by order, then by registration sequence. Each item's children are sorted the same way.
     */
    private function itemsFor(string $bar): array
    {
        $placements = array_values(array_filter(
            $this->placements,
            fn (MenuPlacement $placement): bool => $placement->position === $bar || $placement->position === 'both',
        ));

        usort($placements, function (MenuPlacement $left, MenuPlacement $right): int {
            return [$left->order, $left->sequence] <=> [$right->order, $right->sequence];
        });

        $items = [];

        foreach ($placements as $placement) {
            $this->sortChildren($placement->item);
            $items[] = $placement->item;
        }

        return $items;
    }

    /**
     * Sort one item's children by order, then by their own sequence.
     *
     * @param  MenuItem  $item  Item whose children array is reordered in place.
     */
    private function sortChildren(MenuItem $item): void
    {
        usort($item->children, function (MenuItem $left, MenuItem $right): int {
            return [$left->order, $left->sequence] <=> [$right->order, $right->sequence];
        });
    }
}
