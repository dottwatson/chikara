<?php

namespace Chikara\Entities;

use InvalidArgumentException;

final class EntityBlueprint
{
    /** @var array<string, EntityBlueprintAttribute> */
    private array $attributes = [];

    public function id(string $column = 'id'): EntityBlueprintAttribute
    {
        $attribute = $this->add(new EntityBlueprintAttribute($column, ColumnType::Id));
        $attribute->autoIncrement = true;
        $attribute->onForm = false;
        $attribute->manageable = false;

        return $attribute;
    }

    public function string(string $column, ?int $length = null): EntityBlueprintAttribute
    {
        $length ??= 255;

        if ($length < 1) {
            throw new InvalidArgumentException("La lunghezza di [{$column}] deve essere positiva.");
        }

        return $this->add(new EntityBlueprintAttribute($column, ColumnType::String, length: $length));
    }

    public function integer(string $column, bool $autoIncrement = false, bool $unsigned = false): EntityBlueprintAttribute
    {
        $attribute = $this->add(new EntityBlueprintAttribute($column, ColumnType::Integer));
        $attribute->autoIncrement = $autoIncrement;
        $attribute->unsigned = $unsigned;

        return $attribute;
    }

    public function foreignId(string $column): EntityBlueprintAttribute
    {
        return $this->add(new EntityBlueprintAttribute($column, ColumnType::ForeignId));
    }

    public function decimal(string $column, int $total = 8, int $places = 2): EntityBlueprintAttribute
    {
        if ($total < 1 || $places < 0 || $places > $total) {
            throw new InvalidArgumentException("Precisione decimale non valida per [{$column}].");
        }

        return $this->add(new EntityBlueprintAttribute($column, ColumnType::Decimal, precision: $total, scale: $places));
    }

    public function boolean(string $column): EntityBlueprintAttribute
    {
        return $this->add(new EntityBlueprintAttribute($column, ColumnType::Boolean));
    }

    public function date(string $column): EntityBlueprintAttribute
    {
        return $this->add(new EntityBlueprintAttribute($column, ColumnType::Date));
    }

    public function dateTime(string $column, ?int $precision = null): EntityBlueprintAttribute
    {
        $attribute = $this->add(new EntityBlueprintAttribute($column, ColumnType::DateTime));
        $attribute->timePrecision = $precision;

        return $attribute;
    }

    public function json(string $column): EntityBlueprintAttribute
    {
        $attribute = $this->add(new EntityBlueprintAttribute($column, ColumnType::Json));
        $attribute->listable = false;

        return $attribute;
    }

    public function timestamps(?int $precision = null): void
    {
        foreach (['created_at', 'updated_at'] as $column) {
            $attribute = $this->dateTime($column, $precision);
            $attribute->onForm = false;
            $attribute->manageable = false;
        }
    }

    public function softDeletes(string $column = 'deleted_at', ?int $precision = null): EntityBlueprintAttribute
    {
        $attribute = $this->dateTime($column, $precision);
        $attribute->nullable = true;
        $attribute->listable = false;
        $attribute->onForm = false;
        $attribute->manageable = false;

        return $attribute;
    }

    public function has(string $column): bool
    {
        return isset($this->attributes[$column]);
    }

    public function attribute(string $column): EntityBlueprintAttribute
    {
        if (! isset($this->attributes[$column])) {
            throw new InvalidArgumentException("L'attributo [{$column}] non è definito.");
        }

        return $this->attributes[$column];
    }

    private function add(EntityBlueprintAttribute $attribute): EntityBlueprintAttribute
    {
        if ($attribute->name === '') {
            throw new InvalidArgumentException('Il nome dell\'attributo è vuoto.');
        }

        if (isset($this->attributes[$attribute->name])) {
            throw new InvalidArgumentException("L'attributo [{$attribute->name}] è già definito.");
        }

        $this->attributes[$attribute->name] = $attribute;

        return $attribute;
    }

    /**
     * @return list<EntityBlueprintAttribute>
     */
    public function all(): array
    {
        return $this->attributes;
    }

}
