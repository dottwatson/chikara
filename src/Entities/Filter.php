<?php

namespace Chikara\Entities;

use InvalidArgumentException;

/**
 * One column filter, built from a blueprint attribute and optionally overridden.
 *
 * type(), options(), and label() replace the defaults and return the filter. resolvedType() uses
 * the override or the attribute filter widget, and throws when the attribute has none.
 * resolvedOptions() returns the bag passed to options(). Without that call, a relation filter
 * exposes relation and model and every other type exposes an empty array. The options bag is not
 * merged with the default. A select's choices live under the options key inside that bag.
 */
final class Filter
{
    public ?string $type = null;

    /** @var array<array-key, mixed>|null */
    public ?array $options = null;

    public ?string $label = null;

    /**
     * Bind the filter to its attribute. Only fromAttribute() calls this.
     *
     * @param  EntityBlueprintAttribute  $attribute  Attribute this filter belongs to.
     * @return void
     */
    private function __construct(
        private EntityBlueprintAttribute $attribute,
    ) {}

    /**
     * Build a filter for one attribute.
     *
     * Filters uses this even when it later keeps the filter out of the stored list.
     *
     * @param  EntityBlueprintAttribute  $attribute  Attribute this filter belongs to.
     * @return self The new filter, still on the attribute defaults.
     */
    public static function fromAttribute(EntityBlueprintAttribute $attribute): self
    {
        return new self($attribute);
    }

    /**
     * Return the attribute this filter was built from.
     *
     * @return EntityBlueprintAttribute The bound attribute.
     */
    public function attribute(): EntityBlueprintAttribute
    {
        return $this->attribute;
    }

    /**
     * Override the filter widget.
     *
     * @param  string  $type  Widget name. An empty string throws InvalidArgumentException.
     * @return self This filter.
     */
    public function type(string $type): self
    {
        if ($type === '') {
            throw new InvalidArgumentException('Il tipo di filtro è vuoto.');
        }

        $this->type = $type;

        return $this;
    }

    /**
     * Replace the option bag.
     *
     * @param  array<array-key, mixed>  $options  Extra options. A select's choices live under the options key. A logic key, when present, is a Closure checked later by EntityList.
     * @return self This filter.
     */
    public function options(array $options): self
    {
        $this->options = $options;

        return $this;
    }

    /**
     * Override the filter label.
     *
     * @param  string  $label  Label text. An empty string throws InvalidArgumentException.
     * @return self This filter.
     */
    public function label(string $label): self
    {
        if ($label === '') {
            throw new InvalidArgumentException('L\'etichetta del filtro è vuota.');
        }

        $this->label = $label;

        return $this;
    }

    /**
     * Return the widget name.
     *
     * @return string The override, or the attribute filter type. Throws InvalidArgumentException when the attribute has no filter widget and none was set.
     */
    public function resolvedType(): string
    {
        if ($this->type !== null) {
            return $this->type;
        }

        $type = $this->attribute->type->filterType();

        if ($type === null) {
            throw new InvalidArgumentException("Il campo [{$this->attribute->name}] non ha un filtro.");
        }

        return $type;
    }

    /**
     * Return the option bag without merging it with the default.
     *
     * @return array<array-key, mixed> The bag passed to options(). Without that call, a relation filter returns relation and model, and other types return an empty array.
     */
    public function resolvedOptions(): array
    {
        if ($this->options !== null) {
            return $this->options;
        }

        if ($this->resolvedType() === 'relation') {
            return [
                'relation' => $this->attribute->relation,
                'model' => $this->attribute->relatedModel,
            ];
        }

        return [];
    }

    /**
     * Return the label.
     *
     * @return string The override, or the attribute label.
     */
    public function resolvedLabel(): string
    {
        if ($this->label !== null) {
            return $this->label;
        }

        return $this->attribute->resolvedLabel();
    }
}
