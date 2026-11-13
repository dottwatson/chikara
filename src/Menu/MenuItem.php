<?php

namespace Chikara\Menu;

use Chikara\Support\Authorizes;
use Closure;

class MenuItem
{
    public ?string $ability = null;

    /** @var list<MenuItem> */
    public array $children = [];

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

    public function children(self ...$items): self
    {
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
}
