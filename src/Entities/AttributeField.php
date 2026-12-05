<?php

namespace Chikara\Entities;

use Chikara\EntityDefinition;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\HtmlString;
use InvalidArgumentException;

final class AttributeField
{
    private const ATTRIBUTE_NAME = '/^[A-Za-z_:][A-Za-z0-9_.:-]*$/';

    /** @var list<string> */
    private const RESERVED_ATTRIBUTES = ['name', 'id', 'value', 'type', 'checked'];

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

    /** @var list<string> */
    private const CHOICE_TYPES = [
        'select',
        'search',
        'check',
        'relation_select',
        'relation_search',
        'relation_check',
    ];

    /** @var list<string> */
    private const RELATION_TYPES = [
        'relation_select',
        'relation_search',
        'relation_check',
    ];

    private bool $emptyOverridden = false;

    /** @var array<int|string, string> */
    private array $fixedChoices = [];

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

    public function emptyIsOverridden(): bool
    {
        return $this->emptyOverridden;
    }

    public function isChoice(): bool
    {
        return in_array($this->type, self::CHOICE_TYPES, true);
    }

    public function isRelation(): bool
    {
        return in_array($this->type, self::RELATION_TYPES, true);
    }

    public function isMultiple(): bool
    {
        $this->guardConfiguration();

        return $this->readMultiple();
    }

    public function inputName(): string
    {
        return $this->isMultiple()
            ? $this->attribute->name.'[]'
            : $this->attribute->name;
    }

    public function columns(): int
    {
        $this->guardConfiguration();

        if ($this->type !== 'check' && $this->type !== 'relation_check') {
            return 1;
        }

        $cols = $this->settings['cols'] ?? 1;

        return is_int($cols) ? $cols : 1;
    }

    /**
     * @return list<int|string>
     */
    public function choiceKeys(): array
    {
        $this->guardConfiguration();

        if ($this->isRelation()) {
            throw new InvalidArgumentException("Il campo [{$this->attribute->name}] di relazione non usa choices.");
        }

        return array_keys($this->fixedChoices);
    }

