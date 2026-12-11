<?php

namespace Chikara\Tests;

use Chikara\DataTables\InlineEditor;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

class SurfaceProbeEditor extends InlineEditor
{
    public function render(mixed $value): string
    {
        return '';
    }

    public function validate(): array
    {
        return [];
    }

    public function save(Model $model, mixed $value): void {}

    public function chooseInline(): static
    {
        return $this->inline();
    }

    public function chooseModal(?string $size = null): static
    {
        return $this->modal($size);
    }

    public function chooseOffcanvas(?string $side = null, ?string $width = null): static
    {
        return $this->offcanvas($side, $width);
    }
}

class InlineEditorTest extends TestCase
{
    public function test_inline_sets_the_surface_and_clears_width_size_and_side(): void
    {
        $fromPanel = (new SurfaceProbeEditor('title', 'Title'))
            ->chooseOffcanvas('start', '40px')
            ->chooseInline();

        $this->assertSame('inline', $fromPanel->surface());
        $this->assertNull($fromPanel->width());
        $this->assertNull($fromPanel->side());
        $this->assertNull($fromPanel->size());

        $fromModal = (new SurfaceProbeEditor('title', 'Title'))
            ->chooseModal('lg')
            ->chooseInline();

        $this->assertSame('inline', $fromModal->surface());
        $this->assertNull($fromModal->size());
        $this->assertNull($fromModal->width());
        $this->assertNull($fromModal->side());
    }

    #[TestWith(['50vw'])]
    #[TestWith(['100px'])]
    #[TestWith(['50%'])]
    #[TestWith(['1.5rem'])]
    #[TestWith(['.5em'])]
    public function test_offcanvas_accepts_a_css_width(string $width): void
    {
        $editor = (new SurfaceProbeEditor('title', 'Title'))->chooseOffcanvas('end', $width);

        $this->assertSame('offcanvas', $editor->surface());
        $this->assertSame('end', $editor->side());
        $this->assertSame($width, $editor->width());
        $this->assertNull($editor->size());
    }

    public function test_offcanvas_stores_the_width_unit_in_lowercase(): void
    {
        $editor = (new SurfaceProbeEditor('title', 'Title'))->chooseOffcanvas('end', '50VW');

        $this->assertSame('50vw', $editor->width());
    }

    #[TestWith(['50'])]
    #[TestWith(['50 %'])]
    #[TestWith(['calc(50vw)'])]
    public function test_offcanvas_rejects_a_width_without_a_css_unit(string $width): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('La larghezza vuole un\'unità CSS.');

        (new SurfaceProbeEditor('title', 'Title'))->chooseOffcanvas('end', $width);
    }

    #[TestWith([null])]
    #[TestWith([''])]
    public function test_offcanvas_leaves_the_width_unset_when_it_is_empty(?string $width): void
    {
        $editor = (new SurfaceProbeEditor('title', 'Title'))->chooseOffcanvas('end', $width);

        $this->assertNull($editor->width());
        $this->assertSame('offcanvas', $editor->surface());
        $this->assertSame('end', $editor->side());
    }

    public function test_modal_after_offcanvas_clears_the_width(): void
    {
        $editor = (new SurfaceProbeEditor('title', 'Title'))
            ->chooseOffcanvas('end', '50vw')
            ->chooseModal();

        $this->assertSame('modal', $editor->surface());
        $this->assertNull($editor->width());
        $this->assertNull($editor->side());
    }

    public function test_the_last_surface_call_wins(): void
    {
        $editor = new SurfaceProbeEditor('title', 'Title');

        $this->assertSame('modal', $editor->surface());

        $editor->chooseOffcanvas('end', '50%');

        $this->assertSame('offcanvas', $editor->surface());

        $editor->chooseInline();

        $this->assertSame('inline', $editor->surface());

        $editor->chooseModal('sm');

        $this->assertSame('modal', $editor->surface());
        $this->assertSame('sm', $editor->size());
        $this->assertNull($editor->width());

        $editor->chooseInline();

        $this->assertSame('inline', $editor->surface());
        $this->assertNull($editor->size());
    }
}
