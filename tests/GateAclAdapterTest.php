<?php

namespace Chikara\Tests;

use Chikara\Support\GateAclAdapter;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Gate;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;

class GateAclAdapterTest extends TestCase
{
    #[Test]
    public function test_permission_follows_gate_for_the_given_user(): void
    {
        Gate::define('edit-note', fn (GateAclUser $actor): bool => $actor->getAuthIdentifier() === 1);

        $this->assertTrue(GateAclAdapter::permission('edit-note', new GateAclUser(1, [])));
        $this->assertFalse(GateAclAdapter::permission('edit-note', new GateAclUser(2, [])));
    }

    #[Test]
    public function test_role_follows_has_role_when_the_method_exists(): void
    {
        $user = new GateAclUser(1, ['editor']);

        $this->assertTrue(GateAclAdapter::role('editor', $user));
        $this->assertFalse(GateAclAdapter::role('admin', $user));
    }

    #[Test]
    public function test_a_user_without_has_role_is_denied_the_role(): void
    {
        $this->assertFalse(GateAclAdapter::role('editor', new GateAclUserWithoutRoles));
    }

    #[Test]
    public function test_a_missing_role_name_is_denied(): void
    {
        $this->assertFalse(GateAclAdapter::role('missing', new GateAclMissingRoleUser));
    }

    #[Test]
    public function test_a_role_lookup_error_is_denied(): void
    {
        $this->assertFalse(GateAclAdapter::role('broken', new GateAclBrokenRoleUser));
    }

    #[Test]
    public function test_a_missing_permission_is_denied(): void
    {
        $this->assertFalse(GateAclAdapter::permission('missing-ability', new GateAclUser(1, [])));
    }

    #[Test]
    public function test_a_permission_lookup_error_is_denied(): void
    {
        Gate::define('broken-ability', function (): bool {
            throw new RuntimeException('lookup failed');
        });

        $this->assertFalse(GateAclAdapter::permission('broken-ability', new GateAclUser(1, [])));
    }

    #[Test]
    public function test_superadmin_is_denied_for_every_user(): void
    {
        $this->assertFalse(GateAclAdapter::superadmin(new GateAclUser(1, ['developer'])));
        $this->assertFalse(GateAclAdapter::superadmin(new GateAclUser(1, ['editor'])));
    }

    #[Test]
    public function test_a_null_user_and_an_empty_name_are_denied(): void
    {
        $user = new GateAclUser(1, ['editor']);

        $this->assertFalse(GateAclAdapter::permission('edit-note', null));
        $this->assertFalse(GateAclAdapter::role('editor', null));
        $this->assertFalse(GateAclAdapter::superadmin(null));
        $this->assertFalse(GateAclAdapter::permission('', $user));
        $this->assertFalse(GateAclAdapter::role('', $user));
    }
}

class GateAclUser implements Authenticatable
{
    /**
     * @param  list<string>  $roles
     */
    public function __construct(private int $id, private array $roles) {}

    public function hasRole(string $role): bool
    {
        return in_array($role, $this->roles, true);
    }

    public function getAuthIdentifierName(): string
    {
        return 'id';
    }

    public function getAuthIdentifier(): int
    {
        return $this->id;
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

class GateAclUserWithoutRoles implements Authenticatable
{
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

class GateAclMissingRoleUser implements Authenticatable
{
    public function hasRole(string $role): bool
    {
        throw new RuntimeException('missing role');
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

class GateAclBrokenRoleUser implements Authenticatable
{
    public function hasRole(string $role): bool
    {
        throw new RuntimeException('lookup failed');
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
