<?php

namespace Chikara\Entities;

use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;
use InvalidArgumentException;

final class EntityBlueprintAttribute
{
    public bool $nullable = false;

    public bool $hasDefault = false;

    public mixed $default = null;

    public bool $unsigned = false;

    public bool $autoIncrement = false;

    public bool $indexed = false;

    public ?string $indexName = null;

    public bool $unique = false;

    public ?string $uniqueName = null;

    public ?string $comment = null;

    public ?int $timePrecision = null;

    public bool $listable = true;

    public bool $onForm = true;

    public bool $api = true;

    public bool $manageable = true;

    public ?string $explicitCast = null;

    public ?string $label = null;

    public ?string $relation = null;

    public ?string $relatedModel = null;

    /** @var list<string|object> */
    public array $extraRules = [];

    protected ?AttributeField $attributeField = null;

    public function __construct(
        public string $name,
        public ColumnType $type,
        public ?int $length = null,
        public ?int $precision = null,
        public ?int $scale = null,
    ) {}

    public function nullable(bool $value = true): self
    {
        $this->nullable = $value;

        return $this;
    }

    public function default(mixed $value): self
    {
        $this->hasDefault = true;
        $this->default = $value;

        return $this;
    }

    public function unsigned(bool $value = true): self
    {
        $this->unsigned = $value;

        return $this;
    }

    public function index(bool|string|null $indexName = null): self
    {
        if ($indexName === false) {
            $this->indexed = false;
            $this->indexName = null;

            return $this;
        }

        $this->indexed = true;
        $this->indexName = is_string($indexName) ? $indexName : null;

        return $this;
    }

    public function unique(bool|string|null $indexName = null): self
    {
        if ($indexName === false) {
            $this->unique = false;
            $this->uniqueName = null;

            return $this;
        }

        $this->unique = true;
        $this->uniqueName = is_string($indexName) ? $indexName : null;

        return $this;
    }

    public function comment(string $comment): self
    {
        $this->comment = $comment;

        return $this;
    }

    public function listable(bool $on = true): self
    {
        $this->listable = $on;

        return $this;
    }

    public function form(bool $on = true): self
    {
        $this->onForm = $on;

        return $this;
    }

    public function api(bool $on = true): self
    {
        $this->api = $on;

        return $this;
    }

    public function manageable(bool $on = true): self
    {
        $this->manageable = $on;

        return $this;
    }

    public function cast(string $cast): self
    {
        if ($cast === '') {
            throw new InvalidArgumentException("Il cast di [{$this->name}] è vuoto.");
        }

        $this->explicitCast = $cast;

        return $this;
    }

    public function label(string $label): self
    {
        if ($label === '') {
            throw new InvalidArgumentException("L'etichetta di [{$this->name}] è vuota.");
        }

        $this->label = $label;

        return $this;
    }

    public function field(?string $type = null): AttributeField
    {
        if (is_string($type)) {
            $this->attributeField = new AttributeField($this, $type);

            return $this->attributeField;
        }

        if ($this->attributeField === null) {
            $this->attributeField = new AttributeField($this, $this->defaultFieldType());
        }

        return $this->attributeField;
    }

    private function defaultFieldType(): string
    {
        return match ($this->type) {
            ColumnType::Boolean => 'boolean',
            ColumnType::Date => 'date',
            ColumnType::DateTime => 'datetime',
            ColumnType::Decimal => 'money',
            ColumnType::Integer => 'number',
            ColumnType::ForeignId => is_string($this->relatedModel) ? 'relation_select' : 'text',
            ColumnType::String, ColumnType::Id, ColumnType::Json => 'text',
        };
    }

    /**
     * @param  string|object|array<array-key, string|object>  ...$rules
     */
    public function validate(string|object|array ...$rules): self
    {
        foreach ($rules as $rule) {
            if (is_array($rule)) {
                foreach ($rule as $nested) {
                    $this->pushRule($nested);
                }

                continue;
            }

            $this->pushRule($rule);
        }

        return $this;
    }

