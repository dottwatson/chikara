<?php

namespace Chikara\Tests;

use Chikara\Chikara;
use Chikara\Entities\AbilityChecker;
use Chikara\Http\Entities\EntityScreen;
use Chikara\Menu\MenuItem;
use Chikara\Menu\MenuLoader;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Route;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\Exceptions\RoleDoesNotExist;

class MenuLoaderTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Chikara::flush();
    }

    #[Test]
    public function test_each_file_fills_its_own_bar_and_the_same_label_merges_only_there(): void
    {
        $this->loader()->load([
            [
                'label' => 'Note',
                'icon' => 'notebook',
                'children' => [
                    ['screen' => MenuLoaderList::class, 'action' => 'index', 'label' => 'Uno'],
                ],
            ],
            [
                'label' => 'Note',
                'icon' => 'folder',
                'children' => [
                    ['screen' => MenuLoaderList::class, 'action' => 'create', 'label' => 'Due', 'icon' => 'plus'],
                ],
            ],
        ], [
            ['label' => 'Note', 'route' => 'menu.loader.side'],
        ]);

        $top = Chikara::topbarItems();
        $this->assertCount(1, $top);
        $this->assertSame('Note', $top[0]->label);
        $this->assertSame('ti ti-notebook', $top[0]->iconClass());
        $this->assertSame(['Uno', 'Due'], array_map(
            fn (MenuItem $item): string => $item->label,
            $top[0]->children,
        ));
        $this->assertSame('ti ti-point', $top[0]->children[0]->iconClass());
        $this->assertSame('ti ti-plus', $top[0]->children[1]->iconClass());
        $this->assertTrue($top[0]->children[0]->visible());
        $this->assertFalse($top[0]->children[1]->visible());

        $side = Chikara::sidebarItems();
        $this->assertCount(1, $side);
        $this->assertSame('Note', $side[0]->label);
        $this->assertSame([], $side[0]->children);
        $this->assertNotSame($top[0], $side[0]);
    }

    #[Test]
    public function test_permission_and_roles_are_required_together_with_the_screen_gate(): void
    {
        $this->app->instance(AbilityChecker::class, new class implements AbilityChecker
        {
            public function allows(?string $ability): bool
            {
                return $ability === 'open';
            }
        });
        auth()->guard(Chikara::guardName())->setUser(new MenuLoaderUser(false));

        $this->loader()->load([
            [
                'label' => 'Note',
                'children' => [
                    ['screen' => MenuLoaderList::class, 'action' => 'index', 'label' => 'Elenco', 'permission' => 'open', 'roles' => ['admin']],
                    ['screen' => MenuLoaderList::class, 'action' => 'index', 'label' => 'Chiuso', 'permission' => 'shut'],
                ],
            ],
            ['label' => 'Pannello', 'route' => 'menu.loader.home', 'permission' => 'open', 'roles' => ['admin']],
        ], []);

        $children = Chikara::topbarItems()[0]->children;
        $this->assertFalse($children[0]->visible());
        $this->assertFalse($children[1]->visible());
        $this->assertFalse(Chikara::topbarItems()[1]->visible());

        auth()->guard(Chikara::guardName())->setUser(new MenuLoaderUser(true));

        $this->assertTrue($children[0]->visible());
        $this->assertFalse($children[1]->visible());
        $this->assertTrue(Chikara::topbarItems()[1]->visible());
    }

    #[Test]
    public function test_a_group_role_hides_its_children(): void
    {
        auth()->guard(Chikara::guardName())->setUser(new MenuLoaderUser(false));

        $this->loader()->load([
            [
                'label' => 'Note',
                'roles' => ['admin'],
                'children' => [
                    ['screen' => MenuLoaderList::class, 'action' => 'index', 'label' => 'Elenco'],
                ],
            ],
        ], []);

        $this->assertFalse(Chikara::topbarItems()[0]->visible());
    }

    #[Test]
    public function test_a_top_level_screen_opens_its_route_when_the_gate_allows_it(): void
    {
        Route::get('/menu-loader-list', fn (): string => 'ok')->name('chikara.menu-loader-list.index');
        Route::get('/menu-loader-list/create', fn (): string => 'ok')->name('chikara.menu-loader-list.create');
        auth()->guard(Chikara::guardName())->setUser(new MenuLoaderUser(false));

        $this->loader()->load([], [
            ['label' => 'Resi', 'screen' => MenuLoaderList::class, 'action' => 'index', 'icon' => 'list', 'roles' => ['admin']],
            ['label' => 'Nuovo', 'screen' => MenuLoaderList::class, 'action' => 'create'],
        ]);

        $side = Chikara::sidebarItems();
        $this->assertFalse($side[0]->visible());
        $this->assertFalse($side[1]->visible());

        auth()->guard(Chikara::guardName())->setUser(new MenuLoaderUser(true));

        $this->assertTrue($side[0]->visible());
        $this->assertSame(route('chikara.menu-loader-list.index'), $side[0]->url());
        $this->assertSame('ti ti-list', $side[0]->iconClass());
        $this->assertFalse($side[1]->visible());
    }

    #[Test]
    public function test_a_top_level_screen_rejects_a_second_address(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('La voce [Resi] non può avere una Screen e un indirizzo.');

        $this->loader()->load([
            ['label' => 'Resi', 'screen' => MenuLoaderList::class, 'action' => 'index', 'route' => 'menu.loader.home'],
        ], []);
    }

    #[Test]
    public function test_a_top_level_screen_rejects_an_unknown_action(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage("L'azione di [Resi] è index o create.");

        $this->loader()->load([
            ['label' => 'Resi', 'screen' => MenuLoaderList::class, 'action' => 'show'],
        ], []);
    }

    #[Test]
    public function test_an_external_url_must_be_http(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Il link esterno vuole un URL http o https.');

        $this->loader()->load([
            ['label' => 'Fuori', 'url' => '/locale'],
        ], []);
    }

    #[Test]
    public function test_a_missing_role_does_not_stop_the_check(): void
    {
        auth()->guard(Chikara::guardName())->setUser(new MenuLoaderMissingRole);

        $this->loader()->load([
            ['label' => 'Pannello', 'route' => 'menu.loader.home', 'roles' => ['missing', 'admin']],
        ], []);

        $this->assertTrue(Chikara::topbarItems()[0]->visible());
    }

    #[Test]
    public function test_dividers_stay_between_visible_items_and_drop_at_the_edges(): void
    {
        $this->app->instance(AbilityChecker::class, new class implements AbilityChecker
        {
            public function allows(?string $ability): bool
            {
                return $ability !== 'hidden';
            }
        });

        $this->loader()->load([
            ['divider' => 'Prima'],
            ['label' => 'Uno', 'url' => 'https://example.test/uno'],
            ['divider' => 'Sezione'],
            ['label' => 'Nascosto', 'url' => 'https://example.test/nascosto', 'permission' => 'hidden'],
            ['divider' => 'Dopo'],
            ['label' => 'Due', 'url' => 'https://example.test/due'],
            [
                'label' => 'Note',
                'children' => [
                    ['label' => 'Elenco', 'url' => 'https://example.test/elenco'],
                    ['divider' => true],
                    ['label' => 'Chiuso', 'url' => 'https://example.test/chiuso', 'permission' => 'hidden'],
                    ['divider' => 'Extra'],
                ],
            ],
            [
                'label' => 'Vuoto',
                'children' => [
                    ['divider' => 'Interno'],
                    ['label' => 'Chiuso', 'url' => 'https://example.test/vuoto', 'permission' => 'hidden'],
                ],
            ],
            ['divider' => true],
        ], [
            ['label' => 'Pannello', 'url' => 'https://example.test/pannello'],
            ['divider' => 'Anagrafiche'],
            [
                'label' => 'Fornitori',
                'children' => [
                    ['label' => 'Elenco', 'url' => 'https://example.test/fornitori'],
                    ['divider' => true],
                    ['label' => 'Bacheca', 'url' => 'https://example.test/bacheca'],
                ],
            ],
        ]);

        $top = Chikara::topbarItems();
        $this->assertTrue($top[0]->isDivider());
        $this->assertSame('Prima', $top[0]->label);
        $this->assertNull($top[0]->url());
        $this->assertNull($top[0]->iconClass());
        $this->assertFalse($top[7]->visible());

        $shown = MenuItem::present($top);
        $this->assertSame(['Uno', 'Dopo', 'Due', 'Note'], array_map(
            fn (MenuItem $item): string => $item->label,
            $shown,
        ));
        $this->assertTrue($shown[1]->isDivider());
        $this->assertSame(['Elenco'], array_map(
            fn (MenuItem $item): string => $item->label,
            MenuItem::present($shown[3]->children),
        ));

        $side = MenuItem::present(Chikara::sidebarItems());
        $this->assertSame(['Pannello', 'Anagrafiche', 'Fornitori'], array_map(
            fn (MenuItem $item): string => $item->label,
            $side,
        ));
        $this->assertSame(['Elenco', '', 'Bacheca'], array_map(
            fn (MenuItem $item): string => $item->label,
            MenuItem::present($side[2]->children),
        ));
        $this->assertTrue($side[2]->children[1]->isDivider());
    }

    #[Test]
    public function test_the_bars_draw_a_heading_and_a_rule(): void
    {
        Route::get('/dashboard', fn (): string => 'ok')->name('chikara.dashboard');
        Route::get('/account', fn (): string => 'ok')->name('chikara.account');
        Route::post('/logout', fn (): string => 'ok')->name('chikara.logout');

        $this->loader()->load([
            ['label' => 'Uno', 'url' => 'https://example.test/uno'],
            ['divider' => '<b>Sezione</b>'],
            [
                'label' => 'Note',
                'children' => [
                    ['label' => 'Elenco', 'url' => 'https://example.test/elenco'],
                    ['divider' => true],
                    ['label' => 'Bacheca', 'url' => 'https://example.test/bacheca'],
                ],
            ],
        ], [
            ['label' => 'Pannello', 'url' => 'https://example.test/pannello'],
            ['divider' => 'Anagrafiche'],
            ['label' => 'Magazzini', 'url' => 'https://example.test/magazzini'],
        ]);

        $top = view('chikara::layouts.partials.topbar', ['chikaraSidebar' => false])->render();
        $side = view('chikara::layouts.partials.sidebar', ['chikaraTopbar' => true])->render();

        $this->assertStringContainsString('chikara-topbar-divider', $top);
        $this->assertStringContainsString('&lt;b&gt;Sezione&lt;/b&gt;', $top);
        $this->assertMatchesRegularExpression('/Elenco.*dropdown-divider.*Bacheca/s', $top);
        $this->assertStringContainsString('chikara-menu-heading', $side);
        $this->assertStringContainsString('Anagrafiche', $side);
        $this->assertStringNotContainsString('<b>Sezione</b>', $top);
    }

    #[Test]
    public function test_a_divider_with_another_key_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Un divider non ha altre chiavi.');

        $this->loader()->load([
            ['divider' => 'Anagrafiche', 'icon' => 'minus'],
        ], []);
    }

    #[Test]
    public function test_a_blank_divider_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Il divider vuole true o un titolo.');

        $this->loader()->load([
            ['divider' => '   '],
        ], []);
    }

    #[Test]
    public function test_a_divider_that_is_not_a_title_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Il divider vuole true o un titolo.');

        $this->loader()->load([
            ['divider' => false],
        ], []);
    }

    private function loader(): MenuLoader
    {
        return $this->app->make(MenuLoader::class);
    }
}

