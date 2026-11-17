<?php

namespace Chikara\Resource;

use InvalidArgumentException;

final class Data
{
    /** @var array<string, Attribute> */
    private array $attributes = [];

    public function id(): Attribute
    {
        $attribute = $this->add(new Attribute('id', ColumnType::Id));
        $attribute->onForm = false;
        $attribute->manageable = false;

        return $attribute;
    }

    public function string(string $name, int $length = 255): Attribute
    {
        if ($length < 1) {
            throw new InvalidArgumentException("La lunghezza di [{$name}] deve essere positiva.");
        }

        return $this->add(new Attribute($name, ColumnType::String, length: $length));
    }

    public function integer(string $name): Attribute
    {
        return $this->add(new Attribute($name, ColumnType::Integer));
    }

    public function decimal(string $name, int $precision, int $scale): Attribute
    {
        if ($precision < 1 || $scale < 0 || $scale > $precision) {
            throw new InvalidArgumentException("Precisione decimale non valida per [{$name}].");
        }

        return $this->add(new Attribute($name, ColumnType::Decimal, precision: $precision, scale: $scale));
    }

    public function boolean(string $name): Attribute
    {
        return $this->add(new Attribute($name, ColumnType::Boolean));
    }

    public function date(string $name): Attribute
    {
        return $this->add(new Attribute($name, ColumnType::Date));
    }

    public function dateTime(string $name): Attribute
    {
        return $this->add(new Attribute($name, ColumnType::DateTime));
    }

    public function foreignId(string $name): Attribute
    {
        return $this->add(new Attribute($name, ColumnType::ForeignId));
    }

    public function json(string $name): Attribute
    {
        $attribute = $this->add(new Attribute($name, ColumnType::Json));
        $attribute->listable = false;

        return $attribute;
    }

    public function timestamps(): void
    {
        foreach (['created_at', 'updated_at'] as $name) {
            $attribute = $this->add(new Attribute($name, ColumnType::DateTime));
            $attribute->onForm = false;
            $attribute->manageable = false;
        }
    }

    public function softDeletes(): void
    {
        $attribute = $this->add(new Attribute('deleted_at', ColumnType::DateTime));
        $attribute->nullable = true;
        $attribute->listable = false;
        $attribute->onForm = false;
        $attribute->manageable = false;
    }

    public function find(string $name): ?Attribute
    {
        return $this->attributes[$name] ?? null;
    }

    public function has(string $name): bool
    {
        return isset($this->attributes[$name]);
    }

    public function hasRelation(string $name): bool
    {
        foreach ($this->attributes as $attribute) {
            if ($attribute->relation === $name) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return list<Attribute>
     */
    public function all(): array
    {
        return array_values($this->attributes);
    }

    private function add(Attribute $attribute): Attribute
    {
        if ($attribute->name === '') {
            throw new InvalidArgumentException('Il nome della colonna è vuoto.');
        }

        if (isset($this->attributes[$attribute->name])) {
            throw new InvalidArgumentException("La colonna [{$attribute->name}] è già definita.");
        }

        $this->attributes[$attribute->name] = $attribute;

        return $attribute;
    }
}
