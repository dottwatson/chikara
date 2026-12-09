<?php

namespace Chikara\Menu;

use Closure;

/**
 * The object handed to the closure passed to Chikara::menu().
 *
 * Every call is forwarded to MenuRegistry. group() starts a labelled group. link() adds an
 * internal entry. external() adds an http or https entry.
 */
final class Menu
{
    /**
     * Bind this builder to the registry that stores the menu.
     *
     * @param  MenuRegistry  $registry  The registry that keeps groups, links, and their placement.
     * @return void
     */
    public function __construct(private MenuRegistry $registry) {}

    /**
     * Open a group, creating it on the first call for this label.
     *
     * A second call with the same $label returns the existing group. The group starts on the top bar.
     *
     * @param  string  $label  Group label. It is also the key that finds the group again.
     * @param  int  $order  Sort number among top-level items. Lower numbers come first. Defaults to 0.
     * @return MenuGroup The group, so icon, position, order, and children can be set.
     */
    public function group(string $label, int $order = 0): MenuGroup
    {
        return $this->registry->group($label, $order);
    }

    /**
     * Add a top-level internal link. It starts on the top bar at order 0.
     *
     * @param  string  $label  Text of the menu entry.
     * @param  string|Closure  $url  A URL string, or a closure that returns the URL when the menu is rendered.
     * @return MenuLink The link, so icon, position, and order can be set.
     */
    public function link(string $label, string|Closure $url): MenuLink
    {
        return $this->registry->link($label, $url);
    }

    /**
     * Add a top-level link that must be an http or https URL.
     *
     * @param  string  $label  Text of the menu entry.
     * @param  string  $url  Absolute http or https URL. Any other value throws InvalidArgumentException.
     * @return MenuLink The link, so icon, position, and order can be set.
     */
    public function external(string $label, string $url): MenuLink
    {
        return $this->registry->external($label, $url);
    }
}
