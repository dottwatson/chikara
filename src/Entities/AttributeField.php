<?php

namespace Chikara\Entities;

use Chikara\EntityDefinition;
use Chikara\Support\LikePattern;
use Closure;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\HtmlString;
use InvalidArgumentException;

/**
 * Form field bound to one blueprint attribute.
 *
 * It keeps the control type, caption, hint, settings, and HTML attributes. It also renders those
 * attributes, decides whether an empty value is allowed, and loads the related-model choices for a
 * foreign key.
 */
final class AttributeField
{
    private const ATTRIBUTE_NAME = '/^[A-Za-z_:][A-Za-z0-9_.:-]*$/';

    /** @var list<string> */
    private const RESERVED_ATTRIBUTES = ['name', 'id', 'value', 'type', 'checked'];

    /** @var list<string> */
    private const PLACED_CLASSES = ['group_class', 'label_class'];

    /**
     * checked is reserved and is rejected before this list.
     *
     * @var list<string>
     */
    private const BOOLEAN_ATTRIBUTES = [
        'required',
        'disabled',
        'readonly',
        'multiple',
        'hidden',
        'autofocus',
        'checked',
        'selected',
    ];

    public ?string $label = null;

    public ?string $hint = null;

    /** @var array<string, mixed> */
    public array $settings = [];

    public bool $required = false;

    public bool $disabled = false;

    /** @var array<string, string|true|null> */
    private array $htmlAttributes = [];

    private bool $emptyOverridden = false;

    /**
     * Bind the field to an attribute and a non-empty control type.
     *
     * @param  EntityBlueprintAttribute  $attribute  Attribute this field edits. Its name is used in later exceptions.
     * @param  string  $type  Control type, also the suffix of the field view. An empty string throws InvalidArgumentException.
     * @return void
     */
    public function __construct(
        private EntityBlueprintAttribute $attribute,
        private string $type,
    ) {
        if ($type === '') {
            throw new InvalidArgumentException("Il tipo del campo di [{$attribute->name}] è vuoto.");
        }
    }

    /**
     * Return the blueprint attribute this field edits.
     *
     * @return EntityBlueprintAttribute The attribute given to the constructor.
     */
    public function attribute(): EntityBlueprintAttribute
    {
        return $this->attribute;
    }

    /**
     * Return the control type.
     *
     * @return string The type given to the constructor.
     */
    public function type(): string
    {
        return $this->type;
    }

    /**
     * Return the Blade view name for this control type.
     *
     * @return string chikara::form.fields. followed by the type.
     */
    public function view(): string
    {
        return 'chikara::form.fields.'.$this->type;
    }

    /**
     * Return the caption shown for the field.
     *
     * @return string The field label, otherwise the attribute label, otherwise the attribute name.
     */
    public function caption(): string
    {
        return $this->label ?? $this->attribute->label ?? $this->attribute->name;
    }

    /**
     * Set the field caption.
     *
     * @param  string  $label  Caption text. An empty string throws InvalidArgumentException.
     * @return self This field.
     */
    public function label(string $label): self
    {
        if ($label === '') {
            throw new InvalidArgumentException("L'etichetta di [{$this->attribute->name}] è vuota.");
        }

        $this->label = $label;

        return $this;
    }

    /**
     * Set or clear the hint stored for the control.
     *
     * @param  string|null  $hint  Hint text. Null clears it. No other check is applied.
     * @return self This field.
     */
    public function hint(?string $hint): self
    {
        $this->hint = $hint;

        return $this;
    }

    /**
     * Set the text or HTML printed before the control, or remove it.
     *
     * Null and an empty string remove the prefix setting. Any other string or Htmlable is stored.
     * prefixMarkup() later returns that content as markup.
     *
     * @param  string|Htmlable|null  $value  Prefix content. An empty string and null remove it.
     * @return self This field.
     */
    public function prefix(string|Htmlable|null $value): self
    {
        return $this->addon('prefix', $value);
    }

