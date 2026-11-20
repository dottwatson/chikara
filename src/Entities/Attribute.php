<?php

namespace Chikara\Entities;

use InvalidArgumentException;

final class Attribute
{
    public bool $nullable = false;

    public bool $hasDefault = false;

    public mixed $default = null;

    public bool $listable = true;

    public bool $onForm = true;

    public bool $api = true;

    public bool $manageable = true;

    public ?string $explicitCast = null;

    public ?string $label = null;

    public ?string $hint = null;

    public ?string $relation = null;

    public ?string $relatedModel = null;

    public ?string $seeAbility = null;

    public ?string $manageAbility = null;

    /** @var list<string|object> */
    public array $extraRules = [];

    public function __construct(
        public string $name,
        public ColumnType $type,
        public ?int $length = null,
        public ?int $precision = null,
        public ?int $scale = null,
    ) {}

    public function nullable(): self
    {
        $this->nullable = true;

        return $this;
    }

    public function default(mixed $value): self
    {
        $this->hasDefault = true;
        $this->default = $value;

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

    public function hint(?string $hint): self
    {
        $this->hint = $hint;

        return $this;
    }

    public function resolvedLabel(): string
    {
        return $this->label ?? $this->name;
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
        if ($this->type !== ColumnType::ForeignId) {
            throw new InvalidArgumentException("belongsTo è ammesso solo su foreignId [{$this->name}].");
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
     * Regole dei campi compilabili: presenza, tipo, poi validate(), senza duplicati.
     *
     * @return list<string|object>
     */
    public function rules(): array
    {
        if (! $this->manageable) {
            return [];
        }

        $rules = [];

        if ($this->nullable) {
            $rules[] = 'nullable';
        } elseif (! $this->hasDefault) {
            $rules[] = 'required';
        }

        foreach ($this->type->rules($this->length, $this->scale) as $rule) {
            $rules[] = $rule;
        }

        foreach ($this->extraRules as $rule) {
            $rules[] = $rule;
        }

        return $this->dedupe($rules);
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
}