class MenuLoaderList extends EntityScreen
{
    public static function slug(): string
    {
        return 'menu-loader-list';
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

class MenuLoaderUser implements Authenticatable
{
    public function __construct(private bool $admin) {}

    public function hasRole(string $role): bool
    {
        return $this->admin && $role === 'admin';
    }

    public function getAuthIdentifierName(): string
    {
        return 'id';
    }

    public function getAuthIdentifier(): int
    {
        return 1;
    }

    public function getAuthPasswordName(): string
    {
        return 'password';
    }

    public function getAuthPassword(): string
    {
        return '';
    }

    public function getRememberToken(): ?string
    {
        return null;
    }

    public function setRememberToken($value): void {}

    public function getRememberTokenName(): string
    {
        return 'remember';
    }
}

class MenuLoaderMissingRole implements Authenticatable
{
    public function hasRole(string $role): bool
    {
        if ($role === 'missing') {
            throw new RoleDoesNotExist;
        }

        return $role === 'admin';
    }

    public function getAuthIdentifierName(): string
    {
        return 'id';
    }

    public function getAuthIdentifier(): int
    {
        return 2;
    }

    public function getAuthPasswordName(): string
    {
        return 'password';
    }

    public function getAuthPassword(): string
    {
        return '';
    }

    public function getRememberToken(): ?string
    {
        return null;
    }

    public function setRememberToken($value): void {}

    public function getRememberTokenName(): string
    {
        return 'remember';
    }
}

namespace Spatie\Permission\Exceptions;

if (! class_exists(RoleDoesNotExist::class, false)) {
    class RoleDoesNotExist extends \RuntimeException {}
}