    /**
     * Set the text or HTML printed after the control, or remove it.
     *
     * Null and an empty string remove the suffix setting. Any other string or Htmlable is stored.
     * suffixMarkup() later returns that content as markup.
     *
     * @param  string|Htmlable|null  $value  Suffix content. An empty string and null remove it.
     * @return self This field.
     */
    public function suffix(string|Htmlable|null $value): self
    {
        return $this->addon('suffix', $value);
    }

    /**
     * Return the prefix markup stored for the control.
     *
     * @return string|null The Htmlable HTML or the stored string, or null when the prefix is missing, null, or an empty string. A value that is neither a string nor Htmlable throws InvalidArgumentException.
     */
    public function prefixMarkup(): ?string
    {
        return $this->addonMarkup('prefix');
    }

    /**
     * Return the suffix markup stored for the control.
     *
     * @return string|null The Htmlable HTML or the stored string, or null when the suffix is missing, null, or an empty string. A value that is neither a string nor Htmlable throws InvalidArgumentException.
     */
    public function suffixMarkup(): ?string
    {
        return $this->addonMarkup('suffix');
    }

    /**
     * Replace the field settings.
     *
     * @param  array<string, mixed>  $settings  New settings map. The previous settings array is discarded, including prefix, suffix, and other keys.
     * @return self This field.
     */
    public function settings(array $settings): self
    {
        $this->settings = $settings;

        return $this;
    }

    /**
     * Set one field setting.
     *
     * @param  string  $key  Setting name. An empty string throws InvalidArgumentException.
     * @param  mixed  $value  Value stored under that key. This method does not check the value type.
     * @return self This field.
     */
    public function setting(string $key, mixed $value): self
    {
        if ($key === '') {
            throw new InvalidArgumentException("L'impostazione di [{$this->attribute->name}] è vuota.");
        }

        $this->settings[$key] = $value;

        return $this;
    }

    /**
     * Set, flag, or remove one HTML attribute.
     *
     * The name must match the attribute-name pattern. name, id, value, type, and checked are reserved
     * and throw. group_class and label_class are stored through the placed-class rules: a string is
     * kept, and null, false, or an empty string removes the class. Boolean names accept only true,
     * false, or null; checked is reserved earlier, so it never reaches that check. True stores a flag.
     * False and null remove the attribute. Integers and floats are stored as decimal strings. Any
     * other non-string, including an array or object, throws.
     *
     * @param  string  $name  Attribute name. An empty, invalid, or reserved name throws InvalidArgumentException.
     * @param  mixed  $value  True by default, which sets a boolean attribute. A string, integer, or float replaces the value. Null and false remove it. An array or object throws, except that group_class and label_class reject every value other than a string, null, false, or an empty string.
     * @return self This field.
     */
    public function attr(string $name, mixed $value = true): self
    {
        if ($name === '') {
            throw new InvalidArgumentException("L'attributo di [{$this->attribute->name}] è vuoto.");
        }

        if (preg_match(self::ATTRIBUTE_NAME, $name) !== 1) {
            throw new InvalidArgumentException("L'attributo [{$name}] di [{$this->attribute->name}] non è valido.");
        }

        if (in_array($name, self::RESERVED_ATTRIBUTES, true)) {
            throw new InvalidArgumentException("L'attributo [{$name}] di [{$this->attribute->name}] è riservato.");
        }

        if (in_array($name, self::PLACED_CLASSES, true)) {
            return $this->placedClass($name, $value);
        }

        if (in_array($name, self::BOOLEAN_ATTRIBUTES, true) && $value !== true && $value !== false && $value !== null) {
            throw new InvalidArgumentException("L'attributo [{$name}] di [{$this->attribute->name}] accetta solo vero, falso o nullo.");
        }

        if ($value === null || $value === false) {
            $this->htmlAttributes[$name] = null;

            return $this;
        }

        if ($value === true) {
            $this->htmlAttributes[$name] = true;

            return $this;
        }

        if (is_int($value) || is_float($value)) {
            $this->htmlAttributes[$name] = (string) $value;

            return $this;
        }

        if (! is_string($value)) {
            throw new InvalidArgumentException("L'attributo [{$name}] di [{$this->attribute->name}] non è un valore scalare.");
        }

        $this->htmlAttributes[$name] = $value;

        return $this;
    }

