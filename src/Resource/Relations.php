<?php

namespace Chikara\Resource;

use InvalidArgumentException;

final class Relations
{
    /** @var list<RelationLink> */
    private array $hasMany = [];

    public function __construct(private Data $data) {}

    public function hasMany(string $name, string $relatedModel): void
    {
        if ($name === '' || $relatedModel === '') {
            throw new InvalidArgumentException('La relazione hasMany è incompleta.');
        }

        if ($this->data->has($name) || $this->data->hasRelation($name)) {
            throw new InvalidArgumentException("La relazione [{$name}] collide con un campo.");
        }

        foreach ($this->hasMany as $relation) {
            if ($relation->name === $name) {
                throw new InvalidArgumentException("La relazione [{$name}] è già definita.");
            }
        }

        $this->hasMany[] = new RelationLink($name, $relatedModel);
    }

    /**
     * @return list<RelationLink>
     */
    public function all(): array
    {
        return $this->hasMany;
    }
}
