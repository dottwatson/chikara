<?php

namespace Chikara\Tests;

use Chikara\Chikara;
use Chikara\Http\Entities\EntityScreen;
use Chikara\Menu\Menu;
use Chikara\Menu\MenuItem;
use Illuminate\Contracts\Auth\Authenticatable;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Test;

class MenuTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Chikara::flush();
    }

    #[Test]
    public function test_numeric_order_sorts_each_bar(): void
    {
        Chikara::menu(function (Menu $menu): void {
            $menu->link('Secondo', '/due')->position('topbar')->order(2);
            $menu->link('Primo', '/uno')->position('sidebar')->order(1);
            $menu->link('Terzo', '/tre')->position('topbar')->order(30);
            $menu->external('https://example.test', 'https://example.test')->position('topbar')->order(3);
        });

        $this->assertSame(['Secondo', 'https://example.test', 'Terzo'], array_map(
            fn (MenuItem $item): string => $item->label,
            Chikara::topbarItems(),
        ));
        $this->assertSame(['Secondo', 'https://example.test', 'Terzo'], array_map(
            fn (MenuItem $item): string => $item->label,
            Chikara::menuItems(),
        ));
        $this->assertSame(['Primo'], array_map(
            fn (MenuItem $item): string => $item->label,
            Chikara::sidebarItems(),
        ));
        $this->assertSame('https://example.test', Chikara::topbarItems()[1]->url());
    }

    #[Test]
    public function test_both_puts_the_same_item_on_the_two_bars(): void
    {
        Chikara::menu(function (Menu $menu): void {
            $menu->link('Comune', '/comune')->position('both')->order(1);
        });

        $this->assertSame('Comune', Chikara::topbarItems()[0]->label);
        $this->assertSame(Chikara::topbarItems()[0], Chikara::sidebarItems()[0]);
    }

    #[Test]
    public function test_two_screens_share_one_group(): void
    {
        Chikara::menu(function (Menu $menu): void {
            $menu->group('Insieme', 2)->position('topbar')->list(MenuListOnly::class, 'Uno', null, 2);
            $menu->group('Insieme', 2)->position('topbar')->list(MenuCreateOnly::class, 'Due', null, 1);
            $menu->group('Dopo', 3)->position('sidebar')->link('Voce', '/voce', null, 1);
        });

        $top = Chikara::topbarItems();
        $this->assertCount(1, $top);
        $this->assertSame('Insieme', $top[0]->label);
        $this->assertSame(['Due', 'Uno'], array_map(
            fn (MenuItem $item): string => $item->label,
            $top[0]->children,
        ));
        $this->assertSame('Dopo', Chikara::sidebarItems()[0]->label);
    }

    #[Test]
    public function test_list_and_create_follow_the_screen_gates(): void
    {
        Chikara::menu(function (Menu $menu): void {
            $menu->group('Aperto', 1)
                ->position('topbar')
                ->list(MenuListOnly::class, 'Solo lista', 'list', 1)
                ->create(MenuListOnly::class, 'Crea chiuso', 'plus', 2);
            $menu->group('Inverso', 2)
                ->position('topbar')
                ->list(MenuCreateOnly::class, 'Lista chiusa', null, 1)
                ->create(MenuCreateOnly::class, 'Solo crea', null, 2);
            $menu->group('Vuoto', 3)
                ->position('sidebar')
                ->list(MenuClosed::class, 'Nascosto', null, 1)
                ->create(MenuClosed::class, 'Nascosto crea', null, 2);
        });

        $open = Chikara::topbarItems()[0];
        $this->assertTrue($open->visible());
        $this->assertTrue($open->children[0]->visible());
        $this->assertFalse($open->children[1]->visible());
        $this->assertSame('ti ti-list', $open->children[0]->iconClass());

        $inverse = Chikara::topbarItems()[1];
        $this->assertFalse($inverse->children[0]->visible());
        $this->assertTrue($inverse->children[1]->visible());
        $this->assertTrue($inverse->visible());

        $this->assertFalse(Chikara::sidebarItems()[0]->visible());
    }

    #[Test]
    public function test_a_divider_stays_between_links_on_a_bar_and_inside_a_group(): void
    {
        Chikara::menu(function (Menu $menu): void {
            $menu->divider('Prima', 'sidebar');
            $menu->link('Pannello', '/pannello')->position('sidebar');
            $menu->divider(null, 'sidebar');
            $menu->group('Fornitori')->position('sidebar')
                ->link('Elenco', '/elenco')
                ->divider()
                ->link('Bacheca', '/bacheca');
        });

        $shown = MenuItem::present(Chikara::sidebarItems());

        $this->assertSame(['Pannello', '', 'Fornitori'], array_map(
            fn (MenuItem $item): string => $item->label,
            $shown,
        ));
        $this->assertTrue($shown[1]->isDivider());
        $this->assertSame(['Elenco', '', 'Bacheca'], array_map(
            fn (MenuItem $item): string => $item->label,
            MenuItem::present($shown[2]->children),
        ));
    }

    #[Test]
    public function test_flush_clears_the_menu(): void
    {
        Chikara::menu(function (Menu $menu): void {
            $menu->link('A', '/a')->position('sidebar');
        });
        Chikara::flush();

        $this->assertSame([], Chikara::topbarItems());
        $this->assertSame([], Chikara::sidebarItems());
    }

    #[Test]
    public function test_icon_names_are_tabler_names(): void
    {
        $item = MenuItem::make('A', '/a')->icon('TI-notebook');

        $this->assertSame('ti ti-notebook', $item->iconClass());

        $this->expectException(InvalidArgumentException::class);
        MenuItem::make('A', '/a')->icon('home page');
    }

    #[Test]
    public function test_missing_flags_leave_both_bars_on(): void
    {
        $config = config('chikara');
        unset($config['topbar'], $config['sidebar']);
        config(['chikara' => $config]);

        $this->assertTrue(Chikara::topbarEnabled());
        $this->assertTrue(Chikara::sidebarEnabled());

        config(['chikara.topbar' => false, 'chikara.sidebar' => false]);

        $this->assertFalse(Chikara::topbarEnabled());
        $this->assertFalse(Chikara::sidebarEnabled());
    }
}