    /**
     * Replace the HTML attributes with this map.
     *
     * The stored attributes are cleared first. Each pair is then applied through attr(), so the same
     * name, value, and rejection rules apply. An exception leaves the pairs already applied from this
     * call and drops whatever was stored before it.
     *
     * @param  array<array-key, mixed>  $attributes  Attribute names mapped to values. Integer keys are cast to strings before attr().
     * @return self This field.
     */
    public function attrs(array $attributes): self
    {
        $this->htmlAttributes = [];

        foreach ($attributes as $name => $value) {
            $this->attr((string) $name, $value);
        }

        return $this;
    }

    /**
     * Render the compiled HTML attributes as one escaped string.
     *
     * Boolean flags are rendered as the bare name. Every other value is rendered as name="value".
     * Names and values pass through e(). The parts are separated by spaces.
     *
     * @param  array<string, mixed>  $defaults  Attributes used until the field overrides them. Null and false are omitted. True stays a flag. Integers and floats become strings. A non-scalar value throws InvalidArgumentException.
     * @return HtmlString The attribute string, empty when nothing remains.
     */
    public function html(array $defaults): HtmlString
    {
        $parts = [];

        foreach ($this->compiledAttributes($defaults) as $name => $value) {
            $parts[] = $value === true
                ? e($name)
                : e($name).'="'.e($value).'"';
        }

        return new HtmlString(implode(' ', $parts));
    }

    /**
     * Merge the base label class with the stored label_class.
     *
     * Stored tokens that are already in the base are not repeated. A missing or non-string label_class
     * leaves the base tokens.
     *
     * @param  string  $base  Classes the view starts from.
     * @return string The combined class attribute. It can be empty when both sides have no tokens.
     */
    public function labelClass(string $base): string
    {
        return $this->mergedPlacedClass('label_class', $base);
    }

    /**
     * Merge the base group class with the stored group_class.
     *
     * Stored tokens that are already in the base are not repeated. A missing or non-string group_class
     * leaves the base tokens.
     *
     * @param  string  $base  Classes the view starts from.
     * @return string The combined class attribute. It can be empty when both sides have no tokens.
     */
    public function groupClass(string $base): string
    {
        return $this->mergedPlacedClass('group_class', $base);
    }

    /**
     * Report whether the compiled attributes include the required flag.
     *
     * @param  array<string, mixed>  $defaults  Defaults merged with the field attributes before the required key is read.
     * @return bool True when the compiled required attribute is boolean true.
     */
    public function showsRequired(array $defaults): bool
    {
        return ($this->compiledAttributes($defaults)['required'] ?? null) === true;
    }

    /**
     * Force the field to be required or optional.
     *
     * This marks the empty-value choice as overridden. allowsEmpty() then returns the opposite of this
     * flag instead of reading the attribute.
     *
     * @param  bool  $required  True by default, which stores required. False stores optional.
     * @return self This field.
     */
    public function required(bool $required = true): self
    {
        $this->emptyOverridden = true;
        $this->required = $required;

        return $this;
    }

    /**
     * Force whether an empty value is allowed.
     *
     * This marks the empty-value choice as overridden. The required flag is stored as the opposite of
     * this argument.
     *
     * @param  bool  $allow  True by default, which allows an empty value. False makes the field required.
     * @return self This field.
     */
    public function allowEmpty(bool $allow = true): self
    {
        $this->emptyOverridden = true;
        $this->required = ! $allow;

        return $this;
    }

    /**
     * Report whether an empty value is allowed.
     *
     * After required() or allowEmpty(), the result is the opposite of the required flag. Before either
     * call, the result is true when the attribute is nullable or already has a default.
     *
     * @return bool True when the field may be left empty.
     */
    public function allowsEmpty(): bool
    {
        if ($this->emptyOverridden) {
            return ! $this->required;
        }

        return $this->attribute->nullable || $this->attribute->hasDefault;
    }

