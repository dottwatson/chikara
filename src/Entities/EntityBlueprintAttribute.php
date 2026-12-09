<?php

namespace Chikara\Entities;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;
use Illuminate\Validation\Rules\Unique;
use InvalidArgumentException;

/**
 * One named column in an entity scheme.
 *
 * The constructor stores the name, column type, and optional length, precision, and scale. Later
 * calls set nullability, the default, indexes, visibility flags, the relation, extra validation,
 * and the form field.
 */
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

    public ?string $label = null;

    public ?string $relation = null;

    public ?string $relatedModel = null;

    /** @var list<string|object> */
    public array $extraRules = [];

    protected ?AttributeField $attributeField = null;

    /**
     * Store the column name, type, and optional size.
     *
     * No flag, label, or rule is validated here. Those stay at the property defaults until a setter
     * runs.
     *
     * @param  string  $name  Attribute name. Later exceptions quote this name.
     * @param  ColumnType  $type  Column kind. It selects the default field type and the type validation rules.
     * @param  int|null  $length  Length stored for the column. Null by default. This constructor does not reject a value.
     * @param  int|null  $precision  Precision stored for the column. Null by default. This constructor does not reject a value.
     * @param  int|null  $scale  Scale stored for the column. Null by default. rules() passes it to the column type.
     * @return void
     */
    public function __construct(
        public string $name,
        public ColumnType $type,
        public ?int $length = null,
        public ?int $precision = null,
        public ?int $scale = null,
    ) {}

    /**
     * Mark the column nullable or not.
     *
     * @param  bool  $value  True by default, which sets nullable. False clears it.
     * @return self This attribute.
     */
    public function nullable(bool $value = true): self
    {
        $this->nullable = $value;

        return $this;
    }

    /**
     * Store a default and mark the column as having one.
     *
     * hasDefault becomes true even when the stored value is null.
     *
     * @param  mixed  $value  Default value. Every value is accepted, including null and arrays.
     * @return self This attribute.
     */
    public function default(mixed $value): self
    {
        $this->hasDefault = true;
        $this->default = $value;

        return $this;
    }

    /**
     * Mark the column unsigned or signed.
     *
     * @param  bool  $value  True by default, which sets unsigned. False clears it.
     * @return self This attribute.
     */
    public function unsigned(bool $value = true): self
    {
        $this->unsigned = $value;

        return $this;
    }

    /**
     * Add or remove a plain index.
     *
     * False clears indexed and indexName. True, null, and a string set indexed. Only a string is kept
     * as indexName; true and null store a null name.
     *
     * @param  bool|string|null  $indexName  Index name, true, null, or false. Defaults to null, which adds an unnamed index. False removes the index.
     * @return self This attribute.
     */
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

    /**
     * Add or remove a unique index.
     *
     * False clears unique and uniqueName. True, null, and a string set unique. Only a string is kept
     * as uniqueName; true and null store a null name.
     *
     * @param  bool|string|null  $indexName  Unique index name, true, null, or false. Defaults to null, which adds an unnamed unique index. False removes it.
     * @return self This attribute.
     */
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

    /**
     * Store the column comment.
     *
     * @param  string  $comment  Comment text, including an empty string. It is stored as given.
     * @return self This attribute.
     */
    public function comment(string $comment): self
    {
        $this->comment = $comment;

        return $this;
    }

    /**
     * Set the listable flag.
     *
     * @param  bool  $on  True by default, which marks the column listable. False clears the flag.
     * @return self This attribute.
     */
    public function listable(bool $on = true): self
    {
        $this->listable = $on;

        return $this;
    }

    /**
     * Set the onForm flag.
     *
     * @param  bool  $on  True by default, which marks the column on the form. False clears the flag.
     * @return self This attribute.
     */
    public function form(bool $on = true): self
    {
        $this->onForm = $on;

        return $this;
    }

    /**
     * Set the api flag.
     *
     * @param  bool  $on  True by default, which sets api. False clears the flag.
     * @return self This attribute.
     */
    public function api(bool $on = true): self
    {
        $this->api = $on;

        return $this;
    }

    /**
     * Set whether rules() and itemRules() include this column.
     *
     * @param  bool  $on  True by default. False makes both rule methods return an empty result.
     * @return self This attribute.
     */
    public function manageable(bool $on = true): self
    {
        $this->manageable = $on;

        return $this;
    }

    /**
     * Set the display label.
     *
     * @param  string  $label  Label text. An empty string throws InvalidArgumentException.
     * @return self This attribute.
     */
    public function label(string $label): self
    {
        if ($label === '') {
            throw new InvalidArgumentException("L'etichetta di [{$this->name}] è vuota.");
        }

        $this->label = $label;

        return $this;
    }

    /**
     * Return the label, or the column name when no label was set.
     *
     * @return string The stored label, or name when label is null.
     */
    public function resolvedLabel(): string
    {
        return $this->label ?? $this->name;
    }

    /**
     * Return the form field, creating it when needed.
     *
     * A string type always replaces the stored field with a new AttributeField. Null reuses the stored
     * field, or creates one with defaultFieldType() when none exists. An empty type string is rejected
     * by AttributeField.
     *
     * @param  string|null  $type  Control type. Null, the default, keeps or lazily creates the current field. A string replaces it.
     * @return AttributeField The stored field.
     */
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

    /**
     * Pick the control type that matches this column kind.
     *
     * Boolean, date, and datetime use those field types. Decimal uses decimal. Integer uses number.
     * ForeignId uses relation_select when relatedModel is a string, and text otherwise. String, id,
     * and json use text.
     *
     * @return string The type passed to AttributeField.
     */
    private function defaultFieldType(): string
    {
        return match ($this->type) {
            ColumnType::Boolean => 'boolean',
            ColumnType::Date => 'date',
            ColumnType::DateTime => 'datetime',
            ColumnType::Decimal => 'decimal',
            ColumnType::Integer => 'number',
            ColumnType::ForeignId => is_string($this->relatedModel) ? 'relation_select' : 'text',
            ColumnType::String, ColumnType::Id, ColumnType::Json => 'text',
        };
    }

    /**
     * Append extra validation rules.
     *
     * Each argument is one rule or a list of rules. A list is walked one level deep; a nested list is
     * not flattened and is rejected by the rule check. A rule must be a non-empty string or an object.
     *
     * @param  string|object|array<array-key, string|object>  ...$rules  Rules, or one-level lists of rules. An empty string, or a value that is not a string or object, throws InvalidArgumentException.
     * @return self This attribute.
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

    /**
     * Store a belongs-to relation on a foreign id or json column.
     *
     * Any other column type throws. The relation name and the related model name must both contain
     * text. They are stored on relation and relatedModel.
     *
     * @param  string  $relation  Relation name. An empty string throws InvalidArgumentException.
     * @param  string  $relatedModel  Related model class name. An empty string throws InvalidArgumentException.
     * @return self This attribute.
     */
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

    /**
     * Build the validation rules for this column.
     *
     * An unmanageable column returns an empty list. Otherwise the list starts with the presence rule,
     * then the column type rules for this length and scale, then the extra rules. A unique column
     * appends uniqueRule() and throws when no model was given. A multiple field is rejected unless the
     * column is json, then array is appended, and required and min:1 are appended when the field does
     * not allow empty. Value constraints are appended only when the field is not multiple. Duplicate
     * strings and the same rule object are removed, keeping the first copy.
     *
     * @param  Model|null  $model  Row used by the unique rule. Null is the default. It is accepted when the column is not unique, and it throws InvalidArgumentException when the column is unique.
     * @return list<string|object> The rules, in first-seen order.
     */
    public function rules(?Model $model = null): array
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

        if ($this->unique) {
            if (! $model instanceof Model) {
                throw new InvalidArgumentException("L'unicità di [{$this->name}] chiede il modello.");
            }

            $rules[] = $this->uniqueRule($model);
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
     * Build the per-item rules for a multiple value.
     *
     * An unmanageable column, or a field that is not multiple, returns an empty array. A multiple
     * foreign id, or a multiple column that is not json, throws. When value constraints are empty, the
     * result is still empty. Otherwise the only key is the column name with .* appended.
     *
     * @return array<string, list<string|object>> The item rules, or an empty array when this column has none.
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
     * Choose the required or nullable rule for the field.
     *
     * When the field has overridden the empty rule, the only entry is nullable or required from
     * allowsEmpty(). Otherwise a nullable column contributes nullable, a column without a default
     * contributes required, and a column with a default contributes nothing.
     *
     * @param  AttributeField  $field  Field whose emptyIsOverridden() and allowsEmpty() are read.
     * @return list<string> A one-item list of required or nullable, or an empty list.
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
     * Build the choice and existence constraints for the value.
     *
     * A choices key in the field settings adds Rule::in() of the choice keys, which also rejects an
     * invalid choice map. A string relatedModel adds existsRule().
     *
     * @param  AttributeField  $field  Field whose settings and choices() are read. Its multiple flag is not read here.
     * @return list<string|object> The in rule, the exists rule, both, or neither.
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

    /**
     * Reject a multiple field on a column that cannot store several values.
     *
     * A field that is not multiple returns immediately. A foreign id throws. Any type other than json
     * throws.
     *
     * @param  AttributeField  $field  Field whose multiple() flag is checked. A non-boolean multiple setting throws from that call.
     */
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

    /**
     * Append one extra rule.
     *
     * The value is added to extraRules only after the checks. Objects are stored as the same instance.
     *
     * @param  mixed  $rule  A non-empty string or an object. An empty string, or any other type, throws InvalidArgumentException.
     */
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
     * Drop repeated rules while keeping the first occurrence.
     *
     * A string is identified by its text. An object is identified by spl_object_id(), so two different
     * instances of the same rule both remain.
     *
     * @param  list<string|object>  $rules  Rules to filter, in the order they were collected.
     * @return list<string|object> The first copy of each string and object.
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

    /**
     * Build the unique rule for this column on the model class.
     *
     * Rule::unique() receives the model class and this column name. When the model already exists,
     * ignore() is called with that model.
     *
     * @param  Model  $model  Model that supplies the class. An existing model is ignored by the rule.
     * @return Unique The unique rule.
     */
    private function uniqueRule(Model $model): Unique
    {
        $rule = Rule::unique($model::class, $this->name);

        if ($model->exists) {
            $rule = $rule->ignore($model);
        }

        return $rule;
    }

    /**
     * Build an exists rule against the related model's key.
     *
     * relatedModel must be a class string. The rule targets that model's table and key name. When the
     * model uses SoftDeletes, whereNull() excludes rows whose deleted-at column is set.
     *
     * @return Exists The exists rule. A relatedModel that is not a string throws InvalidArgumentException.
     */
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
