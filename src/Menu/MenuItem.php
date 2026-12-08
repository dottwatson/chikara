<?php

namespace Chikara\Menu;

use Chikara\Entities\AbilityChecker;
use Closure;
use InvalidArgumentException;

/**
 * One menu entry: label, URL, ability, icon, children, and sort numbers.
 *
 * The URL may be a string or a closure evaluated at render time. can() stores a named ability;
 * null means no extra ability. when() stores a callback that must return exactly true or the item
 * is hidden. visible() also hides an item with no URL and no visible child. current() is true when
 * the item URL path equals the current request path. branchCurrent() is true when this item or a
 * visible descendant is current. assign() records which menu name the item belongs to and rejects
 * a second, different name. release() clears that name. children() replaces the child list.
 */
class MenuItem
{
    public ?string $ability = null;

    /** @var list<MenuItem> */
    public array $children = [];

    private ?string $menu = null;

    private ?string $icon = null;

    private ?Closure $when = null;

    public int $order = 0;

    public int $sequence = 0;

    /**
     * Store the label and the optional URL.
     *
     * @param  string  $label  Text of the entry.
     * @param  string|Closure|null  $url  URL string, a closure that returns the URL, or null for a group that only holds children.
     * @return void
     */
    public function __construct(
        public string $label,
        protected string|Closure|null $url = null,
    ) {}

    /**
     * Build an item.
     *
     * @param  string  $label  Text of the entry.
     * @param  string|Closure|null  $url  URL string, a closure, or null. Defaults to null.
     * @return self The new item.
     */
    public static function make(string $label, string|Closure|null $url = null): self
    {
        return new self($label, $url);
    }

    /**
     * Store the named ability that gates this item.
     *
     * @param  string|null  $ability  Ability passed to AbilityChecker. Null means no extra ability.
     * @return self This item.
     */
    public function can(?string $ability): self
    {
        $this->ability = $ability;

        return $this;
    }

    /**
     * Store an extra visibility callback.
     *
     * @param  Closure  $callback  Called with no arguments from visible(). The item stays visible only when the return value is exactly true.
     * @return self This item.
     */
    public function when(Closure $callback): self
    {
        $this->when = $callback;

        return $this;
    }

    /**
     * Store a Tabler icon name.
     *
     * @param  string  $name  Raw icon name. A leading "ti" is stripped. An empty or invalid name throws InvalidArgumentException.
     * @return self This item.
     */
    public function icon(string $name): self
    {
        $name = strtolower(trim($name));
        $name = preg_replace('/^(?:ti[\s-]+)+/', '', $name) ?? '';

        if ($name === '' || preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $name) !== 1) {
            throw new InvalidArgumentException('Nome di icona Tabler non valido.');
        }

        $this->icon = $name;

        return $this;
    }

    /**
     * Return the CSS class for the stored icon.
     *
     * @return string|null "ti ti-{name}", or null when no icon was set.
     */
    public function iconClass(): ?string
    {
        if ($this->icon === null) {
            return null;
        }

        return 'ti ti-'.$this->icon;
    }

    /**
     * Replace the child list.
     *
     * @param  self  ...$items  The new children. When this item is already assigned to a menu, each child must be free to join that menu and is then assigned to it.
     * @return self This item.
     */
    public function children(self ...$items): self
    {
        if ($this->menu !== null) {
            foreach ($items as $item) {
                $item->assertCanJoin($this->menu);
            }

            foreach ($items as $item) {
                $item->assign($this->menu);
            }
        }

        $this->children = $items;

        return $this;
    }

    /**
     * Resolve the URL.
     *
     * @return string|null The string URL, the closure result cast to string, or null when no URL was set.
     */
    public function url(): ?string
    {
        if ($this->url instanceof Closure) {
            return (string) ($this->url)();
        }

        return $this->url;
    }

    /**
     * Decide whether this item is shown.
     *
     * @return bool False when the when() callback does not return true, when the ability is denied, when a leaf has no URL, or when a parent has no visible child.
     */
    public function visible(): bool
    {
        if ($this->when !== null && ($this->when)() !== true) {
            return false;
        }

        if (! app(AbilityChecker::class)->allows($this->ability)) {
            return false;
        }

        if ($this->children === []) {
            return $this->url !== null && $this->url !== '';
        }

        foreach ($this->children as $child) {
            if ($child->visible()) {
                return true;
            }
        }

        return false;
    }

    /**
     * Compare this item's URL path with the current request path.
     *
     * @return bool True when both paths are equal after normalizing slashes. False when the URL is missing or has no path.
     */
    public function current(): bool
    {
        $url = $this->url();

        if (! is_string($url) || $url === '') {
            return false;
        }

        $path = parse_url($url, PHP_URL_PATH);

        if (! is_string($path)) {
            return false;
        }

        return rtrim('/'.ltrim($path, '/'), '/') === rtrim('/'.ltrim(request()->path(), '/'), '/');
    }

    /**
     * Report whether this item or a visible descendant matches the current path.
     *
     * @return bool True when current() is true or a visible child reports itself current.
     */
    public function branchCurrent(): bool
    {
        if ($this->current()) {
            return true;
        }

        foreach ($this->children as $child) {
            if ($child->visible() && $child->branchCurrent()) {
                return true;
            }
        }

        return false;
    }

    /**
     * Record the menu name on this item and on its children.
     *
     * @param  string  $menu  Menu name. A different name already stored on this item or a child throws InvalidArgumentException.
     */
    public function assign(string $menu): void
    {
        $this->assertCanJoin($menu);
        $this->menu = $menu;

        foreach ($this->children as $child) {
            $child->assign($menu);
        }
    }

    /**
     * Clear the menu name on this item and on its children.
     */
    public function release(): void
    {
        $this->menu = null;

        foreach ($this->children as $child) {
            $child->release();
        }
    }

    /**
     * Reject the item when it already belongs to another menu name.
     *
     * @param  string  $menu  Menu name this item is about to join.
     * @return void Throws InvalidArgumentException when this item or a child is already assigned to a different name.
     */
    public function assertCanJoin(string $menu): void
    {
        if ($this->menu !== null && $this->menu !== $menu) {
            throw new InvalidArgumentException('La voce appartiene già all\'altro menu.');
        }

        foreach ($this->children as $child) {
            $child->assertCanJoin($menu);
        }
    }
}