    /**
     * Set the attribute default used when the field has no stored value.
     *
     * @param  mixed  $value  Default passed to the blueprint attribute. That call marks the attribute as having a default, including when the value is null.
     * @return self This field.
     */
    public function default(mixed $value): self
    {
        $this->attribute->default($value);

        return $this;
    }

    /**
     * Choose the value the field shows.
     *
     * When $stored is true, or the attribute has no default, the current value is returned, including
     * null. Otherwise the attribute default is returned.
     *
     * @param  mixed  $current  Value already on the record, or the candidate value when nothing is stored.
     * @param  bool  $stored  True when $current comes from an existing record and must be kept. Defaults to false.
     * @return mixed The current value, or the attribute default when the record is not stored and a default exists.
     */
    public function value(mixed $current, bool $stored = false): mixed
    {
        if ($stored || ! $this->attribute->hasDefault) {
            return $current;
        }

        return $this->attribute->default;
    }

    /**
     * Report whether required() or allowEmpty() has replaced the attribute empty rule.
     *
     * @return bool True after either of those calls.
     */
    public function emptyIsOverridden(): bool
    {
        return $this->emptyOverridden;
    }

    /**
     * Report whether the field accepts several values.
     *
     * A missing multiple setting returns false. The stored value must be a boolean.
     *
     * @return bool The multiple setting. A non-boolean setting throws InvalidArgumentException.
     */
    public function multiple(): bool
    {
        if (! array_key_exists('multiple', $this->settings)) {
            return false;
        }

        $multiple = $this->settings['multiple'];

        if (! is_bool($multiple)) {
            throw new InvalidArgumentException("L'impostazione multiple di [{$this->attribute->name}] non è un booleano.");
        }

        return $multiple;
    }

    /**
     * Return the request name of the control.
     *
     * @return string The attribute name, or that name with [] appended when multiple() is true. A non-boolean multiple setting throws.
     */
    public function inputName(): string
    {
        return $this->multiple()
            ? $this->attribute->name.'[]'
            : $this->attribute->name;
    }

    /**
     * Return how many columns the field spans.
     *
     * A missing cols setting returns 1. A present setting must be an integer of at least 1.
     *
     * @return int The column span. A non-integer or a value below 1 throws InvalidArgumentException.
     */
    public function columns(): int
    {
        if (! array_key_exists('cols', $this->settings)) {
            return 1;
        }

        $cols = $this->settings['cols'];

        if (! is_int($cols) || $cols < 1) {
            throw new InvalidArgumentException("L'impostazione cols di [{$this->attribute->name}] non è un intero positivo.");
        }

        return $cols;
    }

    /**
     * Return the choice map for a select-style field.
     *
     * The choices setting must exist, be an array, be non-empty, and not be a list. Every label must
     * be a string.
     *
     * @return array<int|string, string> Choice keys mapped to labels. A missing, empty, list, non-array, or non-string label throws InvalidArgumentException.
     */
    public function choices(): array
    {
        $name = $this->attribute->name;

        if (! array_key_exists('choices', $this->settings)) {
            throw new InvalidArgumentException("Le scelte di [{$name}] mancano.");
        }

        $choices = $this->settings['choices'];

        if (! is_array($choices)) {
            throw new InvalidArgumentException("Le scelte di [{$name}] non sono una mappa.");
        }

        if ($choices === []) {
            throw new InvalidArgumentException("Le scelte di [{$name}] sono vuote.");
        }

        if (array_is_list($choices)) {
            throw new InvalidArgumentException("Le scelte di [{$name}] non hanno chiavi.");
        }

        foreach ($choices as $key => $label) {
            if (! is_string($label)) {
                throw new InvalidArgumentException("L'etichetta della scelta [{$key}] di [{$name}] non è una stringa.");
            }
        }

        return $choices;
    }

