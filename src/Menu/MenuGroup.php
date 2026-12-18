<?php

namespace Chikara\Menu;

use Chikara\Http\Entities\EntityScreen;
use Closure;
use InvalidArgumentException;

/**
 * A labelled menu group and the children added under it.
 *
 * icon(), position(), and order() change the group itself and return the group. permission() and
 * roles() constrain the group. list() and create() add a child whose URL is the Screen route and
 * whose visibility is canList() or canCreate() for the guard user, plus an optional permission and
 * role list. link() adds a child with a plain URL. divider() adds a rule or a section title among
 * the children. Child order uses the given number, and children that share it keep the order they
 * were added. A divider uses the next child sequence and order 0.
 */
final class MenuGroup
{
    private int $childSequence = 0;

    /**
     * Bind the group to its item and its placement.
     *
     * @param  MenuItem  $item  The group item. Children are stored on it.
     * @param  MenuPlacement  $placement  Where the group sits. position() and order() write here too.
     * @return void
     */
    public function __construct(
        private MenuItem $item,
        private MenuPlacement $placement,
    ) {}

    /**
     * Set the Tabler icon of the group.
     *
     * @param  string  $name  Icon name accepted by MenuItem::icon(). An invalid name throws.
     * @return self This group.
     */
    public function icon(string $name): self
    {
        $this->item->icon($name);

        return $this;
    }

    /**
     * Move the group to a bar.
     *
     * @param  string  $position  "topbar", "sidebar", or "both". Any other value throws InvalidArgumentException.
     * @return self This group.
     */
    public function position(string $position): self
    {
        $this->placement->position = MenuLink::named($position);

        return $this;
    }

    /**
     * Set the sort number on the item and on its placement.
     *
     * @param  int  $order  Lower numbers come first.
     * @return self This group.
     */
    public function order(int $order): self
    {
        $this->item->order = $order;
        $this->placement->order = $order;

        return $this;
    }

    /**
     * Require a named permission before the group is shown.
     *
     * @param  string|null  $permission  Permission passed to AbilityChecker. Null or "" adds no check.
     * @return self This group.
     */
    public function permission(?string $permission): self
    {
        if (is_string($permission) && $permission !== '') {
            $this->item->can($permission);
        }

        return $this;
    }

    /**
     * Require one of the roles before the group is shown.
     *
     * @param  list<string>  $roles  Role names. An empty list adds no check.
     * @return self This group.
     */
    public function roles(array $roles): self
    {
        if ($roles !== []) {
            $this->item->when(fn (): bool => MenuAccess::anyRole($roles));
        }

        return $this;
    }

    /**
     * Add a child that opens the Screen list.
     *
     * @param  class-string<EntityScreen>  $screen  Screen class. A class that is not an EntityScreen throws.
     * @param  string  $label  Child label.
     * @param  string|null  $icon  Optional Tabler icon. Null leaves the child without an icon.
     * @param  int  $order  Sort number among the children. Defaults to 0.
     * @param  string|null  $permission  Extra permission. Null, the default, adds no permission check.
     * @param  list<string>  $roles  Roles required in addition to canList(). An empty list, the default, adds no role check.
     * @return self This group.
     */
    public function list(string $screen, string $label, ?string $icon = null, int $order = 0, ?string $permission = null, array $roles = []): self
    {
        return $this->screenItem($screen, $label, 'index', 'canList', $icon, $order, $permission, $roles);
    }

    /**
     * Add a child that opens the Screen create form.
     *
     * @param  class-string<EntityScreen>  $screen  Screen class. A class that is not an EntityScreen throws.
     * @param  string  $label  Child label.
     * @param  string|null  $icon  Optional Tabler icon. Null leaves the child without an icon.
     * @param  int  $order  Sort number among the children. Defaults to 0.
     * @param  string|null  $permission  Extra permission. Null, the default, adds no permission check.
     * @param  list<string>  $roles  Roles required in addition to canCreate(). An empty list, the default, adds no role check.
     * @return self This group.
     */
    public function create(string $screen, string $label, ?string $icon = null, int $order = 0, ?string $permission = null, array $roles = []): self
    {
        return $this->screenItem($screen, $label, 'create', 'canCreate', $icon, $order, $permission, $roles);
    }