    /**
     * @return list<string>
     */
    public function selectedKeys(mixed $value): array
    {
        if ($this->isMultiple()) {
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
     * @return list<array{value: string, label: string}>
     */
    public function choices(): array
    {
        $this->guardConfiguration();

        return $this->choiceRows();
    }

    /**
     * Scelte da disegnare, con in coda un valore già salvato che non è più in lista.
     * La ricerca di relazione non carica l'intera tabella: tiene solo i valori correnti.
     *
     * @return list<array{value: string, label: string}>
     */
    public function options(mixed $value): array
    {
        $this->guardConfiguration();

        $options = $this->type === 'relation_search' ? [] : $this->choiceRows();
        $known = array_column($options, 'value');

        foreach ($this->selectedKeys($value) as $current) {
            if (in_array($current, $known, true)) {
                continue;
            }

            $label = $current;

            if ($this->isRelation()) {
                $text = $this->relationText($current);
                $label = $text !== '' ? $text : $current;
            }

            $options[] = ['value' => $current, 'label' => $label];
        }

        return $options;
    }

    public function guardConfiguration(): void
    {
        if (! $this->isChoice()) {
            throw new InvalidArgumentException("Il campo [{$this->attribute->name}] non è una scelta.");
        }

        $multiple = $this->readMultiple();
        $this->assertCols();
        $this->assertSource();
        $this->assertColumn($multiple);

        if (! $this->isRelation()) {
            $this->fixedChoices = $this->fixedChoiceMap();
        }
    }

    public function disabled(bool $disabled = true): self
    {
        $this->disabled = $disabled;

        return $this;
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    private function choiceRows(): array
    {
        if ($this->isRelation()) {
            return $this->relationChoiceRows();
        }

        $rows = [];

        foreach ($this->fixedChoices as $key => $label) {
            $rows[] = [
                'value' => (string) $key,
                'label' => $label,
            ];
        }

        return $rows;
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    private function relationChoiceRows(): array
    {
        $definition = $this->relatedDefinition();
        $model = $definition->getModel();
        $key = (new $model)->getKeyName();
        $label = $definition->labelColumn();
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

    public function relationText(mixed $value): string
    {
        $this->guardConfiguration();

        if (! $this->isRelation()) {
            throw new InvalidArgumentException("Il campo [{$this->attribute->name}] non è una relazione.");
        }

        if ($value === null || $value === '') {
            return '';
        }

        $definition = $this->relatedDefinition();
        $model = $definition->getModel();
        $row = $model::query()->where((new $model)->getKeyName(), $value)->first();

        if ($row === null) {
            return '';
        }

        return $this->itemText($row, $definition->labelColumn());
    }

    /**
     * @return list<array{id: int|string, text: string}>
     */
    public function relationMatches(string $term): array
    {
        $this->guardConfiguration();

        if (! $this->isRelation()) {
            throw new InvalidArgumentException("Il campo [{$this->attribute->name}] non è una relazione.");
        }

        $definition = $this->relatedDefinition();
        $model = $definition->getModel();
        $key = (new $model)->getKeyName();
        $label = $definition->labelColumn();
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

    private function relatedDefinition(): EntityDefinition
    {
        if (! is_string($this->attribute->relatedModel)) {
            throw new InvalidArgumentException("Il foreignId [{$this->attribute->name}] non ha un modello.");
        }

        return EntityDefinition::forModel($this->attribute->relatedModel);
    }

    private function readMultiple(): bool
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

    private function assertCols(): void
    {
        if (! array_key_exists('cols', $this->settings)) {
            return;
        }

        $name = $this->attribute->name;
        $check = $this->type === 'check' || $this->type === 'relation_check';

        if (! $check) {
            throw new InvalidArgumentException("L'impostazione cols di [{$name}] vale solo per una scelta in chiaro.");
        }

        $cols = $this->settings['cols'];

        if (! is_int($cols) || $cols < 1) {
            throw new InvalidArgumentException("L'impostazione cols di [{$name}] non è un intero positivo.");
        }
    }

    private function assertSource(): void
    {
        $name = $this->attribute->name;

        if ($this->isRelation()) {
            if (array_key_exists('choices', $this->settings)) {
                throw new InvalidArgumentException("Il campo [{$name}] di relazione non usa choices.");
            }

            return;
        }

        foreach (['query', 'text', 'url'] as $key) {
            if (array_key_exists($key, $this->settings)) {
                throw new InvalidArgumentException("L'impostazione {$key} di [{$name}] vale solo per una relazione.");
            }
        }
    }

    private function assertColumn(bool $multiple): void
    {
        $name = $this->attribute->name;
        $column = $this->attribute->type;

        if ($multiple && $column === ColumnType::ForeignId) {
            throw new InvalidArgumentException("Il foreignId [{$name}] tiene un solo id.");
        }

        if ($this->isRelation()) {
            if (! $multiple && $column !== ColumnType::ForeignId) {
                throw new InvalidArgumentException("Il campo [{$name}] di relazione singolo vuole una colonna foreignId.");
            }

            if ($multiple && $column !== ColumnType::Json) {
                throw new InvalidArgumentException("Il campo [{$name}] multiplo vuole una colonna json.");
            }

            if (! is_string($this->attribute->relatedModel)) {
                throw new InvalidArgumentException("Il foreignId [{$name}] non ha un modello.");
            }

            return;
        }

        if ($multiple && $column !== ColumnType::Json) {
            throw new InvalidArgumentException("Il campo [{$name}] multiplo vuole una colonna json.");
        }
    }

    /**
     * @return array<int|string, string>
     */
    private function fixedChoiceMap(): array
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
            if (in_array($name, self::RESERVED_ATTRIBUTES, true)) {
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
