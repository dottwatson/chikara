<?php

namespace Chikara\Entities;

use Chikara\EntityDefinition;
use Closure;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\HtmlString;
use InvalidArgumentException;

final class AttributeField
{
    private const ATTRIBUTE_NAME = '/^[A-Za-z_:][A-Za-z0-9_.:-]*$/';

    /** @var list<string> */
    private const RESERVED_ATTRIBUTES = ['name', 'id', 'value', 'type', 'checked'];

    /** @var list<string> */
    private const PLACED_CLASSES = ['group_class', 'label_class'];

    /**
     * checked è riservato e viene rifiutato prima di questo elenco.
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

    public function __construct(
        private EntityBlueprintAttribute $attribute,
        private string $type,
    ) {
        if ($type === '') {
            throw new InvalidArgumentException("Il tipo del campo di [{$attribute->name}] è vuoto.");
        }
    }

    public function attribute(): EntityBlueprintAttribute
    {
        return $this->attribute;
    }

    public function type(): string
    {
        return $this->type;
    }

    public function view(): string
    {
        return 'chikara::form.fields.'.$this->type;
    }

    public function caption(): string
    {
        return $this->label ?? $this->attribute->label ?? $this->attribute->name;
    }

    public function label(string $label): self
    {
        if ($label === '') {
            throw new InvalidArgumentException("L'etichetta di [{$this->attribute->name}] è vuota.");
        }

        $this->label = $label;

        return $this;
    }

    public function hint(?string $hint): self
    {
        $this->hint = $hint;

        return $this;
    }

    /**
     * Testo o HTML prima del controllo. null o stringa vuota lo toglie.
     * La vista lo stampa così com'è.
     */
    public function prefix(string|Htmlable|null $value): self
    {
        return $this->addon('prefix', $value);
    }

    /**
     * Testo o HTML dopo il controllo. null o stringa vuota lo toglie.
     * La vista lo stampa così com'è.
     */
    public function suffix(string|Htmlable|null $value): self
    {
        return $this->addon('suffix', $value);
    }

    public function prefixMarkup(): ?string
    {
        return $this->addonMarkup('prefix');
    }

    public function suffixMarkup(): ?string
    {
        return $this->addonMarkup('suffix');
    }

    /**
     * @param  array<string, mixed>  $settings
     */
    public function settings(array $settings): self
    {
        $this->settings = $settings;

        return $this;
    }

    public function setting(string $key, mixed $value): self
    {
        if ($key === '') {
            throw new InvalidArgumentException("L'impostazione di [{$this->attribute->name}] è vuota.");
        }

        $this->settings[$key] = $value;

        return $this;
    }

    /**
     * Un valore stringa, intero o decimale sostituisce l'attributo.
     * true, anche senza secondo argomento, è un attributo booleano.
     * null e false lo tolgono. Un array o un oggetto è rifiutato.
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
     * @param  array<array-key, mixed>  $attributes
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
     * @param  array<string, mixed>  $defaults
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

    public function labelClass(string $base): string
    {
        return $this->mergedPlacedClass('label_class', $base);
    }

    public function groupClass(string $base): string
    {
        return $this->mergedPlacedClass('group_class', $base);
    }

    /**
     * @param  array<string, mixed>  $defaults
     */
    public function showsRequired(array $defaults): bool
    {
        return ($this->compiledAttributes($defaults)['required'] ?? null) === true;
    }

    public function required(bool $required = true): self
    {
        $this->emptyOverridden = true;
        $this->required = $required;

        return $this;
    }

    public function allowEmpty(bool $allow = true): self
    {
        $this->emptyOverridden = true;
        $this->required = ! $allow;

        return $this;
    }

    public function allowsEmpty(): bool
    {
        if ($this->emptyOverridden) {
            return ! $this->required;
        }

        return $this->attribute->nullable || $this->attribute->hasDefault;
    }

    public function default(mixed $value): self
    {
        $this->attribute->default($value);

        return $this;
    }

    /**
     * Valore mostrato dal campo. Un record presente tiene il proprio valore, anche nullo.
     * Senza record, il default del campo è il valore iniziale.
     */
    public function value(mixed $current, bool $stored = false): mixed
    {
        if ($stored || ! $this->attribute->hasDefault) {
            return $current;
        }

        return $this->attribute->default;
    }

    public function emptyIsOverridden(): bool
    {
        return $this->emptyOverridden;
    }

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

    public function inputName(): string
    {
        return $this->multiple()
            ? $this->attribute->name.'[]'
            : $this->attribute->name;
    }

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
     * @return array<int|string, string>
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
     * @return list<array{value: string, label: string}>
     */
    public function relations(): array
    {
        $this->assertClosureSetting('query');
        $this->assertClosureSetting('text');

        ['model' => $model, 'label' => $label] = $this->relatedSource();
        $key = (new $model)->getKeyName();
        $query = $model::query();

        $this->applyQueryOption($query);

        return $query
            ->orderBy($label)
            ->get()
            ->map(fn (Model $row): array => [
                'value' => (string) $row->getAttribute($key),
                'label' => $this->itemText($row, $label),
            ])
            ->all();
    }

    public function relationLabel(mixed $id): string
    {
        $this->assertClosureSetting('text');

        if ($id === null || $id === '') {
            return '';
        }

        ['model' => $model, 'label' => $label] = $this->relatedSource();
        $row = $model::query()->where((new $model)->getKeyName(), $id)->first();

        if ($row === null) {
            return '';
        }

        return $this->itemText($row, $label);
    }

    /**
     * @return list<array{id: int|string, text: string}>
     */
    public function relationMatches(string $term): array
    {
        $this->assertClosureSetting('query');
        $this->assertClosureSetting('text');

        ['model' => $model, 'label' => $label] = $this->relatedSource();
        $key = (new $model)->getKeyName();
        $query = $model::query();

        $this->applyQueryOption($query);

        if ($term !== '') {
            $query->where($label, 'like', '%'.addcslashes($term, '%_\\').'%');
        }

        $query->orderBy($label);

        return $query
            ->limit($term === '' ? 10 : 25)
            ->get()
            ->map(fn (Model $row): array => [
                'id' => $row->getAttribute($key),
                'text' => $this->itemText($row, $label),
            ])
            ->all();
    }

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
     * @return list<string>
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

    public function disabled(bool $disabled = true): self
    {
        $this->disabled = $disabled;

        return $this;
    }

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

    private function itemText(Model $row, string $labelColumn): string
    {
        $text = $this->settings['text'] ?? null;

        if ($text === null) {
            return (string) $row->getAttribute($labelColumn);
        }

        if (! $text instanceof Closure) {
            throw new InvalidArgumentException("L'impostazione text di [{$this->attribute->name}] non è una chiusura.");
        }

        return (string) $text($row);
    }

    /**
     * Il modello è quello di belongsTo. La colonna etichetta è setting('label'),
     * oppure la definizione registrata per quel modello.
     *
     * @return array{model: class-string<Model>, label: string}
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
     * @param  class-string<Model>  $model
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

    private function mergedPlacedClass(string $name, string $base): string
    {
        $added = $this->htmlAttributes[$name] ?? null;

        return $this->mergeClass($base, is_string($added) ? $added : null);
    }

    private function addon(string $key, string|Htmlable|null $value): self
    {
        if ($value === null || $value === '') {
            unset($this->settings[$key]);

            return $this;
        }

        $this->settings[$key] = $value;

        return $this;
    }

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
     * @param  array<string, mixed>  $defaults
     * @return array<string, string|true>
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
     * @return list<string>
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
