<?php

namespace Chikara\Entities;

use Chikara\DataTables\InlineEditor;
use Closure;
use InvalidArgumentException;

final class Column
{
    public ?string $seeAbility = null;

    public ?string $label = null;

    public bool $searchable;

    public bool $orderable;

    public bool $hidden = false;

    public bool $exportable = true;

    public string $align = 'left';

    private bool $seeSpecified = false;

    private ?Closure $render = null;

    private ?Closure $orderQuery = null;

    /**
     * null è l'editor di default del campo, false lo spegne, una class-string è un editor dedicato.
     *
     * @var class-string<InlineEditor>|false|null
     */
    private string|false|null $editor;

    private function __construct(
        public string $name,
        private ?Attribute $attribute = null,
    ) {
        $fromAttribute = $attribute !== null;
        $this->searchable = $fromAttribute;
        $this->orderable = $fromAttribute;
        $this->editor = $fromAttribute ? null : false;
    }

    public static function custom(string $name): self
    {
        if ($name === '') {
            throw new InvalidArgumentException('Il nome della colonna è vuoto.');
        }

        return new self($name);
    }

    /**
     * @internal Listing crea così la colonna di un campo, anche se poi non la tiene in lista.
     */
    public static function fromAttribute(Attribute $attribute): self
    {
        return new self($attribute->name, $attribute);
    }

    public function attribute(): ?Attribute
    {
        return $this->attribute;
    }

    public function see(?string $ability): self
    {
        if ($ability === '') {
            throw new InvalidArgumentException('L\'ability see è vuota.');
        }

        $this->seeAbility = $ability;
        $this->seeSpecified = true;

        return $this;
    }

    public function label(string $label): self
    {
        if ($label === '') {
            throw new InvalidArgumentException('L\'etichetta della colonna è vuota.');
        }

        $this->label = $label;

        return $this;
    }

    public function render(Closure $render): self
    {
        $this->render = $render;

        return $this;
    }

    /**
     * @param  class-string<InlineEditor>|false  $editor
     */
    public function editor(string|false $editor): self
    {
        if ($editor !== false && ! is_subclass_of($editor, InlineEditor::class)) {
            throw new InvalidArgumentException("L'editor [{$editor}] non è una sottoclasse di ".InlineEditor::class.'.');
        }

        $this->editor = $editor;

        return $this;
    }

    public function searchable(bool $searchable = true): self
    {
        $this->searchable = $searchable;

        return $this;
    }

    public function orderable(bool $orderable = true): self
    {
        $this->orderable = $orderable;

        return $this;
    }

    /**
     * La Closure riceve la query della lista e il verso del clic, `asc` o `desc`.
     * Parte solo quando l’utente ordina questa colonna.
     */
    public function orderLogic(Closure $logic): self
    {
        $this->orderQuery = $logic;

        return $this;
    }

    public function resolvedOrderLogic(): ?Closure
    {
        return $this->orderQuery;
    }

    public function hidden(bool $hidden = true): self
    {
        $this->hidden = $hidden;

        return $this;
    }

    public function exportable(bool $exportable = true): self
    {
        $this->exportable = $exportable;

        return $this;
    }

    /**
     * Allineamento di etichetta e dato: left, center o right.
     */
    public function align(string $align): self
    {
        $this->align = self::alignment($align);

        return $this;
    }

    public static function alignment(string $align): string
    {
        if (! in_array($align, ['left', 'center', 'right'], true)) {
            throw new InvalidArgumentException('L\'allineamento della colonna è left, center o right.');
        }

        return $align;
    }

    public function seeSpecified(): bool
    {
        return $this->seeSpecified;
    }

    public function resolvedSee(): ?string
    {
        if ($this->seeSpecified) {
            return $this->seeAbility;
        }

        return $this->attribute?->seeAbility;
    }

    public function resolvedLabel(): string
    {
        if ($this->label !== null) {
            return $this->label;
        }

        if ($this->attribute !== null) {
            return $this->attribute->resolvedLabel();
        }

        return $this->name;
    }

    public function resolvedRender(): ?Closure
    {
        return $this->render;
    }

    /**
     * @return class-string<InlineEditor>|false|null
     */
    public function resolvedEditor(): string|false|null
    {
        return $this->editor;
    }
}
