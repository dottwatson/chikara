<?php

namespace Chikara\Menu;

/**
 * Where one menu item sits, and the numbers used to sort it.
 *
 * MenuRegistry creates one placement per top-level item. $position is "topbar", "sidebar", or
 * "both". $order is the number the developer set. $sequence is the registration order, used when
 * two items share the same $order. The item itself is $item.
 */
final class MenuPlacement
{
    /**
     * Record one item placement.
     *
     * @param  MenuItem  $item  The menu item this placement points at.
     * @param  string  $position  "topbar", "sidebar", or "both".
     * @param  int  $order  Developer sort number. Lower numbers come first.
     * @param  int  $sequence  Registration order, used as a tie-break after $order.
     * @return void
     */
    public function __construct(
        public MenuItem $item,
        public string $position,
        public int $order,
        public int $sequence,
    ) {}
}