    public function belongsTo(string $relation, string $relatedModel): self
    {
        if ($this->type !== ColumnType::ForeignId && $this->type !== ColumnType::Json) {
            throw new InvalidArgumentException("belongsTo è ammesso solo su foreignId o json [{$this->name}].");
        }

        if ($relation === '' || $relatedModel === '') {
            throw new InvalidArgumentException("La relazione belongsTo di [{$this->name}] è incompleta.");
        }

        $this->relation = $relation;
        $this->relatedModel = $relatedModel;

        return $this;
    }

    public function castName(): string
    {
        return $this->explicitCast ?? $this->type->cast($this->scale);
    }

    /**
     * @return list<string|object>
     */
    public function rules(): array
    {
        if (! $this->manageable) {
            return [];
        }

        $field = $this->field();
        $rules = $this->presenceRules($field);

        foreach ($this->type->rules($this->length, $this->scale) as $rule) {
            $rules[] = $rule;
        }

        foreach ($this->extraRules as $rule) {
            $rules[] = $rule;
        }

        if ($field->multiple()) {
            $this->assertMultipleColumn($field);
            $rules[] = 'array';

            if (! $field->allowsEmpty()) {
                $rules[] = 'required';
                $rules[] = 'min:1';
            }
        }

        foreach ($this->valueConstraints($field) as $constraint) {
            if (! $field->multiple()) {
                $rules[] = $constraint;
            }
        }

        return $this->dedupe($rules);
    }

    /**
     * Regole di ogni voce quando il valore è una lista.
     *
     * @return array<string, list<string|object>>
     */
    public function itemRules(): array
    {
        if (! $this->manageable) {
            return [];
        }

        $field = $this->field();

        if (! $field->multiple()) {
            return [];
        }

        $this->assertMultipleColumn($field);

        $constraints = $this->valueConstraints($field);

        if ($constraints === []) {
            return [];
        }

        return [$this->name.'.*' => $constraints];
    }

    /**
     * @return list<string>
     */
    private function presenceRules(AttributeField $field): array
    {
        if ($field->emptyIsOverridden()) {
            return [$field->allowsEmpty() ? 'nullable' : 'required'];
        }

        if ($this->nullable) {
            return ['nullable'];
        }

        if (! $this->hasDefault) {
            return ['required'];
        }

        return [];
    }

    /**
     * @return list<string|object>
     */
    private function valueConstraints(AttributeField $field): array
    {
        $rules = [];

        if (array_key_exists('choices', $field->settings)) {
            $rules[] = Rule::in(array_keys($field->choices()));
        }

        if (is_string($this->relatedModel)) {
            $rules[] = $this->existsRule();
        }

        return $rules;
    }

    private function assertMultipleColumn(AttributeField $field): void
    {
        if (! $field->multiple()) {
            return;
        }

        if ($this->type === ColumnType::ForeignId) {
            throw new InvalidArgumentException("Il foreignId [{$this->name}] tiene un solo id.");
        }

        if ($this->type !== ColumnType::Json) {
            throw new InvalidArgumentException("Il campo [{$this->name}] multiplo vuole una colonna json.");
        }
    }

    private function pushRule(mixed $rule): void
    {
        if (! is_string($rule) && ! is_object($rule)) {
            throw new InvalidArgumentException("Una regola di [{$this->name}] non è valida.");
        }

        if (is_string($rule) && $rule === '') {
            throw new InvalidArgumentException("Una regola di [{$this->name}] è vuota.");
        }

        $this->extraRules[] = $rule;
    }

    /**
     * @param  list<string|object>  $rules
     * @return list<string|object>
     */
    private function dedupe(array $rules): array
    {
        $unique = [];
        $seen = [];

        foreach ($rules as $rule) {
            $key = is_string($rule) ? 's:'.$rule : 'o:'.spl_object_id($rule);

            if (isset($seen[$key])) {
                continue;
            }

            $seen[$key] = true;
            $unique[] = $rule;
        }

        return $unique;
    }

    private function existsRule(): Exists
    {
        if (! is_string($this->relatedModel)) {
            throw new InvalidArgumentException("Il foreignId [{$this->name}] non ha un modello.");
        }

        $model = new $this->relatedModel;
        $rule = Rule::exists($model->getTable(), $model->getKeyName());

        if (in_array(SoftDeletes::class, class_uses_recursive($model), true)) {
            $rule = $rule->whereNull($model->getDeletedAtColumn());
        }

        return $rule;
    }
}
