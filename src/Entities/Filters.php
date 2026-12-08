<?php

namespace Chikara\Entities;

use InvalidArgumentException;

/**
 * The filter set built from the listable attributes of one blueprint.
 *
 * The constructor keeps a filter only for attributes that are listable and whose column type has a
 * filter widget. named() reads that set and returns null for an unknown name. filter() is the
 * explicit lookup: the name must be an attribute of the scheme, and a non-listable or unfilterable
 * attribute still returns a filter built for that call.
 */
final class Filters
{
    /** @var array<string, Filter> */
    private array $filters = [];

    /**
     * Build the default filters from the blueprint.
     *
     * @param  EntityBlueprint  $blueprint  Scheme whose attributes are scanned.
     * @return void
     */
    public function __construct(private EntityBlueprint $blueprint)
    {
        foreach ($this->blueprint->all() as $attribute) {
            if (! $attribute->listable || $attribute->type->filterType() === null) {
                continue;
            }

            $this->filters[$attribute->name] = Filter::fromAttribute($attribute);
        }
    }

    /**
     * Return the stored filter for this attribute name.
     *
     * @param  string  $name  Attribute name.
     * @return Filter|null The filter, or null when this name has no stored filter.
     */
    public function named(string $name): ?Filter
    {
        return $this->filters[$name] ?? null;
    }

    /**
     * Return the filter for a scheme attribute, creating one when it was not stored.
     *
     * @param  string  $name  Attribute name. A name that is not on the blueprint throws InvalidArgumentException.
     * @return Filter The stored filter, or a new one from the attribute when the attribute is not listable or has no filter widget.
     */
    public function filter(string $name): Filter
    {
        if (! $this->blueprint->has($name)) {
            throw new InvalidArgumentException("filter() richiede un attributo dello scheme [{$name}].");
        }

        $attribute = $this->blueprint->attribute($name);

        if (! $attribute->listable || $attribute->type->filterType() === null) {
            return Filter::fromAttribute($attribute);
        }

        return $this->filters[$name];
    }

    /**
     * List the filters the constructor stored.
     *
     * @return list<Filter> Stored filters, in blueprint order.
     */
    public function filters(): array
    {
        return array_values($this->filters);
    }
}
