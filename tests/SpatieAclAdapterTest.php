<?php

namespace Chikara\Tests;

use Chikara\Support\SpatieAclAdapter;
use Illuminate\Contracts\Auth\Authenticatable;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Spatie\Permission\PermissionRegistrar;

class SpatieAclAdapterTest extends TestCase
{
    #[Test]
    public function test_the_adapter_requires_the_spatie_package(): void
    {
        if (class_exists(PermissionRegistrar::class)) {
            $this->markTestSkipped('spatie/laravel-permission is installed.');
        }

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('chikara.acl SpatieAclAdapter requires spatie/laravel-permission.');

        SpatieAclAdapter::permission('edit-note', new SpatieAclUser);
    }

    #[Test]
    public function test_permission_and_role_follow_the_spatie_user_methods(): void
    {
        if (! class_exists(PermissionRegistrar::class)) {
            $this->markTestSkipped('spatie/laravel-permission is not installed.');
        }

        $user = new SpatieAclUser(['editor'], ['edit-note']);

        $this->assertTrue(SpatieAclAdapter::role('editor', $user));
        $this->assertFalse(SpatieAclAdapter::role('admin', $user));
        $this->assertTrue(SpatieAclAdapter::permission('edit-note', $user));
        $this->assertFalse(SpatieAclAdapter::permission('delete-note', $user));
    }

    #[Test]
    public function test_a_missing_role_and_a_missing_permission_are_denied(): void
    {
        if (! class_exists(PermissionRegistrar::class)) {
            $this->markTestSkipped('spatie/laravel-permission is not installed.');
        }

        $user = new SpatieAclMissingGrantUser;

        $this->assertFalse(SpatieAclAdapter::role('missing', $user));
        $this->assertFalse(SpatieAclAdapter::permission('missing-ability', $user));
    }

    #[Test]
    public function test_superadmin_is_denied_for_every_user(): void
    {
        if (! class_exists(PermissionRegistrar::class)) {
            $this->markTestSkipped('spatie/laravel-permission is not installed.');
        }

        $this->assertFalse(SpatieAclAdapter::superadmin(new SpatieAclUser(['developer'], [])));
        $this->assertFalse(SpatieAclAdapter::superadmin(new SpatieAclUser(['editor'], [])));
    }
}

class SpatieAclUser implements Authenticatable
{
    /**
     * @param  list<string>  $roles
     * @param  list<string>  $permissions
     */
    public function __construct(private array $roles = [], private array $permissions = []) {}

    public function hasRole(string $role, ?string $guard = null): bool
    {
        return in_array($role, $this->roles, true);
    }

    public function hasPermissionTo(string $permission, ?string $guardName = null): bool
    {
        return in_array($permission, $this->permissions, true);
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

class SpatieAclMissingGrantUser implements Authenticatable
{
    public function hasRole(string $role, ?string $guard = null): bool
    {
        throw new RuntimeException('missing role');
    }

    public function hasPermissionTo(string $permission, ?string $guardName = null): bool
    {
        throw new RuntimeException('missing permission');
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
