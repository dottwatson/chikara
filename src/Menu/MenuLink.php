<?php

namespace Chikara\Menu;

use Closure;
use InvalidArgumentException;

/**
 * A single top-level menu entry and the placement that positions it.
 *
 * icon(), position(), and order() change that entry and return the link. permission() and roles()
 * constrain it. when() stores one visibility callback and replaces a callback stored earlier,
 * including the one roles() writes. named() is the shared check that a position is topbar, sidebar, or both.
 */
final class MenuLink
{
    /**
     * Bind the link to its item and its placement.
     *
     * @param  MenuItem  $item  The menu entry.
     * @param  MenuPlacement  $placement  Where the entry sits. position() and order() write here too.
     * @return void
     */
    public function __construct(
        private MenuItem $item,
        private MenuPlacement $placement,
    ) {}

    /**
     * Set the Tabler icon of the entry.
     *
     * @param  string  $name  Icon name accepted by MenuItem::icon(). An invalid name throws.
     * @return self This link.
     */
    public function icon(string $name): self
    {
        $this->item->icon($name);

        return $this;
    }

    /**
     * Move the entry to a bar.
     *
     * @param  string  $position  "topbar", "sidebar", or "both". Any other value throws InvalidArgumentException.
     * @return self This link.
     */
    public function position(string $position): self
    {
        $this->placement->position = self::named($position);

        return $this;
    }

    /**
     * Set the sort number on the item and on its placement.
     *
     * @param  int  $order  Lower numbers come first.
     * @return self This link.
     */
    public function order(int $order): self
    {
        $this->item->order = $order;
        $this->placement->order = $order;

        return $this;
    }

    /**
     * Require a named permission before the entry is shown.
     *
     * @param  string|null  $permission  Permission passed to AbilityChecker. Null or "" adds no check.
     * @return self This link.
     */
    public function permission(?string $permission): self
    {
        if (is_string($permission) && $permission !== '') {
            $this->item->can($permission);
        }

        return $this;
    }

    /**
     * Require one of the roles before the entry is shown.
     *
     * @param  list<string>  $roles  Role names. An empty list adds no check.
     * @return self This link.
     */
    public function roles(array $roles): self
    {
        if ($roles !== []) {
            $this->item->when(fn (): bool => MenuAccess::anyRole($roles));
        }

        return $this;
    }

    /**
     * Store an extra visibility callback on the entry.
     *
     * @param  Closure  $callback  Called with no arguments from MenuItem::visible(). The entry stays visible only when the return value is exactly true. This replaces a callback already stored, including one written by roles().
     * @return self This link.
     */
    public function when(Closure $callback): self
    {
        $this->item->when($callback);

        return $this;
    }

    /**
     * Accept only the three placement names.
     *
     * @param  string  $position  Candidate position.
     * @return string The same position when it is "topbar", "sidebar", or "both". Otherwise throws InvalidArgumentException.
     */
    public static function named(string $position): string
    {
        if (! in_array($position, ['topbar', 'sidebar', 'both'], true)) {
            throw new InvalidArgumentException('La posizione del menu è topbar, sidebar o both.');
        }

        return $position;
    }
}
