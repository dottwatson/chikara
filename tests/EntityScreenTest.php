<?php

namespace Chikara\Tests;

use Chikara\Support\OperationGate;
use Chikara\Tests\Access\CreateClosed;
use Chikara\Tests\Access\EditClosed;
use Chikara\Tests\Access\PermitScreen;
use Chikara\Tests\Access\StoreOpen;
use Chikara\Tests\Access\UpdateOpen;
use Chikara\Tests\Fixtures\User;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Gate;

class EntityScreenTest extends TestCase
{
    public function test_one_permission_does_not_open_the_other_operations(): void
    {
        $screen = new PermitScreen;
        $user = $this->user();
        Gate::before(function (User $actor, string $ability, mixed $arguments = null): bool {
            return $ability === PermitScreen::$open;
        });

        $methods = [
            'list' => 'canList',
            'show' => 'canShow',
            'create' => 'canCreate',
            'edit' => 'canEdit',
            'inline' => 'canInline',
            'delete' => 'canDelete',
            'softDelete' => 'canSoftDelete',
        ];
        $follows = [
            'create' => 'canStore',
            'edit' => 'canUpdate',
        ];

        foreach ($methods as $operation => $method) {
            PermitScreen::$open = $screen->permissionName($operation);
            $open = [$method];

            if (isset($follows[$operation])) {
                $open[] = $follows[$operation];
            }

            foreach ([...array_values($methods), 'canStore', 'canUpdate'] as $candidate) {
                $this->assertSame(in_array($candidate, $open, true), $screen->{$candidate}($user), $operation.' → '.$candidate);
            }
        }

        PermitScreen::$open = $screen->permissionName('store');
        $this->assertFalse($screen->canCreate($user));
        $this->assertFalse($screen->canStore($user));

        PermitScreen::$open = $screen->permissionName('update');
        $this->assertFalse($screen->canEdit($user));
        $this->assertFalse($screen->canUpdate($user));
    }

    public function test_a_guest_and_a_user_without_permission_are_denied(): void
    {
        $screen = new PermitScreen;
        $user = $this->user();

        foreach (['canList', 'canShow', 'canCreate', 'canStore', 'canEdit', 'canUpdate', 'canInline', 'canDelete', 'canSoftDelete'] as $method) {
            $this->assertFalse($screen->{$method}(null));
            $this->assertFalse($screen->{$method}($user));
        }
    }

    public function test_store_follows_create_unless_store_is_overridden(): void
    {
        $user = $this->user();
        Gate::define('permits_entity_create', fn (User $user): bool => true);

        $open = new PermitScreen;

        $this->assertTrue($open->canCreate($user));
        $this->assertTrue($open->canStore($user));
        $this->assertFalse((new CreateClosed)->canCreate($user));
        $this->assertFalse((new CreateClosed)->canStore($user));
        $this->assertFalse((new StoreOpen)->canCreate($user));
        $this->assertTrue((new StoreOpen)->canStore($user));
    }

    public function test_update_follows_edit_unless_update_is_overridden(): void
    {
        $user = $this->user();
        Gate::define('permits_entity_edit', fn (User $user): bool => true);

        $open = new PermitScreen;

        $this->assertTrue($open->canEdit($user));
        $this->assertTrue($open->canUpdate($user));
        $this->assertFalse((new EditClosed)->canEdit($user));
        $this->assertFalse((new EditClosed)->canUpdate($user));
        $this->assertFalse((new UpdateOpen)->canEdit($user));
        $this->assertTrue((new UpdateOpen)->canUpdate($user));
    }

    public function test_soft_delete_uses_a_snake_case_permission_name(): void
    {
        $this->assertSame('permits_entity_soft_delete', (new PermitScreen)->permissionName('softDelete'));
    }

    public function test_the_gate_uses_the_screen_operation(): void
    {
        Gate::define('permits_entity_show', fn (User $user): bool => true);
        $this->actingAs($this->user());

        $gate = $this->app->make(OperationGate::class);

        $this->assertTrue($gate->allows(PermitScreen::class, 'show'));
        $this->assertFalse($gate->allows(PermitScreen::class, 'list'));
        $this->assertFalse($gate->allows(Authenticatable::class, 'show'));
    }

    private function user(): User
    {
        $user = new User;
        $user->id = 1;

        return $user;
    }
}

namespace Chikara\Tests\Access;

use Chikara\Http\Entities\EntityScreen;
use Chikara\Tests\Fixtures\User;
use Illuminate\Contracts\Auth\Authenticatable;

class PermitScreen extends EntityScreen
{
    public static string $open = '';

    public static function slug(): string
    {
        return 'permits';
    }

    public static function model(): string
    {
        return User::class;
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
        return 'Permesso';
    }

    public function plural(): string
    {
        return 'Permessi';
    }
}

class CreateClosed extends PermitScreen
{
    public function canCreate(?Authenticatable $user): bool
    {
        return false;
    }
}

class StoreOpen extends CreateClosed
{
    public function canStore(?Authenticatable $user): bool
    {
        return true;
    }
}

class EditClosed extends PermitScreen
{
    public function canEdit(?Authenticatable $user): bool
    {
        return false;
    }
}

class UpdateOpen extends EditClosed
{
    public function canUpdate(?Authenticatable $user): bool
    {
        return true;
    }
}
