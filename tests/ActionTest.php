<?php

namespace Chikara\Tests;

use Chikara\Actions\Action;
use InvalidArgumentException;

class ActionTest extends TestCase
{
    public function test_label_returns_the_text_written_on_the_action(): void
    {
        $action = new Action;

        $written = $action->label('Giacenze');

        $this->assertSame($action, $written);
        $this->assertSame('Giacenze', $action->label());
    }

    public function test_an_empty_label_is_stored(): void
    {
        $action = (new Action)->label('Copia')->label('');

        $this->assertSame('', $action->label());
    }

    public function test_an_empty_icon_clears_the_stored_name(): void
    {
        $action = (new Action)->icon('printer')->icon('');

        $this->assertSame('', $action->icon());
    }

    public function test_empty_url_is_rejected(): void
    {
        $action = new Action;

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('L\'URL dell\'azione è vuoto.');

        $action->url('');
    }

    public function test_empty_ability_is_rejected(): void
    {
        $action = new Action;

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('L\'ability è vuota.');

        $action->ability('');
    }

    public function test_ability_without_arguments_returns_the_stored_ability(): void
    {
        $action = (new Action)->ability('create-record');

        $this->assertSame('create-record', $action->ability());

        $action->ability(null);

        $this->assertNull($action->ability());
    }

    public function test_blank_without_arguments_reports_the_new_tab_flag(): void
    {
        $action = new Action;

        $this->assertFalse($action->blank());

        $action->blank(true);

        $this->assertTrue($action->blank());
    }

    public function test_method_defaults_to_get_and_accepts_delete(): void
    {
        $action = new Action;

        $this->assertSame('GET', $action->method());

        $action->method('delete');

        $this->assertSame('DELETE', $action->method());
    }

    public function test_a_method_other_than_get_or_delete_is_rejected(): void
    {
        $action = new Action;

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Il metodo dell\'azione non è GET o DELETE.');

        $action->method('POST');
    }

    public function test_icon_stores_the_bare_tabler_name(): void
    {
        $action = (new Action)->icon('ti ti-plus');

        $this->assertSame('plus', $action->icon());
    }

    public function test_an_invalid_icon_name_is_rejected(): void
    {
        $action = new Action;

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Nome di icona Tabler non valido.');

        $action->icon('ti plus!');
    }

    public function test_preset_actions_set_label_icon_and_method(): void
    {
        $create = Action::create('/new');
        $show = Action::show('/items/__ID__');
        $edit = Action::edit('/items/__ID__/edit', 'edit-record');
        $delete = Action::delete('/items/__ID__');

        $this->assertSame('create', $create->name());
        $this->assertSame('New', $create->label());
        $this->assertSame('plus', $create->icon());
        $this->assertSame('GET', $create->method());
        $this->assertSame('/new', $create->url());
        $this->assertNull($create->ability());
        $this->assertSame('show', $show->name());
        $this->assertSame('View', $show->label());
        $this->assertSame('eye', $show->icon());
        $this->assertSame('GET', $show->method());
        $this->assertSame('edit', $edit->name());
        $this->assertSame('Edit', $edit->label());
        $this->assertSame('pencil', $edit->icon());
        $this->assertSame('edit-record', $edit->ability());
        $this->assertSame('delete', $delete->name());
        $this->assertSame('Delete', $delete->label());
        $this->assertSame('trash', $delete->icon());
        $this->assertSame('DELETE', $delete->method());
    }

    public function test_cancel_and_save_presets_set_their_heading_roles(): void
    {
        $cancel = Action::cancel('/list');
        $save = Action::save('chikara-form-1', ['index', 'stay']);

        $this->assertSame('cancel', $cancel->name());
        $this->assertSame('Cancel', $cancel->label());
        $this->assertTrue($cancel->outline());
        $this->assertSame('/list', $cancel->url());
        $this->assertSame('save', $save->name());
        $this->assertSame('Save', $save->label());
    }

    public function test_cancel_renders_a_secondary_header_link(): void
    {
        $html = Action::cancel('/list')->render(header: true);

        $this->assertStringContainsString('btn-outline-secondary', $html);
        $this->assertStringContainsString('href="/list"', $html);
        $this->assertStringContainsString('Cancel', $html);
    }

    public function test_save_renders_a_submit_bound_to_the_form(): void
    {
        $html = Action::save('chikara-form-1', ['index', 'stay'])->render(header: true);

        $this->assertStringContainsString('data-chikara-save', $html);
        $this->assertStringContainsString('form="chikara-form-1"', $html);
        $this->assertStringContainsString('name="after"', $html);
        $this->assertStringContainsString('Save and back', $html);
    }

    public function test_save_without_a_form_id_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('L\'id del form è vuoto.');

        Action::save('', ['index']);
    }

    public function test_save_without_known_choices_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Le scelte di salvataggio sono vuote.');

        Action::save('chikara-form-1', ['later']);
    }

    public function test_an_empty_name_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Il nome dell\'azione è vuoto.');

        (new Action)->name('');
    }

    public function test_render_puts_the_encoded_row_id_in_the_url(): void
    {
        $html = (new Action)
            ->label('Apri')
            ->icon('external-link')
            ->url('/open/__ID__')
            ->render('a/b');

        $this->assertStringContainsString('href="/open/a%2Fb"', $html);
        $this->assertStringContainsString('ti-external-link', $html);
    }

    public function test_blank_true_renders_a_link_that_opens_a_new_tab(): void
    {
        $html = (new Action)
            ->label('Giacenze')
            ->icon('download')
            ->url('/stock')
            ->blank(true)
            ->render(header: true);

        $this->assertStringContainsString('target="_blank"', $html);
        $this->assertStringContainsString('rel="noopener noreferrer"', $html);
        $this->assertStringContainsString('btn-primary', $html);
    }

    public function test_render_with_only_an_icon_omits_the_text(): void
    {
        $html = (new Action)->icon('printer')->url('/stampa')->render();

        $this->assertStringContainsString('ti-printer', $html);
        $this->assertStringNotContainsString('aria-hidden', $html);
        $this->assertSame('', trim(strip_tags($html)));
    }

    public function test_render_with_only_a_label_omits_the_icon(): void
    {
        $html = (new Action)->label('Stampa')->url('/stampa')->render();

        $this->assertStringContainsString('Stampa', $html);
        $this->assertStringNotContainsString('ti-', $html);
    }

    public function test_render_without_a_label_or_an_icon_is_rejected(): void
    {
        $action = (new Action)->url('/stampa');

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('L\'azione non ha etichetta né icona.');

        $action->render();
    }

    public function test_render_without_a_url_is_rejected(): void
    {
        $action = (new Action)->label('Apri')->icon('eye');

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('L\'URL dell\'azione è vuoto.');

        $action->render();
    }

    public function test_an_action_without_an_ability_is_visible(): void
    {
        $action = (new Action)->label('Apri')->icon('eye')->url('/open');

        $this->assertTrue($action->visible());
    }
}
