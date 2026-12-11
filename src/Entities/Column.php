<?php

namespace Chikara\Entities;

use Chikara\DataTables\InlineEditor;
use Closure;
use InvalidArgumentException;

/**
 * One list column, either taken from a blueprint attribute or added by hand.
 *
 * A column built from an attribute starts orderable. A custom column starts not orderable. Both
 * start not searchable and with the editor off. editor(true), also the call with
 * no arguments, stores null on an attribute column, which is the field default. The same call on
 * a custom column changes nothing. editor(false) turns the editor off and drops any closure. A
 * class-string stores that InlineEditor subclass. A closure, as the only argument or as the
 * second argument, configures the editor instance after it is constructed. The last call replaces
 * both the choice and the closure, except editor(true) on a custom column, which leaves the
 * stored choice and the stored closure as they are. see(), label(), render(), searchable(), orderable(), orderLogic(),
 * hidden(), exportable(), and align() override their defaults and return the column. resolvedSee()
 * is null until see() was called, including a call that passed null. An empty ability, label, or
 * column name is rejected. Alignment is only left, center, or right.
 */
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

    private bool $searchSpecified = false;

    private ?Closure $render = null;

    private ?Closure $orderQuery = null;

    /**
     * false keeps the editor off. null is the field default, stored by editor(true) on an attribute column. A class-string is a dedicated editor.
     *
     * @var class-string<InlineEditor>|false|null
     */
    private string|false|null $editor;

    private ?Closure $editorConfigure = null;

    /**
     * Store the name and the optional attribute. Only the static constructors call this.
     *
     * @param  string  $name  Column name.
     * @param  EntityBlueprintAttribute|null  $attribute  Attribute this column came from. Null for a custom column, which is not orderable. Either kind starts not searchable and with the editor off.
     * @return void
     */
    private function __construct(
        public string $name,
        private ?EntityBlueprintAttribute $attribute = null,
    ) {
        $fromAttribute = $attribute !== null;
        $this->searchable = false;
        $this->orderable = $fromAttribute;
        $this->editor = false;
    }

    /**
     * Build a column that does not come from the scheme.
     *
     * @param  string  $name  Column name. An empty name throws InvalidArgumentException.
     * @return self The custom column.
     */
    public static function custom(string $name): self
    {
        if ($name === '') {
            throw new InvalidArgumentException('Il nome della colonna è vuoto.');
        }

        return new self($name);
    }

    /**
     * Build a column from a blueprint attribute.
     *
     * Listing uses this even when it later keeps the column out of the visible list.
     *
     * @param  EntityBlueprintAttribute  $attribute  Attribute this column represents.
     * @return self The field column.
     */
    public static function fromAttribute(EntityBlueprintAttribute $attribute): self
    {
        return new self($attribute->name, $attribute);
    }

    /**
     * Return the attribute this column was built from.
     *
     * @return EntityBlueprintAttribute|null The attribute, or null for a custom column.
     */
    public function attribute(): ?EntityBlueprintAttribute
    {
        return $this->attribute;
    }

    /**
     * Set the named ability that gates this column.
     *
     * @param  string|null  $ability  Ability passed to AbilityChecker. Null means no extra ability. An empty string throws.
     * @return self This column. The call is remembered, so resolvedSee() returns this value instead of null.
     */
    public function see(?string $ability): self
    {
        if ($ability === '') {
            throw new InvalidArgumentException('L\'ability see è vuota.');
        }

        $this->seeAbility = $ability;
        $this->seeSpecified = true;

        return $this;
    }

    /**
     * Override the column label.
     *
     * @param  string  $label  Label text. An empty string throws.
     * @return self This column.
     */
    public function label(string $label): self
    {
        if ($label === '') {
            throw new InvalidArgumentException('L\'etichetta della colonna è vuota.');
        }

        $this->label = $label;

        return $this;
    }

    /**
     * Replace the cell output with a closure.
     *
     * @param  Closure  $render  Closure that receives the row model and returns the cell value.
     * @return self This column.
     */
    public function render(Closure $render): self
    {
        $this->render = $render;

        return $this;
    }

    /**
     * Choose the inline editor.
     *
     * True, the default, turns on the field editor of an attribute column by storing null, and
     * keeps the closure of this call. On a custom column true is ignored: the stored editor and
     * the stored closure stay as they are, and the closure of this call is dropped. False turns
     * the editor off and drops the closure, including one stored by an earlier call. A class-string
     * stores that InlineEditor subclass and the closure of this call. Null, when the closure is
     * omitted, replaces a closure stored earlier. A Closure passed as the only argument is the
     * same as true with that closure.
     *
     * @param  true|class-string<InlineEditor>|false|Closure(InlineEditor): mixed  $editor  True for the field default, an InlineEditor subclass, false to turn the editor off, or a closure that configures the default editor. A class that is not an InlineEditor subclass throws. True on a custom column changes nothing. The native type includes Closure because a closure is not bool or string.
     * @param  Closure(InlineEditor): mixed|null  $configure  Closure that receives the constructed editor. Ignored when $editor is already a Closure. Dropped when the editor is turned off, when this call is true on a custom column, or when the resolved type has no default class.
     * @return self This column.
     */
    public function editor(bool|string|Closure $editor = true, ?Closure $configure = null): self
    {
        if ($editor instanceof Closure) {
            $configure = $editor;
            $editor = true;
        }

        if ($editor === true) {
            if ($this->attribute !== null) {
                $this->editor = null;
                $this->editorConfigure = $configure;
            }

            return $this;
        }

        if ($editor === false) {
            $this->editor = false;
            $this->editorConfigure = null;

            return $this;
        }

        if (! is_subclass_of($editor, InlineEditor::class)) {
            throw new InvalidArgumentException("L'editor [{$editor}] non è una sottoclasse di ".InlineEditor::class.'.');
        }

        $this->editor = $editor;
        $this->editorConfigure = $configure;

        return $this;
    }

    /**
     * Turn the global search on or off for this column and mark the choice as explicit.
     *
     * @param  bool  $searchable  True includes the column. Defaults to true.
     * @return self This column.
     */
    public function searchable(bool $searchable = true): self
    {
        $this->searchable = $searchable;
        $this->searchSpecified = true;

        return $this;
    }

    /**
     * Report whether searchable() was called.
     *
     * @return bool True after searchable(), so SearchableColumn keeps this choice instead of the text-type fallback.
     */
    public function searchSpecified(): bool
    {
        return $this->searchSpecified;
    }

    /**
     * Turn header sorting on or off.
     *
     * @param  bool  $orderable  True allows sorting. Defaults to true.
     * @return self This column.
     */
    public function orderable(bool $orderable = true): self
    {
        $this->orderable = $orderable;

        return $this;
    }

    /**
     * Sort this column with a closure when the user clicks its header.
     *
     * The closure receives the list query and the direction, asc or desc. It runs only for this
     * column.
     *
     * @param  Closure  $logic  Sort closure.
     * @return self This column.
     */
    public function orderLogic(Closure $logic): self
    {
        $this->orderQuery = $logic;

        return $this;
    }

    /**
     * Return the sort closure, if one was set.
     *
     * @return Closure|null The closure passed to orderLogic(), or null.
     */
    public function resolvedOrderLogic(): ?Closure
    {
        return $this->orderQuery;
    }

    /**
     * Hide or show the column.
     *
     * @param  bool  $hidden  True hides it. Defaults to true.
     * @return self This column.
     */
    public function hidden(bool $hidden = true): self
    {
        $this->hidden = $hidden;

        return $this;
    }

    /**
     * Include or exclude the column from the export buttons.
     *
     * @param  bool  $exportable  True includes it. Defaults to true.
     * @return self This column.
     */
    public function exportable(bool $exportable = true): self
    {
        $this->exportable = $exportable;

        return $this;
    }

    /**
     * Set the alignment of the label and the cell.
     *
     * @param  string  $align  "left", "center", or "right". Any other value throws.
     * @return self This column.
     */
    public function align(string $align): self
    {
        $this->align = self::alignment($align);

        return $this;
    }

    /**
     * Accept only left, center, or right.
     *
     * @param  string  $align  Candidate alignment.
     * @return string The same alignment. Throws InvalidArgumentException for any other value.
     */
    public static function alignment(string $align): string
    {
        if (! in_array($align, ['left', 'center', 'right'], true)) {
            throw new InvalidArgumentException('L\'allineamento della colonna è left, center o right.');
        }

        return $align;
    }

    /**
     * Report whether see() was called.
     *
     * @return bool True after see().
     */
    public function seeSpecified(): bool
    {
        return $this->seeSpecified;
    }

    /**
     * Return the ability that gates this column.
     *
     * @return string|null The ability passed to see(), including null when see(null) was called. Null when see() was never called.
     */
    public function resolvedSee(): ?string
    {
        if ($this->seeSpecified) {
            return $this->seeAbility;
        }

        return null;
    }

    /**
     * Return the label.
     *
     * @return string The override, or the attribute label, or the column name when there is no attribute.
     */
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

    /**
     * Return the cell renderer.
     *
     * @return Closure|null The closure passed to render(), or null.
     */
    public function resolvedRender(): ?Closure
    {
        return $this->render;
    }

    /**
     * Return the editor choice.
     *
     * @return class-string<InlineEditor>|false|null An editor class, false when the editor is off, or null for the field default after editor(true) on an attribute column.
     */
    public function resolvedEditor(): string|false|null
    {
        return $this->editor;
    }

    /**
     * Return the closure that configures the editor instance.
     *
     * @return Closure(InlineEditor): mixed|null The closure from the last editor() call that kept one, or null when the editor is off or no closure was kept.
     */
    public function resolvedEditorConfigure(): ?Closure
    {
        return $this->editorConfigure;
    }
}
