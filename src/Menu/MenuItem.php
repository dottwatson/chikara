<?php

namespace Chikara\Menu;

use Chikara\Support\Allowable;
use Closure;
use InvalidArgumentException;

/**
 * One menu entry: label, URL, ability, icon, children, and sort numbers.
 *
 * The URL may be a string or a closure evaluated at render time. can() stores a named ability;
 * null means no extra ability. when() stores a callback that must return exactly true or the item
 * is hidden. visible() also hides an item with no URL and no visible child. A divider is neither a
 * link nor a group: divider() marks it, visible() keeps it as a candidate, and it does not keep a
 * parent visible. present() is what the bars draw: it drops hidden items, then dividers that sit
 * first, last, or against another divider. Of two adjacent dividers the later one stays, because
 * it introduces the block that follows. current() is true when the item URL path equals the
 * current request path. branchCurrent() is true when this item or a visible descendant is current.
 * assign() records which menu name the item belongs to and rejects a second, different name.
 * release() clears that name. children() replaces the child list.
 */
class MenuItem
{
    use Allowable;

    public ?string $ability = null;

    /** @var list<MenuItem> */
    public array $children = [];

    private ?string $menu = null;

    private ?string $icon = null;

    private ?Closure $when = null;

    private bool $divider = false;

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
     * Build a divider.
     *
     * A null caption is a plain rule. A string is the section title, stored as the label.
     * An empty or whitespace-only string throws InvalidArgumentException.
     *
     * @param  string|null  $caption  Section title, or null for a rule with no text.
     * @return self The new divider.
     */
    public static function divider(?string $caption = null): self
    {
        if ($caption !== null) {
            $caption = trim($caption);

            if ($caption === '') {
                throw new InvalidArgumentException('Il divider vuole true o un titolo.');
            }
        }

        $item = new self($caption ?? '');
        $item->divider = true;

        return $item;
    }

    /**
     * Report whether this item is a divider.
     *
     * @return bool True when divider() built this item.
     */
    public function isDivider(): bool
    {
        return $this->divider;
    }

    /**
     * Keep the items a bar should draw.
     *
     * Hidden items drop out first. A divider then drops when it would be first, last, or next to
     * another divider. Two adjacent dividers collapse to the later one.
     *
     * @param  list<self>  $items  Items in menu order.
     * @return list<self> The items to render, still in menu order.
     */
    public static function present(array $items): array
    {
        $visible = [];

        foreach ($items as $item) {
            if ($item->visible()) {
                $visible[] = $item;
            }
        }

        $shown = [];

        foreach ($visible as $item) {
            if (! $item->divider) {
                $shown[] = $item;

                continue;
            }

            if ($shown === []) {
                continue;
            }

            $previous = $shown[array_key_last($shown)];

            if ($previous->divider) {
                $shown[array_key_last($shown)] = $item;

                continue;
            }

            $shown[] = $item;
        }

        while ($shown !== [] && $shown[array_key_last($shown)]->divider) {
            array_pop($shown);
        }

        return $shown;
    }

    /**
     * Store the named ability that gates this item.
     *
     * @param  string|null  $ability  Ability passed to allowAny(). Null means no extra ability.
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
     * @return bool True for a divider. False when the when() callback does not return true, when the ability is denied, when a leaf has no URL, or when a parent has no visible child that is not a divider.
     */
    public function visible(): bool
    {
        if ($this->divider) {
            return true;
        }

        if ($this->when !== null && ($this->when)() !== true) {
            return false;
        }

        if ($this->ability !== null && $this->ability !== '' && ! $this->allowAny(permissions: $this->ability)) {
            return false;
        }

        if ($this->children === []) {
            return $this->url !== null && $this->url !== '';
        }

        foreach ($this->children as $child) {
            if ($child->divider) {
                continue;
            }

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
