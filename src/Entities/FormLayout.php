<?php

namespace Chikara\Entities;

use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\HtmlString;
use InvalidArgumentException;

final class FormLayout
{
    public const string Build = 'build';

    public const string Tabs = 'tabs';

    public const string Tab = 'tab';

    public const string Col = 'col';

    public const string Row = 'row';

    public const string Section = 'section';

    public const string Field = 'field';

    public const string Html = 'html';

    public const string Alert = 'alert';

    /**
     * @param  list<string|list<string>|self>  $children
     * @param  string|HtmlString|Closure(Model|null): (string|HtmlString)|null  $body
     */
    private function __construct(
        public string $kind,
        public ?string $title = null,
        public array $children = [],
        public ?EntityBlueprintAttribute $attribute = null,
        public string|HtmlString|Closure|null $body = null,
        public ?string $alertType = null,
    ) {}

    public static function build(string|array|self ...$children): self
    {
        return new self(self::Build, null, self::vertical($children));
    }

    public static function tabs(mixed ...$tabs): self
    {
        foreach ($tabs as $tab) {
            if (! $tab instanceof self || $tab->kind !== self::Tab) {
                throw new InvalidArgumentException('tabs riceve solo schede.');
            }
        }

        return new self(self::Tabs, null, $tabs);
    }

    public static function tab(string $name, string|array|self ...$children): self
    {
        if (trim($name) === '') {
            throw new InvalidArgumentException('Il titolo della scheda non può essere vuoto.');
        }

        return new self(self::Tab, $name, self::vertical($children));
    }

    public static function col(string|array|self ...$children): self
    {
        return new self(self::Col, null, self::vertical($children));
    }

    public static function row(string|array|self ...$children): self
    {
        $columns = [];

        foreach ($children as $child) {
            if (is_array($child)) {
                $columns[] = self::names($child);

                continue;
            }

            $columns[] = $child;
        }

        return new self(self::Row, null, $columns);
    }

    public static function section(string $name, string|array|self ...$children): self
    {
        if (trim($name) === '') {
            throw new InvalidArgumentException('Il titolo della sezione non può essere vuoto.');
        }

        return new self(self::Section, $name, self::vertical($children));
    }

    public static function html(string|HtmlString|Closure $content): self
    {
        return new self(self::Html, body: self::guard($content));
    }

    public static function alert(string $type, string|HtmlString|Closure $content): self
    {
        if (! in_array($type, ['info', 'warning', 'danger', 'success'], true)) {
            throw new InvalidArgumentException("Il tipo di avviso «{$type}» non è ammesso.");
        }

        return new self(self::Alert, body: self::guard($content), alertType: $type);
    }

    /**
     * @param  array<array-key, EntityBlueprintAttribute>  $attributes
     */
    public function placed(array $attributes): self
    {
        /** @var array<string, EntityBlueprintAttribute> $available */
        $available = [];

        foreach ($attributes as $attribute) {
            if (! isset($available[$attribute->name])) {
                $available[$attribute->name] = $attribute;
            }
        }

        /** @var array<string, true> $used */
        $used = [];
        $placed = $this->placeWithin($available, $used, true);

        if ($this->kind !== self::Build) {
            $missing = $this->remaining($available, $used);

            if ($missing !== []) {
                $children = [];

                if ($placed instanceof self) {
                    $children[] = $placed;
                }

                array_push($children, ...$missing);

                return new self(self::Build, null, $children);
            }
        }

        return $placed ?? new self(self::Build, null, []);
    }

    public function markup(?Model $model): string
    {
        $content = $this->body;

        if ($content instanceof Closure) {
            $content = $content($model);
        }

        if ($content instanceof HtmlString) {
            $content = $content->toHtml();
        }

        if (! is_string($content)) {
            throw new InvalidArgumentException(
                'Il contenuto deve essere una stringa o un HtmlString, ricevuto '.get_debug_type($content).'.',
            );
        }

        self::rejectBlank($content);

        return $content;
    }

    /**
     * @param  list<string|array<mixed>|self>  $children
     * @return list<string|list<string>|self>
     */
    private static function vertical(array $children): array
    {
        $normalized = [];

        foreach ($children as $child) {
            if (is_array($child)) {
                $normalized[] = self::names($child);

                continue;
            }

            $normalized[] = $child;
        }

        return $normalized;
    }

    /**
     * @param  array<mixed>  $fields
     * @return list<string>
     */
    private static function names(array $fields): array
    {
        if ($fields === [] || ! array_is_list($fields)) {
            throw new InvalidArgumentException('Una riga in linea è una lista di nomi di campo.');
        }

        $names = [];

        foreach ($fields as $field) {
            if (! is_string($field)) {
                throw new InvalidArgumentException('Una riga in linea contiene solo nomi di campo.');
            }

            $names[] = $field;
        }

        return $names;
    }

