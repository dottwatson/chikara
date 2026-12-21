<?php

namespace Chikara\Tests;

use Chikara\Support\Access;
use Chikara\Support\HasRoleChecker;
use Chikara\Support\RoleChecker;
use Chikara\Tests\Fixtures\User;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Gate;
use PHPUnit\Framework\Attributes\Test;

class AccessTest extends TestCase
{
    #[Test]
    public function test_a_defined_ability_is_visible_to_gate_and_can(): void
    {
        $user = $this->user(1);

        Access::define('publish-note', fn (User $actor): bool => $actor->id === 1);

        $this->assertTrue(Gate::forUser($user)->check('publish-note'));
        $this->assertTrue($user->can('publish-note'));
        $this->assertTrue(Access::permission($user, 'publish-note'));
    }

    #[Test]
    public function test_permission_follows_gate_for_the_given_user(): void
    {
        Gate::define('edit-note', fn (User $actor): bool => $actor->id === 1);

        $this->assertTrue(Access::permission($this->user(1), 'edit-note'));
        $this->assertFalse(Access::permission($this->user(2), 'edit-note'));
    }

    #[Test]
    public function test_role_follows_the_bound_role_checker(): void
    {
        $user = new AccessRoleUser(['editor']);

        $this->assertTrue(Access::role($user, 'editor'));
        $this->assertFalse(Access::role($user, 'admin'));
        $this->assertInstanceOf(HasRoleChecker::class, $this->app->make(RoleChecker::class));
    }

    #[Test]
    public function test_a_rebound_role_checker_answers_role_checks(): void
    {
        $this->app->instance(RoleChecker::class, new class implements RoleChecker
        {
            public function hasRole(?Authenticatable $user, string $role): bool
            {
                return $user !== null && $role === 'cashier';
            }
        });

        $user = new AccessRoleUser([]);

        $this->assertTrue(Access::role($user, 'cashier'));
        $this->assertFalse(Access::role($user, 'editor'));
    }

    #[Test]
    public function test_a_superadmin_passes_permission_and_role_without_the_named_grant(): void
    {
        config(['chikara.superadmin_roles' => ['developer']]);
        $user = new AccessRoleUser(['developer']);

        $this->assertTrue(Access::superadmin($user));
        $this->assertTrue(Access::permission($user, 'closed'));
        $this->assertTrue(Access::role($user, 'editor'));
    }

    #[Test]
    public function test_a_null_user_an_empty_role_and_an_empty_ability_are_denied(): void
    {
        $user = new AccessRoleUser(['editor']);

        $this->assertFalse(Access::permission(null, 'edit-note'));
        $this->assertFalse(Access::role(null, 'editor'));
        $this->assertFalse(Access::superadmin(null));
        $this->assertFalse(Access::role($user, ''));
        $this->assertFalse(Access::permission($user, ''));
        $this->assertFalse(Access::anyRole($user, []));
        $this->assertFalse(Access::anyPermission($user, []));
    }

    private function user(int $id): User
    {
        $user = new User;
        $user->id = $id;

        return $user;
    }
}

class AccessRoleUser implements Authenticatable
{
    /**
     * @param  list<string>  $roles
     */
    public function __construct(private array $roles) {}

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
