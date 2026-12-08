<?php

namespace Chikara\Entities;

use InvalidArgumentException;

/**
 * The ordered set of attributes a definition scheme declares.
 *
 * Each adder stores one attribute under its column name and returns it so the caller can keep
 * configuring it. A repeated name or an empty name throws. id() is not on the form and not
 * manageable. string() defaults to length 255 and rejects a length below 1. decimal() rejects a
 * non-positive total, a negative scale, or a scale larger than the total. json() is not listable.
 * timestamps() adds created_at and updated_at off the form and not manageable. softDeletes() adds
 * a nullable datetime that is not listable, not on the form, and not manageable.
 */
final class EntityBlueprint
{
    /** @var array<string, EntityBlueprintAttribute> */
    private array $attributes = [];

    /**
     * Add the primary-key attribute.
     *
     * @param  string  $column  Column name. Defaults to "id".
     * @return EntityBlueprintAttribute An auto-increment id that is not on the form and not manageable.
     */
    public function id(string $column = 'id'): EntityBlueprintAttribute
    {
        $attribute = $this->add(new EntityBlueprintAttribute($column, ColumnType::Id));
        $attribute->autoIncrement = true;
        $attribute->onForm = false;
        $attribute->manageable = false;

        return $attribute;
    }

    /**
     * Add a string attribute.
     *
     * @param  string  $column  Column name.
     * @param  int|null  $length  Maximum length. Null becomes 255. A value below 1 throws.
     * @return EntityBlueprintAttribute The string attribute.
     */
    public function string(string $column, ?int $length = null): EntityBlueprintAttribute
    {
        $length ??= 255;

        if ($length < 1) {
            throw new InvalidArgumentException("La lunghezza di [{$column}] deve essere positiva.");
        }

        return $this->add(new EntityBlueprintAttribute($column, ColumnType::String, length: $length));
    }

    /**
     * Add an integer attribute.
     *
     * @param  string  $column  Column name.
     * @param  bool  $autoIncrement  True marks it auto-increment. Defaults to false.
     * @param  bool  $unsigned  True marks it unsigned. Defaults to false.
     * @return EntityBlueprintAttribute The integer attribute.
     */
    public function integer(string $column, bool $autoIncrement = false, bool $unsigned = false): EntityBlueprintAttribute
    {
        $attribute = $this->add(new EntityBlueprintAttribute($column, ColumnType::Integer));
        $attribute->autoIncrement = $autoIncrement;
        $attribute->unsigned = $unsigned;

        return $attribute;
    }

    /**
     * Add a foreign-id attribute.
     *
     * @param  string  $column  Column name.
     * @return EntityBlueprintAttribute The foreign-id attribute.
     */
    public function foreignId(string $column): EntityBlueprintAttribute
    {
        return $this->add(new EntityBlueprintAttribute($column, ColumnType::ForeignId));
    }

    /**
     * Add a decimal attribute.
     *
     * @param  string  $column  Column name.
     * @param  int  $total  Total digits. Defaults to 8. Must be at least 1.
     * @param  int  $places  Digits after the decimal point. Defaults to 2. Must be from 0 through $total.
     * @return EntityBlueprintAttribute The decimal attribute. Throws when the precision is not valid.
     */
    public function decimal(string $column, int $total = 8, int $places = 2): EntityBlueprintAttribute
    {
        if ($total < 1 || $places < 0 || $places > $total) {
            throw new InvalidArgumentException("Precisione decimale non valida per [{$column}].");
        }

        return $this->add(new EntityBlueprintAttribute($column, ColumnType::Decimal, precision: $total, scale: $places));
    }

    /**
     * Add a boolean attribute.
     *
     * @param  string  $column  Column name.
     * @return EntityBlueprintAttribute The boolean attribute.
     */
    public function boolean(string $column): EntityBlueprintAttribute
    {
        return $this->add(new EntityBlueprintAttribute($column, ColumnType::Boolean));
    }

    /**
     * Add a date attribute.
     *
     * @param  string  $column  Column name.
     * @return EntityBlueprintAttribute The date attribute.
     */
    public function date(string $column): EntityBlueprintAttribute
    {
        return $this->add(new EntityBlueprintAttribute($column, ColumnType::Date));
    }

    /**
     * Add a datetime attribute.
     *
     * @param  string  $column  Column name.
     * @param  int|null  $precision  Time precision stored on the attribute. Null leaves it unset.
     * @return EntityBlueprintAttribute The datetime attribute.
     */
    public function dateTime(string $column, ?int $precision = null): EntityBlueprintAttribute
    {
        $attribute = $this->add(new EntityBlueprintAttribute($column, ColumnType::DateTime));
        $attribute->timePrecision = $precision;

        return $attribute;
    }

    /**
     * Add a JSON attribute that is not listable.
     *
     * @param  string  $column  Column name.
     * @return EntityBlueprintAttribute The JSON attribute.
     */
    public function json(string $column): EntityBlueprintAttribute
    {
        $attribute = $this->add(new EntityBlueprintAttribute($column, ColumnType::Json));
        $attribute->listable = false;

        return $attribute;
    }

    /**
     * Add created_at and updated_at, off the form and not manageable.
     *
     * @param  int|null  $precision  Time precision passed to both datetime attributes.
     */
    public function timestamps(?int $precision = null): void
    {
        foreach (['created_at', 'updated_at'] as $column) {
            $attribute = $this->dateTime($column, $precision);
            $attribute->onForm = false;
            $attribute->manageable = false;
        }
    }

    /**
     * Add the soft-delete timestamp, nullable and excluded from the list and the form.
     *
     * @param  string  $column  Column name. Defaults to "deleted_at".
     * @param  int|null  $precision  Time precision.
     * @return EntityBlueprintAttribute The datetime attribute.
     */
    public function softDeletes(string $column = 'deleted_at', ?int $precision = null): EntityBlueprintAttribute
    {
        $attribute = $this->dateTime($column, $precision);
        $attribute->nullable = true;
        $attribute->listable = false;
        $attribute->onForm = false;
        $attribute->manageable = false;

        return $attribute;
    }

    /**
     * Report whether this column was declared.
     *
     * @param  string  $column  Column name.
     * @return bool True when an attribute with that name is stored.
     */
    public function has(string $column): bool
    {
        return isset($this->attributes[$column]);
    }

    /**
     * Return one declared attribute.
     *
     * @param  string  $column  Column name.
     * @return EntityBlueprintAttribute The attribute. Throws InvalidArgumentException when it was not declared.
     */
    public function attribute(string $column): EntityBlueprintAttribute
    {
        if (! isset($this->attributes[$column])) {
            throw new InvalidArgumentException("L'attributo [{$column}] non è definito.");
        }

        return $this->attributes[$column];
    }

    /**
     * Store an attribute under its name.
     *
     * @param  EntityBlueprintAttribute  $attribute  Attribute to store. An empty or repeated name throws.
     * @return EntityBlueprintAttribute The same attribute.
     */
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
     * Return the attributes in declaration order, keyed by column name.
     *
     * @return array<string, EntityBlueprintAttribute> The stored map. The keys are the column names.
     */
    public function all(): array
    {
        return $this->attributes;
    }
}