    /**
     * Load the related rows offered by this field.
     *
     * query and text, when present and not null, must be closures. The model and label column come
     * from the related source. The query starts on that model, passes through its entity scope when
     * one is registered, then through the query closure. Rows are ordered by the label column. Each
     * result uses the model key as value and the text closure, or the label column, as label.
     *
     * @return list<array{value: string, label: string|Htmlable}> The related key and label of each row. A missing model, a bad label, or a non-closure query or text throws InvalidArgumentException.
     */
    public function relations(): array
    {
        $this->assertClosureSetting('query');
        $this->assertClosureSetting('text');

        ['model' => $model, 'label' => $label] = $this->relatedSource();
        $key = (new $model)->getKeyName();
        $query = $this->scopedRelatedQuery($model);

        $this->applyQueryOption($query);

        return $query
            ->orderBy($label)
            ->get()
            ->map(fn (Model $row): array => [
                'value' => (string) $row->getAttribute($key),
                'label' => $this->itemValue($row, $label),
            ])
            ->all();
    }

    /**
     * Return the label of one related row.
     *
     * Null and an empty string return an empty string without querying. The text setting, when present
     * and not null, must be a closure. The row is the first related record with that key. A missing
     * row returns an empty string.
     *
     * @param  mixed  $id  Related key compared with the model's key name. Null and an empty string skip the query.
     * @return string|Htmlable The item label, or an empty string when the id is empty or no row matches.
     */
    public function relationLabel(mixed $id): string|Htmlable
    {
        $this->assertClosureSetting('text');

        if ($id === null || $id === '') {
            return '';
        }

        ['model' => $model, 'label' => $label] = $this->relatedSource();
        $row = $this->scopedRelatedQuery($model)->where((new $model)->getKeyName(), $id)->first();

        if ($row === null) {
            return '';
        }

        return $this->itemValue($row, $label);
    }

    /**
     * Search related rows for a term.
     *
     * query and text, when present and not null, must be closures. The related query is scoped and
     * then passed through the query closure. A non-empty term adds a contains LIKE constraint from
     * LikePattern on the label column. Rows are ordered by that column. An empty term limits the
     * result to 10 rows; any other term limits it to 25. Htmlable labels contribute their HTML and a
     * tag-stripped text; other labels contribute text and a null html entry.
     *
     * @param  string  $term  Search text. An empty string skips the LIKE constraint and uses the limit of 10.
     * @return list<array{id: int|string, text: string, html: string|null}> The key, the plain label, and the HTML label when the text result was Htmlable.
     */
    public function relationMatches(string $term): array
    {
        $this->assertClosureSetting('query');
        $this->assertClosureSetting('text');

        ['model' => $model, 'label' => $label] = $this->relatedSource();
        $key = (new $model)->getKeyName();
        $query = $this->scopedRelatedQuery($model);

        $this->applyQueryOption($query);

        if ($term !== '') {
            $query->where($label, 'like', LikePattern::likePattern($term, 'contains'));
        }

        $query->orderBy($label);

        return $query
            ->limit($term === '' ? 10 : 25)
            ->get()
            ->map(function (Model $row) use ($key, $label): array {
                $value = $this->itemValue($row, $label);

                return [
                    'id' => $row->getAttribute($key),
                    'text' => $value instanceof Htmlable ? trim(strip_tags($value->toHtml())) : (string) $value,
                    'html' => $value instanceof Htmlable ? $value->toHtml() : null,
                ];
            })
            ->all();
    }

    /**
     * Return the search URL stored for a foreign-key field.
     *
     * The attribute's related model must be a string, and the url setting must be a non-empty string.
     *
     * @return string The url setting. A missing model, or a url that is missing, not a string, or empty, throws InvalidArgumentException.
     */
    public function relationUrl(): string
    {
        if (! is_string($this->attribute->relatedModel)) {
            throw new InvalidArgumentException("Il foreignId [{$this->attribute->name}] non ha un modello.");
        }

        $url = $this->settings['url'] ?? null;

        if (! is_string($url) || $url === '') {
            throw new InvalidArgumentException("L'url di [{$this->attribute->name}] manca.");
        }

        return $url;
    }

