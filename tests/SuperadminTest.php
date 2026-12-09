<?php

namespace Chikara\Tests;

use Chikara\Chikara;
use Chikara\DataTables\DatatablesAdapter;
use Chikara\Entities\AbilityChecker;
use Chikara\Http\Entities\EntityScreen;
use Chikara\Menu\MenuLoader;
use Illuminate\Contracts\Auth\Authenticatable;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Spatie\Permission\Exceptions\RoleDoesNotExist;

class SuperadminTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Chikara::flush();
        config(['chikara.superadmin_roles' => ['developer']]);
    }

    #[Test]
    public function test_the_package_config_names_developer(): void
    {
        $config = require dirname(__DIR__).'/config/chikara.php';

        $this->assertSame(['developer'], $config['superadmin_roles']);
    }

    #[Test]
    public function test_a_developer_passes_a_screen_without_the_operation_permission(): void
    {
        $screen = new SuperadminScreen;

        $this->assertTrue($screen->canList(new SuperadminUser(true)));
        $this->assertTrue($screen->canDelete(new SuperadminUser(true)));
    }

    #[Test]
    public function test_another_role_and_a_guest_stay_denied(): void
    {
        $screen = new SuperadminScreen;

        $this->assertFalse($screen->canList(new SuperadminUser(false)));
        $this->assertFalse($screen->canList(null));
    }

    #[Test]
    public function test_an_empty_list_leaves_the_permission_in_charge(): void
    {
        config(['chikara.superadmin_roles' => []]);

        $this->assertFalse((new SuperadminScreen)->canList(new SuperadminUser(true)));
    }

    #[Test]
    public function test_a_developer_passes_a_named_ability_and_a_menu_role(): void
    {
        $user = new SuperadminUser(true);
        auth()->guard(Chikara::guardName())->setUser($user);

        $this->assertTrue(app(AbilityChecker::class)->allows('closed'));

        app(MenuLoader::class)->load([
            [
                'label' => 'Note',
                'roles' => ['editor'],
                'children' => [
                    ['screen' => SuperadminScreen::class, 'action' => 'index', 'label' => 'Elenco', 'roles' => ['editor']],
                ],
            ],
        ], []);

        $this->assertTrue(Chikara::topbarItems()[0]->visible());
    }

    #[Test]
    public function test_a_developer_sees_a_column_limited_to_another_role(): void
    {
        auth()->guard(Chikara::guardName())->setUser(new SuperadminUser(true));

        $table = new SuperadminTable;

        $this->assertTrue($table->visible(['roles' => ['editor'], 'permissions' => []]));
    }

    #[Test]
    public function test_a_missing_configured_role_does_not_open_the_screen(): void
    {
        config(['chikara.superadmin_roles' => ['missing']]);

        $this->assertFalse((new SuperadminScreen)->canList(new SuperadminMissingRole));
    }

    #[Test]
    public function test_a_role_lookup_error_is_not_swallowed(): void
    {
        config(['chikara.superadmin_roles' => ['broken']]);

        $this->expectException(RuntimeException::class);

        (new SuperadminScreen)->canList(new SuperadminBrokenRole);
    }
}

class SuperadminScreen extends EntityScreen
{
    public static function slug(): string
    {
        return 'superadmin-screen';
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
        return 'Prova';
    }

    public function plural(): string
    {
        return 'Prove';
    }
}

class SuperadminTable extends DatatablesAdapter
{
    /**
     * @param  array{roles: list<string>, permissions: list<string>}  $rules
     */
    public function visible(array $rules): bool
    {
        return $this->allowsColumn($rules);
    }
}

class SuperadminUser implements Authenticatable
{
    public function __construct(private bool $developer) {}

    public function hasRole(string $role): bool
    {
        return $this->developer && $role === 'developer';
    }

    public function can(string $ability): bool
    {
        return false;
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

class SuperadminMissingRole implements Authenticatable
{
    public function hasRole(string $role): bool
    {
        throw new RoleDoesNotExist;
    }

    public function can(string $ability): bool
    {
        return false;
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

class SuperadminBrokenRole implements Authenticatable
{
    public function hasRole(string $role): bool
    {
        throw new RuntimeException('lookup failed');
    }

    public function can(string $ability): bool
    {
        return false;
    }

    public function getAuthIdentifierName(): string
    {
        return 'id';
    }

    public function getAuthIdentifier(): int
    {
        return 3;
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
