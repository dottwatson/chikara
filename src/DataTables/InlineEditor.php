<?php

namespace Chikara\DataTables;

use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

/**
 * Editor for one inline column.
 *
 * The subclass draws the control and persists the value. modal(), offcanvas(), or inline() choose
 * how that control is shown. They are public, so the constructor and a column closure can call
 * them. The closure runs after the constructor, and the last of those calls wins. Display
 * arguments are optional. The package writes the stored value into the element marked
 * data-chikara-editor-input before opening, then dispatches chikara-inline-open. On save it
 * dispatches chikara-inline-sync and reads that element. On close it dispatches chikara-inline-close.
 */
abstract class InlineEditor
{
    private string $surface = 'modal';

    private ?string $size = null;

    private ?string $side = null;

    private ?string $width = null;

    /**
     * Store the column name and the caption shown in the editor.
     *
     * @param  string  $name  Column name.
     * @param  string  $label  Caption.
     * @return void
     */
    public function __construct(
        public string $name,
        public string $label,
    ) {}

    /**
     * Render the body of the modal, offcanvas, or inline cell.
     *
     * @param  mixed  $value  Stored cell value.
     * @return string HTML, usually a Blade view.
     */
    abstract public function render(mixed $value): string;

    /**
     * Return the Laravel rules for the submitted value.
     *
     * @return list<string>|array<string, mixed> Rules passed to the validator.
     */
    abstract public function validate(): array;

    /**
     * Persist the submitted value on the row.
     *
     * @param  Model  $model  Row being edited.
     * @param  mixed  $value  Submitted value, already available to the subclass.
     */
    abstract public function save(Model $model, mixed $value): void;

    /**
     * Show this editor in a modal.
     *
     * @param  string|null  $size  Bootstrap modal size: "sm", "lg", "xl", or null for the default. An empty string is treated as null. Any other size throws.
     * @return static This editor.
     */
    public function modal(?string $size = null): static
    {
        $size = $size === null || $size === '' ? null : strtolower($size);

        if ($size !== null && ! in_array($size, ['sm', 'lg', 'xl'], true)) {
            throw new InvalidArgumentException("Modal size [{$size}] is not supported.");
        }

        $this->surface = 'modal';
        $this->size = $size;
        $this->side = null;
        $this->width = null;

        return $this;
    }

    /**
     * Show this editor in an offcanvas panel.
     *
     * @param  string|null  $side  "start", "end", "sx", "dx", "left", or "right". Null means end. start, sx, and left become start. end, dx, and right become end. Anything else throws.
     * @param  string|null  $width  CSS length with a unit (px, em, rem, %, vw, vh, vmin, vmax, ch, ex), or null or an empty string to leave the width unset. A value without a unit throws.
     * @return static This editor.
     */
    public function offcanvas(?string $side = null, ?string $width = null): static
    {
        $normalized = strtolower((string) ($side ?? 'end'));
        $side = match ($normalized) {
            'start', 'sx', 'left' => 'start',
            'end', 'dx', 'right' => 'end',
            default => throw new InvalidArgumentException("Offcanvas side [{$normalized}] is not supported."),
        };

        $this->surface = 'offcanvas';
        $this->side = $side;
        $this->width = $this->cssWidth($width);
        $this->size = null;

        return $this;
    }

    /**
     * Show this editor inside the cell.
     *
     * Clears the modal size and the offcanvas side and width.
     *
     * @return static This editor.
     */
    public function inline(): static
    {
        $this->surface = 'inline';
        $this->size = null;
        $this->side = null;
        $this->width = null;

        return $this;
    }

    /**
     * Accept a CSS length, or no width at all.
     *
     * Null and an empty string leave the width unset. Any other value must be an integer or a
     * decimal attached to a unit, with no space. The stored unit is lowercase.
     *
     * @param  string|null  $width  Requested width.
     * @return string|null Normalized length, or null when the width is unset.
     */
    private function cssWidth(?string $width): ?string
    {
        if ($width === null) {
            return null;
        }

        $width = trim($width);

        if ($width === '') {
            return null;
        }

        if (preg_match('/^(?<number>\d+(?:\.\d+)?|\.\d+)(?<unit>px|em|rem|%|vw|vh|vmin|vmax|ch|ex)$/i', $width, $matches) !== 1) {
            throw new InvalidArgumentException('La larghezza vuole un\'unità CSS.');
        }

        return $matches['number'].strtolower($matches['unit']);
    }

    /**
     * Return the chosen surface.
     *
     * @return string "modal", "offcanvas", or "inline". The default is modal.
     */
    public function surface(): string
    {
        return $this->surface;
    }

    /**
     * Return the modal size.
     *
     * @return string|null "sm", "lg", "xl", or null when the default modal size is used or the surface is not a modal.
     */
    public function size(): ?string
    {
        return $this->size;
    }

    /**
     * Return the offcanvas side.
     *
     * @return string|null "start" or "end", or null when the surface is not an offcanvas.
     */
    public function side(): ?string
    {
        return $this->side;
    }

    /**
     * Return the offcanvas width.
     *
     * @return string|null CSS length with a unit, or null when no width was set.
     */
    public function width(): ?string
    {
        return $this->width;
    }

    /**
     * Write one column, storing an empty string as null.
     *
     * @param  Model  $model  Row being edited. The column name is the editor name.
     * @param  mixed  $value  Submitted value. An empty string is stored as null.
     */
    protected function persist(Model $model, mixed $value): void
    {
        if ($value === '') {
            $value = null;
        }

        $model->update([
            $this->name => $value,
        ]);
    }
}
