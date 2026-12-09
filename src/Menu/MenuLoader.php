<?php

namespace Chikara\Menu;

use InvalidArgumentException;

/**
 * Turns the menu config arrays into menu entries.
 *
 * config/menu/top.php is the top bar and config/menu/sidebar.php is the side bar. load() appends
 * to the current registry. Two groups with the same label on the same bar share one entry: the
 * first supplies the order, the icon, the permission, and the roles, and every element adds its
 * children. A screen child calls canList() for action index and canCreate() for action create.
 * permission and roles are required in addition to that gate. A link uses route or an http URL.
 */
final class MenuLoader
{
    /**
     * Load both bars from the application config.
     */
    public static function fromConfig(): void
    {
        app(self::class)->load(config('menu.top'), config('menu.sidebar'));
    }

    /**
     * Append one list of entries to each bar.
     *
     * @param  mixed  $top  Top-bar entries. Null is an empty list. Any other non-list throws InvalidArgumentException.
     * @param  mixed  $side  Side-bar entries. Null is an empty list. Any other non-list throws InvalidArgumentException.
     */
    public function load(mixed $top, mixed $side): void
    {
        $this->bar($this->items($top, 'menu.top'), 'topbar');
        $this->bar($this->items($side, 'menu.sidebar'), 'sidebar');
    }

    /**
     * Accept only a list of entries.
     *
     * @param  mixed  $items  Config value for one bar.
     * @param  string  $key  Config key named in the exception.
     * @return list<array<string, mixed>> The entries.
     */
    private function items(mixed $items, string $key): array
    {
        if ($items === null) {
            return [];
        }

        if (! is_array($items) || ! array_is_list($items)) {
            throw new InvalidArgumentException("config({$key}) non è un elenco di voci.");
        }

        return $items;
    }

    /**
     * Place every entry of one bar.
     *
     * @param  list<array<string, mixed>>  $items  Entries from one config file.
     * @param  string  $bar  "topbar" or "sidebar".
     */
    private function bar(array $items, string $bar): void
    {
        $registry = app(MenuRegistry::class);
        $groups = [];

        foreach ($items as $item) {
            if (! is_array($item)) {
                throw new InvalidArgumentException('Una voce di menu non è un array.');
            }

            $label = $this->label($item);
            $children = $item['children'] ?? null;

            if ($children !== null && (! is_array($children) || ! array_is_list($children))) {
                throw new InvalidArgumentException("I figli di [{$label}] non sono un elenco.");
            }

            if (is_array($children)) {
                $this->rejectAddress($item, $label);
                $group = $registry->group($label, $this->order($item, $label), $bar);

                if (! isset($groups[$label])) {
                    $groups[$label] = true;
                    $icon = $this->icon($item, $label);

                    if ($icon !== null) {
                        $group->icon($icon);
                    }

                    $group->permission($this->permission($item, $label));
                    $group->roles($this->roles($item, $label));
                }

                foreach ($children as $child) {
                    if (! is_array($child)) {
                        throw new InvalidArgumentException("Un figlio di [{$label}] non è un array.");
                    }

                    $this->child($group, $child);
                }

                continue;
            }

            if (isset($groups[$label])) {
                throw new InvalidArgumentException("La voce [{$label}] è già un gruppo.");
            }

            $this->link($registry, $item, $label, $bar);
        }
    }

    /**
     * Add one child to a group.
     *
     * @param  MenuGroup  $group  Group that receives the child.
     * @param  array<string, mixed>  $item  Child definition.
     */
    private function child(MenuGroup $group, array $item): void
    {
        $label = $this->label($item);
        $screen = $item['screen'] ?? null;
        $route = $item['route'] ?? null;
        $url = $item['url'] ?? null;
        $icon = $this->icon($item, $label);
        $order = $this->order($item, $label);
        $permission = $this->permission($item, $label);
        $roles = $this->roles($item, $label);
        $addresses = (is_string($route) ? 1 : 0) + (is_string($url) ? 1 : 0);

        if (is_string($screen)) {
            if ($addresses > 0) {
                throw new InvalidArgumentException("La voce [{$label}] non può avere una Screen e un indirizzo.");
            }

            $action = $item['action'] ?? null;

            if ($action === 'index') {
                $group->list($screen, $label, $icon, $order, $permission, $roles);

                return;
            }

            if ($action === 'create') {
                $group->create($screen, $label, $icon, $order, $permission, $roles);

                return;
            }

            throw new InvalidArgumentException("L'azione di [{$label}] è index o create.");
        }

        if ($addresses !== 1) {
            throw new InvalidArgumentException("La voce [{$label}] non ha una destinazione.");
        }

        if (is_string($url)) {
            $this->external($url);
            $group->link($label, $url, $icon, $order, $permission, $roles);

            return;
        }

        $group->link($label, fn (): string => route($this->routeName($route, $label)), $icon, $order, $permission, $roles);
    }