    /**
     * Turn a current value into the selected keys.
     *
     * When multiple() is true, null and an empty string select nothing, an array is stringified item
     * by item, and any other value becomes a one-item list. Otherwise null, an empty string, and any
     * array select nothing, and every remaining value becomes a one-item list.
     *
     * @param  mixed  $value  Current field value. Arrays are selected only for a multiple field.
     * @return list<string> The selected values, each cast to string.
     */
    public function selected(mixed $value): array
    {
        if ($this->multiple()) {
            if ($value === null || $value === '') {
                return [];
            }

            $items = is_array($value) ? $value : [$value];

            return array_values(array_map(
                static fn (mixed $item): string => (string) $item,
                $items,
            ));
        }

        if ($value === null || $value === '' || is_array($value)) {
            return [];
        }

        return [(string) $value];
    }

    /**
     * Mark the field disabled or enabled.
     *
     * @param  bool  $disabled  True by default, which sets the disabled flag. False clears it.
     * @return self This field.
     */
    public function disabled(bool $disabled = true): self
    {
        $this->disabled = $disabled;

        return $this;
    }

    /**
     * Start a query for the related model and apply its entity scope when one is registered.
     *
     * @param  class-string<Model>  $model  Related model class. Its query() result is returned.
     * @return Builder The model query after scopeRecords() when EntityDefinition::findForModel() finds a definition. Without a definition the plain query is returned.
     */
    private function scopedRelatedQuery(string $model): Builder
    {
        $query = $model::query();
        EntityDefinition::findForModel($model)?->scopeRecords($query);

        return $query;
    }

    /**
     * Apply the query setting to a related query.
     *
     * A missing or null query setting returns without changing the builder. A present setting must be
     * a Closure and is invoked with the query.
     *
     * @param  Builder  $query  Related query passed to the closure.
     * @return void A setting that is not a closure throws InvalidArgumentException.
     */
    private function applyQueryOption(Builder $query): void
    {
        $constraint = $this->settings['query'] ?? null;

        if ($constraint === null) {
            return;
        }

        if (! $constraint instanceof Closure) {
            throw new InvalidArgumentException("L'impostazione query di [{$this->attribute->name}] non è una chiusura.");
        }

        $constraint($query);
    }

    /**
     * Resolve the label of one related row.
     *
     * Without a text setting, the label column is cast to string. A text setting must be a Closure. An
     * Htmlable result is returned as-is, and any other result is cast to string.
     *
     * @param  Model  $row  Related row passed to the text closure and read for the label column.
     * @param  string  $labelColumn  Attribute used when text is null.
     * @return string|Htmlable The label. A text setting that is not a closure throws InvalidArgumentException.
     */
    private function itemValue(Model $row, string $labelColumn): string|Htmlable
    {
        $text = $this->settings['text'] ?? null;

        if ($text === null) {
            return (string) $row->getAttribute($labelColumn);
        }

        if (! $text instanceof Closure) {
            throw new InvalidArgumentException("L'impostazione text di [{$this->attribute->name}] non è una chiusura.");
        }

        $value = $text($row);

        if ($value instanceof Htmlable) {
            return $value;
        }

        return (string) $value;
    }

    /**
     * Resolve the related model and the column used as its label.
     *
     * The attribute's related model must be a string that is a Model class. The label is the label
     * setting when that setting is present and not null; otherwise it is the label column of the
     * model's entity definition.
     *
     * @return array{model: class-string<Model>, label: string} The model class and the label column. A missing or non-model class, a bad label setting, or a model with no label column throws InvalidArgumentException.
     */
    private function relatedSource(): array
    {
        $model = $this->attribute->relatedModel;

        if (! is_string($model) || ! is_a($model, Model::class, true)) {
            throw new InvalidArgumentException("Il foreignId [{$this->attribute->name}] non ha un modello.");
        }

        return [
            'model' => $model,
            'label' => $this->labelColumn($model),
        ];
    }

