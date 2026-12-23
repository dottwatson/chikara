<?php

namespace Chikara\Tests;

use Chikara\Chikara;
use Chikara\DataTables\DatatablesAdapter;
use Chikara\Http\Entities\EntityScreen;
use Chikara\Menu\MenuLoader;
use Chikara\Support\Access;
use Chikara\Support\AclAdapter;
use Chikara\Support\GateAclAdapter;
use Illuminate\Contracts\Auth\Authenticatable;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;

class SuperadminTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Chikara::flush();
        config(['chikara.acl' => SuperadminDeveloperAclAdapter::class]);
    }

    #[Test]
    public function test_the_package_config_defaults_to_the_gate_adapter(): void
    {
        $config = require dirname(__DIR__).'/config/chikara.php';

        $this->assertArrayNotHasKey('superadmin_roles', $config);
        $this->assertSame(GateAclAdapter::class, $config['acl']);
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
    public function test_the_gate_adapter_leaves_the_permission_in_charge(): void
    {
        config(['chikara.acl' => GateAclAdapter::class]);

        $this->assertFalse((new SuperadminScreen)->canList(new SuperadminUser(true)));
    }

    #[Test]
    public function test_a_developer_passes_a_named_ability_and_a_menu_role(): void
    {
        $user = new SuperadminUser(true);
        auth()->guard(Chikara::guardName())->setUser($user);

        $this->assertTrue(Access::permission($user, 'closed'));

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
    public function test_a_missing_role_does_not_open_the_screen(): void
    {
        $this->assertFalse((new SuperadminScreen)->canList(new SuperadminMissingRole));
    }

    #[Test]
    public function test_a_role_lookup_error_does_not_open_the_screen(): void
    {
        $this->assertFalse((new SuperadminScreen)->canList(new SuperadminBrokenRole));
    }
}

class SuperadminDeveloperAclAdapter extends AclAdapter
{
    public static function role(string $role, ?Authenticatable $user): bool
    {
        return GateAclAdapter::role($role, $user);
    }

    public static function permission(string $permission, ?Authenticatable $user): bool
    {
        return GateAclAdapter::permission($permission, $user);
    }

    public static function superadmin(?Authenticatable $user): bool
    {
        return static::role('developer', $user);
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
        throw new RuntimeException('missing role');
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