    /**
     * @param  array<string, EntityBlueprintAttribute>  $available
     * @param  array<string, true>  $used
     */
    private function placeWithin(array $available, array &$used, bool $root): ?self
    {
        if ($this->kind === self::Html || $this->kind === self::Alert) {
            return $this;
        }

        if ($this->kind === self::Row) {
            return $this->placeRow($available, $used);
        }

        if ($this->kind === self::Tabs) {
            $tabs = [];

            foreach ($this->children as $child) {
                if (! $child instanceof self) {
                    continue;
                }

                $tab = $child->placeWithin($available, $used, false);

                if ($tab instanceof self) {
                    $tabs[] = $tab;
                }
            }

            return new self(self::Tabs, null, $tabs);
        }

        if ($this->kind === self::Tab) {
            return new self(self::Tab, $this->title, $this->placeVertical($this->children, $available, $used));
        }

        if ($this->kind === self::Section) {
            return new self(self::Section, $this->title, $this->placeVertical($this->children, $available, $used));
        }

        $children = $this->placeVertical($this->children, $available, $used);

        if ($root && $this->kind === self::Build) {
            array_push($children, ...$this->remaining($available, $used));
        }

        if ($children === [] && ($this->kind === self::Col || ($this->kind === self::Build && ! $root))) {
            return null;
        }

        return new self($this->kind, null, $children);
    }

    /**
     * @param  list<string|list<string>|self>  $children
     * @param  array<string, EntityBlueprintAttribute>  $available
     * @param  array<string, true>  $used
     * @return list<self>
     */
    private function placeVertical(array $children, array $available, array &$used): array
    {
        $placed = [];
        $tabs = [];

        $flush = function () use (&$placed, &$tabs): void {
            if ($tabs === []) {
                return;
            }

            $placed[] = new self(self::Tabs, null, $tabs);
            $tabs = [];
        };

        foreach ($children as $child) {
            if ($child instanceof self && $child->kind === self::Tab) {
                $tab = $child->placeWithin($available, $used, false);

                if ($tab instanceof self) {
                    $tabs[] = $tab;
                }

                continue;
            }

            $flush();

            $node = $this->placeChild($child, $available, $used);

            if ($node instanceof self) {
                $placed[] = $node;
            }
        }

        $flush();

        return $placed;
    }

    /**
     * @param  array<string, EntityBlueprintAttribute>  $available
     * @param  array<string, true>  $used
     */
    private function placeRow(array $available, array &$used): ?self
    {
        $columns = [];

        foreach ($this->children as $child) {
            $column = $this->placeChild($child, $available, $used);

            if ($column instanceof self) {
                $columns[] = $column;
            }
        }

        if ($columns === []) {
            return null;
        }

        return new self(self::Row, null, $columns);
    }

    /**
     * @param  array<string, EntityBlueprintAttribute>  $available
     * @param  array<string, true>  $used
     */
    private function placeChild(mixed $child, array $available, array &$used): ?self
    {
        if (is_string($child)) {
            return $this->claim($child, $available, $used);
        }

        if (is_array($child)) {
            $fields = [];

            foreach ($child as $name) {
                if (! is_string($name)) {
                    continue;
                }

                $field = $this->claim($name, $available, $used);

                if ($field instanceof self) {
                    $fields[] = $field;
                }
            }

            if ($fields === []) {
                return null;
            }

            return new self(self::Row, null, $fields);
        }

        if ($child instanceof self) {
            return $child->placeWithin($available, $used, false);
        }

        return null;
    }

    /**
     * @param  array<string, EntityBlueprintAttribute>  $available
     * @param  array<string, true>  $used
     */
    private function claim(string $name, array $available, array &$used): ?self
    {
        $name = trim($name);

        if ($name === '' || isset($used[$name]) || ! isset($available[$name])) {
            return null;
        }

        $used[$name] = true;

        return new self(self::Field, null, [], $available[$name]);
    }

    /**
     * @param  array<string, EntityBlueprintAttribute>  $available
     * @param  array<string, true>  $used
     * @return list<self>
     */
    private function remaining(array $available, array &$used): array
    {
        $fields = [];

        foreach ($available as $name => $attribute) {
            if (isset($used[$name])) {
                continue;
            }

            $used[$name] = true;
            $fields[] = new self(self::Field, null, [], $attribute);
        }

        return $fields;
    }

    private static function guard(string|HtmlString|Closure $content): string|HtmlString|Closure
    {
        if (! $content instanceof Closure) {
            $text = $content instanceof HtmlString ? $content->toHtml() : $content;
            self::rejectBlank($text);
        }

        return $content;
    }

    private static function rejectBlank(string $text): void
    {
        if (trim($text) === '') {
            throw new InvalidArgumentException("Il contenuto «{$text}» non è ammesso.");
        }
    }
}