    /**
     * Resolve the label column of the related model.
     *
     * When the label setting exists and is not null, it must be a non-empty string. Otherwise the
     * entity definition registered for the model supplies labelColumn(). A missing definition throws.
     *
     * @param  class-string<Model>  $model  Related model class passed to EntityDefinition::findForModel() when no label setting is usable.
     * @return string The column name. An empty or non-string label setting, or a model with no definition, throws InvalidArgumentException.
     */
    private function labelColumn(string $model): string
    {
        if (array_key_exists('label', $this->settings) && $this->settings['label'] !== null) {
            $label = $this->settings['label'];

            if (! is_string($label) || $label === '') {
                throw new InvalidArgumentException("L'etichetta di [{$this->attribute->name}] non è una colonna.");
            }

            return $label;
        }

        $definition = EntityDefinition::findForModel($model);

        if ($definition instanceof EntityDefinition) {
            return $definition->labelColumn();
        }

        throw new InvalidArgumentException("Il modello [{$model}] di [{$this->attribute->name}] non ha una colonna etichetta.");
    }

    /**
     * Store or remove a group_class or label_class value.
     *
     * Null, false, and an empty string store null, which later means the class is removed. A string is
     * stored. Every other type is rejected.
     *
     * @param  string  $name  Attribute name, group_class or label_class, as chosen by attr().
     * @param  mixed  $value  Class string to store. Null, false, and an empty string remove it. Any other non-string throws InvalidArgumentException.
     * @return self This field.
     */
    private function placedClass(string $name, mixed $value): self
    {
        if ($value === null || $value === false || $value === '') {
            $this->htmlAttributes[$name] = null;

            return $this;
        }

        if (! is_string($value)) {
            throw new InvalidArgumentException("L'attributo [{$name}] di [{$this->attribute->name}] accetta solo una classe.");
        }

        $this->htmlAttributes[$name] = $value;

        return $this;
    }

    /**
     * Append a stored placed class to a base class string.
     *
     * Tokens already present in the base are not repeated. A missing value, or a stored null,
     * contributes nothing.
     *
     * @param  string  $name  group_class or label_class.
     * @param  string  $base  Classes already on the element.
     * @return string The combined tokens separated by spaces, or an empty string when both sides are blank.
     */
    private function mergedPlacedClass(string $name, string $base): string
    {
        $added = $this->htmlAttributes[$name] ?? null;

        return $this->mergeClass($base, is_string($added) ? $added : null);
    }

    /**
     * Store or remove a prefix or suffix setting.
     *
     * Null and an empty string unset the key. Any other accepted value is stored on settings without
     * escaping.
     *
     * @param  string  $key  Setting name, prefix or suffix.
     * @param  string|Htmlable|null  $value  Content to store. Null and an empty string remove the setting.
     * @return self This field.
     */
    private function addon(string $key, string|Htmlable|null $value): self
    {
        if ($value === null || $value === '') {
            unset($this->settings[$key]);

            return $this;
        }

        $this->settings[$key] = $value;

        return $this;
    }

    /**
     * Return the stored prefix or suffix as markup.
     *
     * A missing key, null, or an empty string returns null. Htmlable becomes toHtml(). A string is
     * returned unchanged. Any other stored type throws; the exception text distinguishes prefix from
     * suffix.
     *
     * @param  string  $key  prefix or suffix.
     * @return string|null The markup, or null when the addon is absent or empty.
     */
    private function addonMarkup(string $key): ?string
    {
        if (! array_key_exists($key, $this->settings) || $this->settings[$key] === null || $this->settings[$key] === '') {
            return null;
        }

        $value = $this->settings[$key];

        if ($value instanceof Htmlable) {
            return $value->toHtml();
        }

        if (! is_string($value)) {
            $name = $key === 'prefix' ? 'prefisso' : 'suffisso';

            throw new InvalidArgumentException("Il {$name} di [{$this->attribute->name}] non è testo.");
        }

        return $value;
    }

