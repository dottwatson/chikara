<?php

namespace Chikara\DataTables;

use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

/**
 * Editor for one inline column.
 *
 * The subclass draws the control and persists the value. modal() or offcanvas(), called from the
 * constructor, chooses how that control is shown. Display arguments are optional. The package
 * writes the stored value into the element marked data-chikara-editor-input before opening, then
 * dispatches chikara-inline-open. On save it dispatches chikara-inline-sync and reads that
 * element. On close it dispatches chikara-inline-close.
 */
abstract class InlineEditor
{
    private string $surface = 'modal';

    private ?string $size = null;

    private ?string $side = null;

    private ?int $width = null;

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
     * Render the body of the modal or offcanvas.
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
    protected function modal(?string $size = null): static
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
     * @param  int|null  $width  Width as a percentage from 1 to 100, or null to leave the width unset. A value outside that range throws.
     * @return static This editor.
     */
    protected function offcanvas(?string $side = null, ?int $width = null): static
    {
        $normalized = strtolower((string) ($side ?? 'end'));
        $side = match ($normalized) {
            'start', 'sx', 'left' => 'start',
            'end', 'dx', 'right' => 'end',
            default => throw new InvalidArgumentException("Offcanvas side [{$normalized}] is not supported."),
        };

        if ($width !== null && ($width < 1 || $width > 100)) {
            throw new InvalidArgumentException('Offcanvas width must be a percentage between 1 and 100.');
        }

        $this->surface = 'offcanvas';
        $this->side = $side;
        $this->width = $width;
        $this->size = null;

        return $this;
    }

    /**
     * Return the chosen surface.
     *
     * @return string "modal" or "offcanvas". The default is modal.
     */
    public function surface(): string
    {
        return $this->surface;
    }

    /**
     * Return the modal size.
     *
     * @return string|null "sm", "lg", "xl", or null when the default modal size is used or the surface is an offcanvas.
     */
    public function size(): ?string
    {
        return $this->size;
    }

    /**
     * Return the offcanvas side.
     *
     * @return string|null "start" or "end", or null when the surface is a modal.
     */
    public function side(): ?string
    {
        return $this->side;
    }

    /**
     * Return the offcanvas width.
     *
     * @return int|null Percentage from 1 to 100, or null when no width was set.
     */
    public function width(): ?int
    {
        return $this->width;
    }
}