class MenuListOnly extends EntityScreen
{
    public static function slug(): string
    {
        return 'menu-list-only';
    }

    public static function model(): string
    {
        return self::class;
    }

    public static function listing(): ?string
    {
        return null;
    }

    public static function definition(): ?string
    {
        return null;
    }

    public function singular(): string
    {
        return 'Lista';
    }

    public function plural(): string
    {
        return 'Liste';
    }

    public function canList(?Authenticatable $user): bool
    {
        return true;
    }

    public function canCreate(?Authenticatable $user): bool
    {
        return false;
    }
}

class MenuCreateOnly extends EntityScreen
{
    public static function slug(): string
    {
        return 'menu-create-only';
    }

    public static function model(): string
    {
        return self::class;
    }

    public static function listing(): ?string
    {
        return null;
    }

    public static function definition(): ?string
    {
        return null;
    }

    public function singular(): string
    {
        return 'Crea';
    }

    public function plural(): string
    {
        return 'Crea';
    }

    public function canList(?Authenticatable $user): bool
    {
        return false;
    }

    public function canCreate(?Authenticatable $user): bool
    {
        return true;
    }
}

class MenuClosed extends EntityScreen
{
    public static function slug(): string
    {
        return 'menu-closed';
    }

    public static function model(): string
    {
        return self::class;
    }

    public static function listing(): ?string
    {
        return null;
    }

    public static function definition(): ?string
    {
        return null;
    }

    public function singular(): string
    {
        return 'Chiuso';
    }

    public function plural(): string
    {
        return 'Chiusi';
    }

    public function canList(?Authenticatable $user): bool
    {
        return false;
    }

    public function canCreate(?Authenticatable $user): bool
    {
        return false;
    }
}
