<?php

namespace Chikara\Entities;

use Chikara\EntityAttachment;
use Chikara\EntityDefinition;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\HtmlString;
use InvalidArgumentException;

/**
 * Tree of nodes that describe an entity form layout.
 *
 * The node kinds are build, tabs, tab, col, row, section, field, html, alert, and attachment. The static
 * methods build the tree. An array of field names is one inline row. placed() binds blueprint
 * attributes to the named fields and appends attributes the tree did not name. markup() resolves
 * the body of an html or alert node for one model.
 */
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

    public const string Attachment = 'attachment';

    /**
     * Store one layout node.
     *
     * The constructor is private. Kind is one of the class kind constants. Field nodes carry an
     * attribute. Html and alert nodes carry a body, and alert also carries an alert type.
     *
     * @param  string  $kind  Node kind: build, tabs, tab, col, row, section, field, html, or alert.
     * @param  string|null  $title  Tab or section title. Null for the other kinds. Defaults to null.
     * @param  list<string|list<string>|self>  $children  Nested field names, inline rows, or child nodes. Defaults to an empty list.
     * @param  EntityBlueprintAttribute|null  $attribute  Attribute bound to a field node. Defaults to null.
     * @param  string|HtmlString|Closure|null  $body  Html or alert body. A Closure is later called with the model and must return a string or HtmlString. Defaults to null.
     * @param  string|null  $alertType  Alert type info, warning, danger, or success. Defaults to null.
     * @param  class-string<EntityAttachment>|null  $attachment  Slot class of an attachment node. Defaults to null.
     * @return void
     */
    private function __construct(
        public string $kind,
        public ?string $title = null,
        public array $children = [],
        public ?EntityBlueprintAttribute $attribute = null,
        public string|HtmlString|Closure|null $body = null,
        public ?string $alertType = null,
        public ?string $attachment = null,
    ) {}

    /**
     * Make the root build node from the given children.
     *
     * @param  string|array|self  ...$children  Field names, lists of field names, or child nodes. Each list must be a non-empty list of strings, or names() throws InvalidArgumentException.
     * @return self A build node.
     */
    public static function build(string|array|self ...$children): self
    {
        return new self(self::Build, null, self::vertical($children));
    }

    /**
     * Make a tabs node from tab nodes.
     *
     * @param  mixed  ...$tabs  Intended tab nodes. Throws InvalidArgumentException when any argument is not a layout node of kind tab.
     * @return self A tabs node whose children are the given tabs.
     */
    public static function tabs(mixed ...$tabs): self
    {
        foreach ($tabs as $tab) {
            if (! $tab instanceof self || $tab->kind !== self::Tab) {
                throw new InvalidArgumentException('tabs riceve solo schede.');
            }
        }

        return new self(self::Tabs, null, $tabs);
    }

    /**
     * Make one tab.
     *
     * @param  string  $name  Tab title. Throws InvalidArgumentException when the trimmed title is empty.
     * @param  string|array|self  ...$children  Field names, lists of field names, or child nodes. A list that is empty, associative, or not all strings throws InvalidArgumentException.
     * @return self A tab node titled with the given name.
     */
    public static function tab(string $name, string|array|self ...$children): self
    {
        if (trim($name) === '') {
            throw new InvalidArgumentException('Il titolo della scheda non può essere vuoto.');
        }

        return new self(self::Tab, $name, self::vertical($children));
    }

    /**
     * Make a column node from the given children.
     *
     * @param  string|array|self  ...$children  Field names, lists of field names, or child nodes. A list that is empty, associative, or not all strings throws InvalidArgumentException.
     * @return self A column node.
     */
    public static function col(string|array|self ...$children): self
    {
        return new self(self::Col, null, self::vertical($children));
    }

    /**
     * Make a row node.
     *
     * String and layout children are kept. Each array child becomes a list of field names through
     * names(), so an empty, associative, or non-string list throws InvalidArgumentException.
     *
     * @param  string|array|self  ...$children  Field names, lists of field names, or child nodes.
     * @return self A row node.
     */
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

    /**
     * Make a section.
     *
     * @param  string  $name  Section title. Throws InvalidArgumentException when the trimmed title is empty.
     * @param  string|array|self  ...$children  Field names, lists of field names, or child nodes. A list that is empty, associative, or not all strings throws InvalidArgumentException.
     * @return self A section node titled with the given name.
     */
    public static function section(string $name, string|array|self ...$children): self
    {
        if (trim($name) === '') {
            throw new InvalidArgumentException('Il titolo della sezione non può essere vuoto.');
        }

        return new self(self::Section, $name, self::vertical($children));
    }

    /**
     * Make an html node.
     *
     * A string or HtmlString that trims to empty throws InvalidArgumentException. A Closure is stored
     * without being called.
     *
     * @param  string|HtmlString|Closure  $content  Body rendered later by markup().
     * @return self An html node.
     */
    public static function html(string|HtmlString|Closure $content): self
    {
        return new self(self::Html, body: self::guard($content));
    }

    /**
     * Make an alert node.
     *
     * @param  string  $type  One of info, warning, danger, and success. Any other type throws InvalidArgumentException.
     * @param  string|HtmlString|Closure  $content  Body rendered later by markup(). A string or HtmlString that trims to empty throws InvalidArgumentException. A Closure is stored without being called.
     * @return self An alert node of the given type.
     */
    public static function alert(string $type, string|HtmlString|Closure $content): self
    {
        if (! in_array($type, ['info', 'warning', 'danger', 'success'], true)) {
            throw new InvalidArgumentException("Il tipo di avviso «{$type}» non è ammesso.");
        }

        return new self(self::Alert, body: self::guard($content), alertType: $type);
    }

    /**
     * Make an attachment node.
     *
     * The class must be an EntityAttachment. Whether the definition declares it is checked by
     * bind(), when the layout is tied to that definition.
     *
     * @param  class-string<EntityAttachment>  $class  Slot class. A class that is not an attachment throws InvalidArgumentException.
     * @return self An attachment node.
     */
    public static function attachment(string $class): self
    {
        if (! is_a($class, EntityAttachment::class, true)) {
            throw new InvalidArgumentException('Il nodo allegato vuole una classe di allegato.');
        }

        return new self(self::Attachment, attachment: $class);
    }

    /**
     * Reject an attachment node whose class is not declared on the definition.
     *
     * Declared slots are resolved first, so a slot that does not belong to the model fails here too.
     *
     * @param  EntityDefinition  $definition  Definition this layout is being tied to.
     */
    public function bind(EntityDefinition $definition): void
    {
        $declared = $definition->attachments();
        $definition->attachmentTypes();
        $this->each(function (self $node) use ($declared): void {
            if ($node->kind !== self::Attachment) {
                return;
            }

            if (! in_array($node->attachment, $declared, true)) {
                throw new InvalidArgumentException("L'allegato [{$node->attachment}] non è dichiarato.");
            }
        });
    }

    /**
     * List the attachment classes placed in this tree.
     *
     * @return list<class-string<EntityAttachment>> Classes in tree order.
     */
    public function attachmentClasses(): array
    {
        $classes = [];
        $this->each(function (self $node) use (&$classes): void {
            if ($node->kind === self::Attachment && is_string($node->attachment)) {
                $classes[] = $node->attachment;
            }
        });

        return $classes;
    }

    /**
     * Visit this node and every nested layout node.
     *
     * @param  Closure(self): void  $visit  Callback invoked with each node.
     */
    private function each(Closure $visit): void
    {
        $visit($this);

        foreach ($this->children as $child) {
            if ($child instanceof self) {
                $child->each($visit);
            }
        }
    }

    /**
     * Bind attributes to the named fields and append attributes this tree did not use.
     *
     * Attributes are indexed by name, and the first attribute for a name wins. The tree is walked from
     * the root. Html and alert nodes stay as they are. Named fields become field nodes and are marked
     * used. A name that is blank, already used, or absent from the attributes is dropped. Tabs that
     * follow one another in a stacked list are wrapped in one tabs node. An empty column, an empty
     * row, or an empty nested build is dropped. A root build also receives a field node for every
     * attribute still unused. When this node is not a build and some attributes are still unused, the
     * result is a new build containing the placed node, when there is one, followed by those fields. A
     * null placement becomes an empty build.
     *
     * @param  array<array-key, EntityBlueprintAttribute>  $attributes  Attributes available to claim, in the order unused ones are appended.
     * @return self The placed tree.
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

    /**
     * Resolve this node's body to an HTML string for one model.
     *
     * A Closure body is called with the model. An HtmlString is converted with toHtml(). The result
     * must be a string, and a string that trims to empty is rejected.
     *
     * @param  Model|null  $model  Model passed to a Closure body. Null is allowed.
     * @return string The HTML body. Throws InvalidArgumentException when the resolved body is not a string or trims to empty.
     */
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
     * Normalize children that stack rather than sit in an explicit row.
     *
     * Array children become lists of field names. String and layout children are unchanged.
     *
     * @param  list<string|array<mixed>|self>  $children  Children from build(), col(), tab(), or section(). An array child that is empty, associative, or not all strings throws InvalidArgumentException.
     * @return list<string|list<string>|self> The normalized children.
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
     * Require a non-empty list of field-name strings.
     *
     * @param  array<mixed>  $fields  Candidate inline row. Throws InvalidArgumentException when it is empty, is not a list, or contains a value that is not a string.
     * @return list<string> The field names, unchanged.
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
     * Place this node against the available attributes.
     *
     * Html and alert nodes are returned as the same instance. A row is placed by placeRow(). Tabs are
     * placed child by child, and only children that are layout nodes and that still place to a node
     * are kept; the title is not copied. A tab or section keeps its title and places its children
     * vertically. A build or column places its children vertically. A root build then appends the
     * unused attributes. An empty column, or an empty build that is not the root, returns null. Any
     * other empty or non-empty build or column returns a new node of the same kind with no title.
     *
     * @param  array<string, EntityBlueprintAttribute>  $available  Attributes keyed by name.
     * @param  array<string, true>  $used  Names already claimed. Newly claimed names are set to true on this array.
     * @param  bool  $root  True only for the node on which placed() started. True lets a build append unused attributes and keeps an empty root build.
     * @return self|null The placed node, or null when this node collapsed to nothing.
     */
    private function placeWithin(array $available, array &$used, bool $root): ?self
    {
        if ($this->kind === self::Html || $this->kind === self::Alert || $this->kind === self::Attachment) {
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
     * Place stacked children and wrap consecutive tabs in one tabs node.
     *
     * A run of tab children is placed and emitted as one tabs node. A non-tab child ends the current
     * run. Other children are placed with placeChild(), and null results are omitted.
     *
     * @param  list<string|list<string>|self>  $children  Normalized stacked children.
     * @param  array<string, EntityBlueprintAttribute>  $available  Attributes keyed by name.
     * @param  array<string, true>  $used  Names already claimed. This array is updated as fields are claimed.
     * @return list<self> Placed nodes, with tab runs replaced by tabs nodes.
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
     * Place a row's children and drop columns that place to nothing.
     *
     * @param  array<string, EntityBlueprintAttribute>  $available  Attributes keyed by name.
     * @param  array<string, true>  $used  Names already claimed. This array is updated as fields are claimed.
     * @return self|null A row of the surviving columns, or null when every column was dropped.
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
     * Place one child name, inline row, or nested node.
     *
     * A string claims that field. A list claims each string name and returns a row of the fields that
     * were claimed; non-strings in the list are skipped, and no claimed fields returns null. A nested
     * layout is placed with root false. Any other value returns null.
     *
     * @param  mixed  $child  One normalized child.
     * @param  array<string, EntityBlueprintAttribute>  $available  Attributes keyed by name.
     * @param  array<string, true>  $used  Names already claimed. This array is updated when a field is claimed.
     * @return self|null The placed field, row, or nested node, or null when nothing was claimed.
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
     * Claim one attribute name and return its field node.
     *
     * The name is trimmed. An empty name, a name already present in the used map, or a name missing
     * from the available map returns null and does not change the used map. Otherwise the name is
     * marked used.
     *
     * @param  string  $name  Field name from the layout.
     * @param  array<string, EntityBlueprintAttribute>  $available  Attributes keyed by name.
     * @param  array<string, true>  $used  Names already claimed. The claimed name is set to true.
     * @return self|null A field node holding the attribute, or null when the name cannot be claimed.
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
     * Turn every still-unused attribute into a field node and mark it used.
     *
     * @param  array<string, EntityBlueprintAttribute>  $available  Attributes keyed by name, walked in array order.
     * @param  array<string, true>  $used  Names already claimed. Each appended name is set to true.
     * @return list<self> Field nodes for the attributes that were unused.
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

    /**
     * Reject a blank html or alert body that is not a Closure.
     *
     * A string is checked directly. An HtmlString is checked through toHtml(). A Closure is returned
     * without being called, so markup() checks it later.
     *
     * @param  string|HtmlString|Closure  $content  Body passed to html() or alert(). Throws InvalidArgumentException when a non-closure body trims to empty.
     * @return string|HtmlString|Closure The same body.
     */
    private static function guard(string|HtmlString|Closure $content): string|HtmlString|Closure
    {
        if (! $content instanceof Closure) {
            $text = $content instanceof HtmlString ? $content->toHtml() : $content;
            self::rejectBlank($text);
        }

        return $content;
    }

    /**
     * Reject body text that trims to an empty string.
     *
     * @param  string  $text  Body text, including the raw HtmlString conversion.
     * @return void Throws InvalidArgumentException when the trimmed text is empty.
     */
    private static function rejectBlank(string $text): void
    {
        if (trim($text) === '') {
            throw new InvalidArgumentException("Il contenuto «{$text}» non è ammesso.");
        }
    }
}