    /**
     * Reject a setting that is present but is not a closure.
     *
     * A missing key, or a null value, returns without throwing.
     *
     * @param  string  $key  Setting name checked on the settings array, such as query or text.
     * @return void A present non-null value that is not a Closure throws InvalidArgumentException.
     */
    private function assertClosureSetting(string $key): void
    {
        if (! array_key_exists($key, $this->settings) || $this->settings[$key] === null) {
            return;
        }

        if (! $this->settings[$key] instanceof Closure) {
            throw new InvalidArgumentException("L'impostazione {$key} di [{$this->attribute->name}] non è una chiusura.");
        }
    }

    /**
     * Merge default HTML attributes with the attributes set on the field.
     *
     * Each default is normalized, and null results are skipped. Reserved names and placed classes from
     * the field are not copied over the defaults. A field class is merged onto the default class, and
     * an empty merged class is omitted. A null field value removes that name. Every other field value
     * replaces the default.
     *
     * @param  array<string, mixed>  $defaults  Starting attributes. A non-scalar default throws InvalidArgumentException from the normalizer.
     * @return array<string, string|true> Names mapped to a string value or true for a boolean attribute.
     */
    private function compiledAttributes(array $defaults): array
    {
        $compiled = [];

        foreach ($defaults as $name => $value) {
            $normalized = $this->normalizeDefault((string) $name, $value);

            if ($normalized === null) {
                continue;
            }

            $compiled[(string) $name] = $normalized;
        }

        foreach ($this->htmlAttributes as $name => $value) {
            if (in_array($name, self::RESERVED_ATTRIBUTES, true) || in_array($name, self::PLACED_CLASSES, true)) {
                continue;
            }

            if ($name === 'class') {
                $compiled['class'] = $this->mergeClass(
                    is_string($compiled['class'] ?? null) ? $compiled['class'] : '',
                    is_string($value) ? $value : null,
                );

                if ($compiled['class'] === '') {
                    unset($compiled['class']);
                }

                continue;
            }

            if ($value === null) {
                unset($compiled[$name]);

                continue;
            }

            $compiled[$name] = $value;
        }

        return $compiled;
    }

    /**
     * Convert one default attribute value to a string, a boolean flag, or nothing.
     *
     * Null and false become null so the caller can skip them. True stays true. Integers and floats
     * become strings. Strings pass through.
     *
     * @param  string  $name  Attribute name. It is used only in the exception when the value is rejected.
     * @param  mixed  $value  Default value. Arrays, objects, and other non-scalar values throw InvalidArgumentException.
     * @return string|true|null The normalized value, or null when it should be omitted.
     */
    private function normalizeDefault(string $name, mixed $value): string|true|null
    {
        if ($value === null || $value === false) {
            return null;
        }

        if ($value === true) {
            return true;
        }

        if (is_int($value) || is_float($value)) {
            return (string) $value;
        }

        if (is_string($value)) {
            return $value;
        }

        throw new InvalidArgumentException("Il default [{$name}] di [{$this->attribute->name}] non è un valore scalare.");
    }

    /**
     * Append class tokens that are not already in the default list.
     *
     * The default tokens stay first. Added tokens are appended only when that exact token is absent.
     *
     * @param  string  $default  Classes that stay first. Blank text contributes no tokens.
     * @param  string|null  $added  Classes to append. Null is treated as no extra tokens.
     * @return string The tokens separated by a single space, or an empty string when both sides are blank.
     */
    private function mergeClass(string $default, ?string $added): string
    {
        $tokens = $this->classTokens($default);

        foreach ($this->classTokens($added ?? '') as $token) {
            if (! in_array($token, $tokens, true)) {
                $tokens[] = $token;
            }
        }

        return implode(' ', $tokens);
    }

    /**
     * Split a class attribute into non-empty tokens.
     *
     * @param  string  $class  Class attribute. Trimmed blank text, including a string of only whitespace, returns an empty list. Otherwise the text is split on whitespace.
     * @return list<string> The non-empty tokens, in order.
     */
    private function classTokens(string $class): array
    {
        if (trim($class) === '') {
            return [];
        }

        $tokens = preg_split('/\s+/', trim($class)) ?: [];

        return array_values(array_filter(
            $tokens,
            static fn (string $token): bool => $token !== '',
        ));
    }
}