    /**
     * Add one top-level link.
     *
     * @param  MenuRegistry  $registry  Registry that stores the link.
     * @param  array<string, mixed>  $item  Link definition.
     * @param  string  $label  Link label.
     * @param  string  $bar  "topbar" or "sidebar".
     */
    private function link(MenuRegistry $registry, array $item, string $label, string $bar): void
    {
        $route = $item['route'] ?? null;
        $url = $item['url'] ?? null;
        $addresses = (is_string($route) ? 1 : 0) + (is_string($url) ? 1 : 0);

        if ($addresses !== 1) {
            throw new InvalidArgumentException("La voce [{$label}] non ha una destinazione.");
        }

        if (is_string($url)) {
            $this->external($url);
            $link = $registry->external($label, $url);
        } else {
            $name = $this->routeName($route, $label);
            $link = $registry->link($label, fn (): string => route($name));
        }

        $link->position($bar)->order($this->order($item, $label));
        $icon = $this->icon($item, $label);

        if ($icon !== null) {
            $link->icon($icon);
        }

        $link->permission($this->permission($item, $label));
        $link->roles($this->roles($item, $label));
    }

    /**
     * Reject a group that also names a route or a URL.
     *
     * @param  array<string, mixed>  $item  Group definition.
     * @param  string  $label  Group label named in the exception.
     */
    private function rejectAddress(array $item, string $label): void
    {
        if (isset($item['route']) || isset($item['url']) || isset($item['screen'])) {
            throw new InvalidArgumentException("La voce [{$label}] non può avere figli e un indirizzo.");
        }
    }

    /**
     * Read a non-empty label.
     *
     * @param  array<string, mixed>  $item  Entry that must contain label.
     * @return string The label. A missing, empty, or non-string label throws InvalidArgumentException.
     */
    private function label(array $item): string
    {
        $label = $item['label'] ?? null;

        if (! is_string($label) || $label === '') {
            throw new InvalidArgumentException('Una voce di menu non ha etichetta.');
        }

        return $label;
    }

    /**
     * Read the sort number.
     *
     * @param  array<string, mixed>  $item  Entry whose order key is read. A missing key means 0.
     * @param  string  $label  Entry label named when the value is not an integer.
     * @return int The sort number.
     */
    private function order(array $item, string $label): int
    {
        if (! array_key_exists('order', $item)) {
            return 0;
        }

        if (! is_int($item['order'])) {
            throw new InvalidArgumentException("L'ordine di [{$label}] non è un intero.");
        }

        return $item['order'];
    }

    /**
     * Read an optional icon name.
     *
     * @param  array<string, mixed>  $item  Entry whose icon key is read.
     * @param  string  $label  Entry label named when the value is present and not a non-empty string.
     * @return string|null The icon name, or null when the key is absent or null.
     */
    private function icon(array $item, string $label): ?string
    {
        if (! array_key_exists('icon', $item) || $item['icon'] === null) {
            return null;
        }

        if (! is_string($item['icon']) || $item['icon'] === '') {
            throw new InvalidArgumentException("L'icona di [{$label}] non è un nome.");
        }

        return $item['icon'];
    }

    /**
     * Read an optional permission name.
     *
     * @param  array<string, mixed>  $item  Entry whose permission key is read.
     * @param  string  $label  Entry label named when the value is present and not a non-empty string.
     * @return string|null The permission name, or null when the key is absent or null.
     */
    private function permission(array $item, string $label): ?string
    {
        if (! array_key_exists('permission', $item) || $item['permission'] === null) {
            return null;
        }

        if (! is_string($item['permission']) || $item['permission'] === '') {
            throw new InvalidArgumentException("Il permesso di [{$label}] non è un nome.");
        }

        return $item['permission'];
    }

    /**
     * Read the role names.
     *
     * @param  array<string, mixed>  $item  Entry whose roles key is read. A missing key or null means no role constraint.
     * @param  string  $label  Entry label named when the value is not a list of non-empty strings. A single string is accepted as one role.
     * @return list<string> The role names.
     */
    private function roles(array $item, string $label): array
    {
        if (! array_key_exists('roles', $item) || $item['roles'] === null) {
            return [];
        }

        $roles = $item['roles'];

        if (is_string($roles)) {
            $roles = [$roles];
        }

        if (! is_array($roles) || ! array_is_list($roles)) {
            throw new InvalidArgumentException("I ruoli di [{$label}] non sono un elenco.");
        }

        $names = [];

        foreach ($roles as $role) {
            if (! is_string($role) || $role === '') {
                throw new InvalidArgumentException("Un ruolo di [{$label}] non è un nome.");
            }

            $names[] = $role;
        }

        return $names;
    }

    /**
     * Read a route name.
     *
     * @param  mixed  $route  Candidate route name.
     * @param  string  $label  Entry label named when the value is not a non-empty string.
     * @return string The route name.
     */
    private function routeName(mixed $route, string $label): string
    {
        if (! is_string($route) || $route === '') {
            throw new InvalidArgumentException("La rotta di [{$label}] non è un nome.");
        }

        return $route;
    }

    /**
     * Reject a URL that is not http or https.
     *
     * @param  string  $url  Candidate absolute URL.
     */
    private function external(string $url): void
    {
        if (preg_match('#^https?://#', $url) !== 1) {
            throw new InvalidArgumentException('Il link esterno vuole un URL http o https.');
        }
    }
}
