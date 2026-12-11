<?php

namespace Chikara\Tests;

use Chikara\Chikara;
use Chikara\Entities\AbilityChecker;
use Chikara\Http\Entities\EntityScreen;
use Chikara\Menu\MenuItem;
use Chikara\Menu\MenuLoader;
use Illuminate\Contracts\Auth\Authenticatable;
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
