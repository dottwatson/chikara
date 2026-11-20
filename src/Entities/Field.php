<?php

namespace Chikara\Entities;

use InvalidArgumentException;

final class Field
{
    public ?string $label = null;

    public ?string $hint = null;

    public ?string $type = null;

    /** @var array<array-key, mixed>|null */
    public ?array $options = null;

    private bool $hintSpecified = false;

    private function __construct(
        private Attribute $attribute,
    ) {}

    /**
     * @internal Form crea così i campi onForm.
     */
    public static function fromAttribute(Attribute $attribute): self
    {
        return new self($attribute);
    }

    public function attribute(): Attribute
    {
        return $this->attribute;
    }

    public function label(string $label): self
    {
        if ($label === '') {
            throw new InvalidArgumentException('L\'etichetta del campo è vuota.');
        }

        $this->label = $label;

        return $this;
    }

    public function hint(?string $hint): self
    {
        $this->hint = $hint;
        $this->hintSpecified = true;

        return $this;
    }

    public function type(string $type): self
    {
        if ($type === '') {
            throw new InvalidArgumentException('Il tipo di controllo è vuoto.');
        }

        $this->type = $type;

        return $this;
    }

    /**
     * @param  array<array-key, mixed>  $options
     */
    public function options(array $options): self
    {
        $this->options = $options;

        return $this;
    }

    public function resolvedLabel(): string
    {
        if ($this->label !== null) {
            return $this->label;
        }

        return $this->attribute->resolvedLabel();
    }

    public function hintSpecified(): bool
    {
        return $this->hintSpecified;
    }

    public function resolvedHint(): ?string
    {
        if ($this->hintSpecified) {
            return $this->hint;
        }

        return $this->attribute->hint;
    }

    public function resolvedType(): string
    {
        if ($this->type !== null) {
            return $this->type;
        }

        return match ($this->attribute->type) {
            ColumnType::String, ColumnType::Json => 'text',
            ColumnType::Integer, ColumnType::Decimal => 'number',
            ColumnType::Boolean => 'boolean',
            ColumnType::Date => 'date',
            ColumnType::DateTime => 'datetime-local',
            ColumnType::ForeignId => 'select',
            ColumnType::Id => throw new InvalidArgumentException("Il campo [{$this->attribute->name}] non ha un controllo."),
        };
    }

    /**
     * @return array<array-key, mixed>
     */
    public function resolvedOptions(): array
    {
        return $this->options ?? [];
    }
}