    /**
     * Add a child with an explicit URL.
     *
     * @param  string  $label  Child label.
     * @param  string|Closure  $url  URL string, or a closure that returns the URL when the menu is rendered.
     * @param  string|null  $icon  Optional Tabler icon. Null leaves the child without an icon.
     * @param  int  $order  Sort number among the children. Defaults to 0.
     * @param  string|null  $permission  Permission required before the child is shown. Null, the default, adds no permission check.
     * @param  list<string>  $roles  Roles required before the child is shown. An empty list, the default, adds no role check.
     * @return self This group.
     */
    public function link(string $label, string|Closure $url, ?string $icon = null, int $order = 0, ?string $permission = null, array $roles = []): self
    {
        $child = MenuItem::make($label, $url);
        $this->restrict($child, $permission, $roles);
        $this->decorate($child, $icon, $order);
        $this->item->children[] = $child;

        return $this;
    }

    /**
     * Add a divider among the children.
     *
     * Null is a plain rule. A string is the section title. An empty string throws InvalidArgumentException.
     * The divider does not keep the group visible on its own.
     *
     * @param  string|null  $caption  Section title, or null for a rule with no text.
     * @return self This group.
     */
    public function divider(?string $caption = null): self
    {
        $child = MenuItem::divider($caption);
        $child->order = 0;
        $child->sequence = $this->childSequence++;
        $this->item->children[] = $child;

        return $this;
    }

    /**
     * Add a child bound to one Screen route and one can*() check.
     *
     * @param  class-string<EntityScreen>  $screen  Screen class. A class that is not an EntityScreen throws.
     * @param  string  $label  Child label.
     * @param  string  $route  Route suffix, "index" or "create", appended to chikara.{slug}.
     * @param  string  $ability  Method name called on the Screen, "canList" or "canCreate". The guard user is passed, or null when nobody is signed in.
     * @param  string|null  $icon  Optional Tabler icon.
     * @param  int  $order  Sort number among the children.
     * @param  string|null  $permission  Extra permission checked after the Screen gate.
     * @param  list<string>  $roles  Roles checked after the Screen gate.
     * @return self This group.
     */
    private function screenItem(string $screen, string $label, string $route, string $ability, ?string $icon, int $order, ?string $permission, array $roles): self
    {
        if (! is_a($screen, EntityScreen::class, true)) {
            throw new InvalidArgumentException($screen.' non è una EntityScreen.');
        }

        $child = MenuItem::make($label, fn () => route('chikara.'.$screen::slug().'.'.$route));
        $child->when(fn (): bool => MenuAccess::allowsScreen($screen, $ability, $roles));
        $this->restrict($child, $permission, []);
        $this->decorate($child, $icon, $order);
        $this->item->children[] = $child;

        return $this;
    }

    /**
     * Store a permission and a role list on one child.
     *
     * @param  MenuItem  $child  Child that receives the checks.
     * @param  string|null  $permission  Permission name. Null or "" stores nothing.
     * @param  list<string>  $roles  Role names. An empty list stores nothing.
     */
    private function restrict(MenuItem $child, ?string $permission, array $roles): void
    {
        if (is_string($permission) && $permission !== '') {
            $child->can($permission);
        }

        if ($roles !== []) {
            $child->when(fn (): bool => MenuAccess::anyRole($roles));
        }
    }

    /**
     * Apply the optional icon, the order, and the next child sequence.
     *
     * @param  MenuItem  $child  Child just created.
     * @param  string|null  $icon  Icon name. Null uses the standard bullet.
     * @param  int  $order  Sort number written on the child.
     */
    private function decorate(MenuItem $child, ?string $icon, int $order): void
    {
        $child->icon($icon ?? 'point');

        $child->order = $order;
        $child->sequence = $this->childSequence++;
    }
}
