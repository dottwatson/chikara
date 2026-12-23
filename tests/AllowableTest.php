<?php

namespace Chikara\Tests;

use Chikara\Support\AclAdapter;
use Chikara\Support\Allowable;
use Chikara\Tests\Access\PermitScreen;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Gate;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Test;

class AllowableTest extends TestCase
{
    #[Test]
    public function test_a_named_permission_or_role_is_enough_for_allow_any(): void
    {
        Gate::define('bar_foo', fn (AllowableUser $actor): bool => $actor->id === 1);
        $gate = new AllowableGate;
        $holder = new AllowableUser(1, ['editor']);
        $other = new AllowableUser(2, []);

        $this->assertTrue($gate->allowAny(permissions: 'bar_foo', user: $holder));
        $this->assertTrue($gate->allowAny(roles: 'editor', user: $holder));
        $this->assertTrue($gate->allowAny(permissions: 'missing', roles: 'editor', user: $holder));
        $this->assertFalse($gate->allowAny(permissions: 'bar_foo', user: $other));
        $this->assertFalse($gate->allowAny(roles: 'editor', user: $other));
        $this->assertTrue(! $gate->allowAny(permissions: 'bar_foo', user: $other));
    }

    #[Test]
    public function test_allow_all_requires_every_named_permission_and_role(): void
    {
        Gate::define('bar_foo', fn (AllowableUser $actor): bool => $actor->id === 1);
        Gate::define('bar_baz', fn (AllowableUser $actor): bool => $actor->id === 1);
        $gate = new AllowableGate;
        $holder = new AllowableUser(1, ['editor', 'reviewer']);
        $partial = new AllowableUser(1, ['editor']);

        $this->assertTrue($gate->allowAll(permissions: ['bar_foo', 'bar_baz'], roles: ['editor', 'reviewer'], user: $holder));
        $this->assertFalse($gate->allowAll(permissions: ['bar_foo', 'bar_baz'], roles: ['editor', 'reviewer'], user: $partial));
        $this->assertFalse($gate->allowAll(permissions: ['bar_foo', 'missing'], user: $holder));
        $this->assertTrue(! $gate->allowAll(permissions: ['bar_foo', 'missing'], user: $holder));
    }

    #[Test]
    public function test_allow_until_allows_empty_lists_and_otherwise_follows_allow_any(): void
    {
        Gate::define('bar_foo', fn (AllowableUser $actor): bool => $actor->id === 1);
        $gate = new AllowableGate;
        $holder = new AllowableUser(1, []);
        $other = new AllowableUser(2, []);

        $this->assertTrue($gate->allowUntil());
        $this->assertTrue($gate->allowUntil(user: null));
        $this->assertTrue($gate->allowUntil(permissions: 'bar_foo', user: $holder));
        $this->assertFalse($gate->allowUntil(permissions: 'bar_foo', user: $other));
        $this->assertFalse($gate->allowUntil(permissions: 'bar_foo', user: null));
    }

    #[Test]
    public function test_an_omitted_user_is_the_guard_user_and_an_explicit_guest_is_denied(): void
    {
        Gate::define('bar_foo', fn (): bool => true);
        $gate = new AllowableGate;
        $user = new AllowableUser(1, []);
        auth()->guard()->setUser($user);

        $this->assertTrue($gate->allowAny(permissions: 'bar_foo'));
        $this->assertFalse($gate->allowAny(permissions: 'bar_foo', user: null));
        $this->assertFalse($gate->allowAll(permissions: 'bar_foo', user: null));
    }

    #[Test]
    public function test_a_guest_an_empty_list_and_a_superadmin_follow_access(): void
    {
        config(['chikara.acl' => AllowableDeveloperAclAdapter::class]);
        $gate = new AllowableGate;
        $developer = new AllowableUser(1, ['developer']);
        $editor = new AllowableUser(2, ['editor']);

        $this->assertFalse($gate->allowAny(permissions: 'closed', user: null));
        $this->assertFalse($gate->allowAny(user: $developer));
        $this->assertFalse($gate->allowAll(user: $developer));
        $this->assertTrue($gate->allowAny(permissions: 'closed', user: $developer));
        $this->assertTrue($gate->allowAny(roles: 'editor', user: $developer));
        $this->assertTrue($gate->allowAll(permissions: 'closed', roles: 'editor', user: $developer));
        $this->assertTrue($gate->isSuperadmin($developer));
        $this->assertFalse($gate->isSuperadmin($editor));
        $this->assertFalse($gate->isSuperadmin(null));
    }

    #[Test]
    public function test_invalid_names_are_rejected(): void
    {
        $gate = new AllowableGate;
        $user = new AllowableUser(1, []);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('allowAny() ha permessi non validi.');

        $gate->allowAny(permissions: '   ', user: $user);
    }

    #[Test]
    public function test_allow_declared_runs_the_named_check(): void
    {
        Gate::define('bar_foo', fn (AllowableUser $actor): bool => $actor->id === 1);
        Gate::define('bar_baz', fn (AllowableUser $actor): bool => $actor->id === 1);
        $gate = new AllowableGate;
        $holder = new AllowableUser(1, ['editor']);
        $other = new AllowableUser(2, []);

        $this->assertTrue($gate->allowDeclared('allowAny', permissions: 'bar_foo', user: $holder));
        $this->assertTrue($gate->allowDeclared('allowAll', permissions: ['bar_foo', 'bar_baz'], user: $holder));
        $this->assertFalse($gate->allowDeclared('allowAll', permissions: ['bar_foo', 'bar_baz'], user: $other));
        $this->assertTrue($gate->allowDeclared('allowUntil', user: $other));
        $this->assertFalse($gate->allowDeclared('isSuperadmin', user: $holder));
    }

    #[Test]
    public function test_can_list_asks_the_standard_screen_permission(): void
    {
        Gate::define('permits_entity_list', fn (AllowableUser $actor): bool => $actor->id === 1);
        $screen = new PermitScreen;
        $holder = new AllowableUser(1, []);
        $other = new AllowableUser(2, []);

        $this->assertTrue($screen->canList($holder));
        $this->assertFalse($screen->canList($other));
        $this->assertFalse($screen->canList(null));
        $this->assertTrue($screen->allowAny(permissions: $screen->permissionName('list'), user: $holder));
    }
}

class AllowableDeveloperAclAdapter extends AclAdapter
{
    public static function role(string $role, ?Authenticatable $user): bool
    {
        return $user instanceof AllowableUser && $user->hasRole($role);
    }

    public static function permission(string $permission, ?Authenticatable $user): bool
    {
        return false;
    }

    public static function superadmin(?Authenticatable $user): bool
    {
        return static::role('developer', $user);
    }
}

class AllowableGate
{
    use Allowable;
}

class AllowableUser implements Authenticatable
{
    /**
     * @param  list<string>  $roles
     */
    public function __construct(public int $id, private array $roles) {}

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
