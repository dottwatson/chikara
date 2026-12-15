<?php

namespace Chikara\Actions;

/**
 * How an action group lays out the actions it shows.
 *
 * Gap is separate buttons with space between them. Group joins them into one bar. Dropdown puts
 * them in the menu of a single button. Gap is the layout a group starts with.
 */
enum ActionLayout
{
    case Gap;
    case Group;
    case Dropdown;
}
