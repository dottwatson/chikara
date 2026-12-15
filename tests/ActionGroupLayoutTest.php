<?php

namespace Chikara\Tests;

use Chikara\Actions\Action;
use Chikara\Actions\ActionGroup;
use Chikara\Actions\ActionLayout;
use Chikara\Entities\AbilityChecker;
use InvalidArgumentException;

class ActionGroupLayoutTest extends TestCase
{
    public function test_gap_renders_separate_buttons(): void
    {
        $html = $this->bar()->render(new LayoutAccess, header: true);

        $this->assertSame(ActionLayout::Gap, (new ActionGroup)->layout());
        $this->assertStringContainsString('gap-1', $html);
        $this->assertStringContainsString('href="/copy"', $html);
        $this->assertStringContainsString('href="/csv"', $html);
        $this->assertStringNotContainsString('dropdown-toggle', $html);
    }

    public function test_group_joins_the_buttons_into_one_bar(): void
    {
        $html = $this->bar()->layout(ActionLayout::Group)->render(new LayoutAccess, header: true);

        $this->assertStringContainsString('class="btn-group"', $html);
        $this->assertStringContainsString('href="/copy"', $html);
        $this->assertStringContainsString('href="/csv"', $html);
        $this->assertStringNotContainsString('gap-1', $html);
    }

    public function test_dropdown_puts_the_actions_in_a_menu(): void
    {
        $html = $this->bar()
            ->layout(ActionLayout::Dropdown)
            ->label('Azioni')
            ->render(new LayoutAccess, header: true);

        $this->assertStringContainsString('data-bs-toggle="dropdown"', $html);
        $this->assertStringContainsString('Azioni', $html);
        $this->assertStringContainsString('class="dropdown-item"', $html);
        $this->assertStringContainsString('href="/copy"', $html);
        $this->assertStringContainsString('btn btn-primary dropdown-toggle', $html);
    }

    public function test_a_dropdown_sits_inside_a_joined_bar(): void
    {
        $columns = (new ActionGroup)
            ->layout(ActionLayout::Dropdown)
            ->label('Colonne')
            ->add($this->link('Nome', '/columns/name'));
        $group = (new ActionGroup)
            ->layout(ActionLayout::Group)
            ->add($this->link('Copia', '/copy'), $columns);

        $html = $group->render(new LayoutAccess, header: true);

        $this->assertStringContainsString('class="btn-group"', $html);
        $this->assertStringContainsString('Colonne', $html);
        $this->assertStringContainsString('href="/copy"', $html);
        $this->assertStringContainsString('dropdown-item', $html);
        $this->assertStringContainsString('href="/columns/name"', $html);
    }

    public function test_a_button_group_inside_a_dropdown_is_centered(): void
    {
        $bar = (new ActionGroup)
            ->layout(ActionLayout::Group)
            ->add($this->link('Stampa', '/stampa'));
        $group = (new ActionGroup)
            ->layout(ActionLayout::Dropdown)
            ->label('Seleziona')
            ->add($this->link('Scheda', '/scheda'), $bar);

        $html = $group->render(new LayoutAccess, '1');

        $this->assertSame(1, substr_count($html, 'text-center'));
        $this->assertStringContainsString('<li class="text-center">', $html);
        $this->assertStringContainsString('<li>', $html);
        $this->assertStringContainsString('class="btn-group"', $html);
    }

    public function test_a_row_dropdown_replaces_the_row_id(): void
    {
        $menu = (new ActionGroup)
            ->layout(ActionLayout::Dropdown)
            ->label('Apri')
            ->add($this->link('Scheda', '/items/__ID__'));
        $group = (new ActionGroup)->add($menu);

        $html = $group->render(new LayoutAccess, 'a/b');

        $this->assertStringContainsString('href="/items/a%2Fb"', $html);
        $this->assertStringContainsString('dropdown-item', $html);
    }

    public function test_a_denied_action_stays_out_of_the_menu(): void
    {
        $group = (new ActionGroup)
            ->layout(ActionLayout::Dropdown)
            ->label('Azioni')
            ->add(
                $this->link('Copia', '/copy'),
                $this->link('Nascosta', '/hidden')->ability('hidden'),
            );

        $html = $group->render(new LayoutAccess, header: true);

        $this->assertStringContainsString('href="/copy"', $html);
        $this->assertStringNotContainsString('/hidden', $html);
    }

    public function test_a_dropdown_without_a_label_is_rejected(): void
    {
        $group = (new ActionGroup)
            ->layout(ActionLayout::Dropdown)
            ->add($this->link('Copia', '/copy'));

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('L\'etichetta del gruppo è vuota.');

        $group->render(new LayoutAccess, header: true);
    }

    public function test_a_group_cannot_contain_itself(): void
    {
        $group = new ActionGroup;

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Il gruppo di azioni contiene se stesso.');

        $group->add($group);
    }

    private function bar(): ActionGroup
    {
        return (new ActionGroup)->add(
            $this->link('Copia', '/copy'),
            $this->link('CSV', '/csv'),
        );
    }

    private function link(string $label, string $url): Action
    {
        return (new Action)->label($label)->icon('link')->url($url);
    }
}

final class LayoutAccess implements AbilityChecker
{
    public function allows(?string $ability): bool
    {
        return $ability !== 'hidden';
    }
}
