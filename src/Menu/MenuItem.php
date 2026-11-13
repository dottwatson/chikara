<?php

namespace Chikara\Menu;

use Chikara\Support\Authorizes;
use Closure;
use InvalidArgumentException;

class MenuItem
{
    public ?string $ability = null;

    /** @var list<MenuItem> */
    public array $children = [];

    private ?string $menu = null;

    private ?string $icon = null;

    public function __construct(
        public string $label,
        protected string|Closure|null $url = null,
    ) {}

    public static function make(string $label, string|Closure|null $url = null): self
    {
        return new self($label, $url);
    }

    public function can(?string $ability): self
    {
        $this->ability = $ability;

        return $this;
    }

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

    public function iconClass(): ?string
    {
        if ($this->icon === null) {
            return null;
        }

        return 'ti ti-'.$this->icon;
    }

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

    public function url(): ?string
    {
        if ($this->url instanceof Closure) {
            return (string) ($this->url)();
        }

        return $this->url;
    }

    public function visible(): bool
    {
        if (! Authorizes::can($this->ability)) {
            return false;
        }

        if ($this->children === []) {
            return $this->url() !== null;
        }

        foreach ($this->children as $child) {
            if ($child->visible()) {
                return true;
            }
        }

        return false;
    }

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

    public function assign(string $menu): void
    {
        $this->assertCanJoin($menu);
        $this->menu = $menu;

        foreach ($this->children as $child) {
            $child->assign($menu);
        }
    }

    public function release(): void
    {
        $this->menu = null;

        foreach ($this->children as $child) {
            $child->release();
        }
    }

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
