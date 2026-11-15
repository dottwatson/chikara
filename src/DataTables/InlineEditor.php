<?php

namespace Chikara\DataTables;

use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

/**
 * Editor for one inline column. The subclass draws the control and persists
 * the value. modal() or offcanvas(), called from the constructor, chooses
 * how that control is shown. Display arguments are optional.
 */
abstract class InlineEditor
{
    private string $surface = 'modal';

    private ?string $size = null;

    private ?string $side = null;

    private ?int $width = null;

    public function __construct(
        public string $name,
        public string $label,
    ) {}

    /**
     * Body of the modal or offcanvas, usually a Blade view. The package writes
     * the stored value into [data-chikara-editor-input] before opening, then
     * dispatches chikara-inline-open. On save it dispatches chikara-inline-sync
     * and reads that element. On close it dispatches chikara-inline-close.
     */
    abstract public function render(mixed $value): string;

    /**
     * Laravel rules for the submitted value.
     *
     * @return list<string>|array<string, mixed>
     */
    abstract public function validate(): array;

    abstract public function save(Model $model, mixed $value): void;

    /**
     * @param  'sm'|'lg'|'xl'|null  $size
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
     * @param  'start'|'end'|'sx'|'dx'|'left'|'right'|null  $side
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

    public function surface(): string
    {
        return $this->surface;
    }

    public function size(): ?string
    {
        return $this->size;
    }

    public function side(): ?string
    {
        return $this->side;
    }

    public function width(): ?int
    {
        return $this->width;
    }
}
