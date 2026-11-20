<?php

namespace Chikara\Entities;

use Closure;
use InvalidArgumentException;

final class Filter
{
    public ?string $type = null;

    /** @var array<array-key, mixed>|null */
    public ?array $options = null;

    public ?string $label = null;

    private function __construct(
        private Attribute $attribute,
    ) {}

    /**
     * @internal Filters crea così il filtro di un campo, anche se poi non lo tiene in lista.
     */
    public static function fromAttribute(Attribute $attribute): self
    {
        return new self($attribute);
    }

    public function attribute(): Attribute
    {
        return $this->attribute;
    }

    public function type(string $type): self
    {
        if ($type === '') {
            throw new InvalidArgumentException('Il tipo di filtro è vuoto.');
        }

        $this->type = $type;

        return $this;
    }

    /**
     * Contenitore delle opzioni aggiuntive. Le voci di una tendina stanno nella chiave `options`.
     *
     * @param  array<array-key, mixed>  $options
     */
    public function options(array $options): self
    {
        $this->options = $options;

        return $this;
    }

    public function label(string $label): self
    {
        if ($label === '') {
            throw new InvalidArgumentException('L\'etichetta del filtro è vuota.');
        }

        $this->label = $label;

        return $this;
    }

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
     * Contenitore passato a options(), senza estrarre chiavi e senza fonderlo col default.
     * Senza chiamata, un filtro relation espone relation e model; gli altri tipi un array vuoto.
     *
     * @return array<array-key, mixed>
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
     * Chiave `logic` del contenitore, se è una Closure. Non la toglie da resolvedOptions().
     */
    public function resolvedLogic(): ?Closure
    {
        $options = $this->resolvedOptions();

        if (! array_key_exists('logic', $options)) {
            return null;
        }

        $logic = $options['logic'];

        if (! $logic instanceof Closure) {
            throw new InvalidArgumentException("La chiave logic del filtro [{$this->attribute->name}] non è una Closure.");
        }

        return $logic;
    }

    public function resolvedLabel(): string
    {
        if ($this->label !== null) {
            return $this->label;
        }

        return $this->attribute->resolvedLabel();
    }
}
