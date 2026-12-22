<?php

namespace Chikara\Tests;

use Chikara\Actions\Action;
use Chikara\Actions\ActionGroup;
use Chikara\Actions\ActionLayout;
use InvalidArgumentException;

class ActionGroupTest extends TestCase
{
    public function test_a_denied_action_stays_out_of_the_render_and_in_the_list(): void
    {
        $group = new ActionGroup;
        $group->add(
            (new Action)->label('Crea')->icon('plus')->url('/new')->ability('create-record'),
            (new Action)->label('Apri')->icon('external-link')->url('/open/__ID__')->ability('open-record'),
        );

        $this->assertCount(2, $group->actions());
        $this->assertFalse($group->hasVisible());
        $this->assertSame('', $group->render('4'));
        $this->assertSame('', $group->render(header: true));
    }

    public function test_add_appends_and_prepend_keeps_the_argument_order(): void
    {
        $show = (new Action)->name('show')->label('Scheda')->icon('eye')->url('/items/__ID__');
        $edit = (new Action)->name('edit')->label('Modifica')->icon('pencil')->url('/items/__ID__/edit');
        $copy = (new Action)->name('copy')->label('Copia')->icon('copy')->url('/copia/__ID__');
        $archive = (new Action)->name('archive')->label('Archivio')->icon('archive')->url('/archivio/__ID__');
        $print = (new Action)->name('print')->label('Stampa')->icon('printer')->url('/stampa/__ID__');

        $group = (new ActionGroup)->add($show, $edit)->prepend($copy, $archive)->add($print);
        $names = array_map(fn (Action|ActionGroup $item): ?string => $item instanceof Action ? $item->name() : null, $group->actions());

        $this->assertSame(['copy', 'archive', 'show', 'edit', 'print'], $names);
    }

    public function test_remove_drops_a_named_action_and_ignores_a_missing_name(): void
    {
        $menu = (new ActionGroup)
            ->layout(ActionLayout::Dropdown)
            ->label('Altro')
            ->add((new Action)->name('edit')->label('Modifica')->icon('pencil')->url('/items/__ID__/edit'));
        $group = (new ActionGroup)->add(
            (new Action)->name('show')->label('Scheda')->icon('eye')->url('/items/__ID__'),
            (new Action)->name('delete')->label('Elimina')->icon('trash')->url('/items/__ID__')->method('DELETE'),
            $menu,
        );

        $group->remove('delete');
        $group->remove('edit');
        $group->remove('missing');

        $names = [];

        foreach ($group->actions() as $item) {
            if ($item instanceof Action) {
                $names[] = $item->name();
            }
        }

        $this->assertSame(['show'], $names);
        $this->assertSame([], $menu->actions());
    }

    public function test_remove_drops_an_unnamed_action_or_a_group_by_the_same_object(): void
    {
        $plain = (new Action)->label('Nota')->icon('note')->url('/nota/__ID__');
        $menu = (new ActionGroup)->layout(ActionLayout::Dropdown)->label('Altro')->add(
            (new Action)->name('print')->label('Stampa')->icon('printer')->url('/stampa/__ID__'),
        );
        $group = (new ActionGroup)->add($plain, $menu);

        $group->remove('print');
        $group->remove($plain);
        $group->remove($menu);

        $this->assertSame([], $group->actions());
    }

    public function test_to_html_renders_header_buttons(): void
    {
        $group = (new ActionGroup)->add(
            (new Action)->label('Nuovo')->icon('plus')->url('/new'),
        );

        $html = $group->toHtml();

        $this->assertSame($group->render(header: true), $html);
        $this->assertStringContainsString('btn-primary', $html);
        $this->assertStringContainsString('href="/new"', $html);
    }

    public function test_a_repeated_name_is_rejected(): void
    {
        $group = (new ActionGroup)->add(
            (new Action)->name('show')->label('Scheda')->icon('eye')->url('/items/__ID__'),
        );

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Il nome [show] è già usato.');

        $group->add((new Action)->name('show')->label('Altra')->icon('eye')->url('/altra/__ID__'));
    }

    public function test_an_empty_remove_name_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Il nome dell\'azione è vuoto.');

        (new ActionGroup)->remove('');
    }

    public function test_a_row_group_aligns_to_the_start_when_asked(): void
    {
        $html = (new ActionGroup)
            ->add((new Action)->label('Apri')->icon('eye')->url('/open'))
            ->render('1', start: true);

        $this->assertStringContainsString('justify-content-start', $html);
        $this->assertStringNotContainsString('justify-content-end', $html);
    }

    public function test_a_header_group_keeps_the_end_alignment_when_start_is_asked(): void
    {
        $html = (new ActionGroup)
            ->add((new Action)->label('Crea')->icon('plus')->url('/new'))
            ->render(header: true, start: true);

        $this->assertStringContainsString('justify-content-end', $html);
        $this->assertStringNotContainsString('justify-content-start', $html);
    }

    public function test_the_same_action_cannot_be_stored_twice(): void
    {
        $action = (new Action)->label('Nota')->icon('note')->url('/nota');
        $group = (new ActionGroup)->add($action);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('L\'azione è già nel gruppo.');

        $group->prepend($action);
    }
}
