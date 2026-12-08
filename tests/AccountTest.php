<?php

namespace Chikara\Tests;

use Chikara\Http\Controllers\AccountController;
use Chikara\Http\Controllers\PasswordController;
use Chikara\Tests\Fixtures\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;

class AccountTest extends TestCase
{
    /**
     * @param  Application  $app
     */
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        $app['config']->set('auth.providers.users.model', User::class);
        $app['config']->set('app.debug', false);
    }

    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('users', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('password');
        });

        Schema::create('password_reset_tokens', function (Blueprint $table): void {
            $table->string('email')->primary();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
        });

        Route::middleware('web')->group(function (): void {
            Route::put('account', [AccountController::class, 'update']);
            Route::post('password/reset', [PasswordController::class, 'update']);
            Route::get('login', fn () => 'login')->name('chikara.login');
        });
    }

    public function test_name_can_change_without_the_current_password(): void
    {
        $user = $this->user();

        $this->actingAs($user)->from('/account')->put('/account', [
            'name' => 'Ada Lovelace',
            'email' => $user->email,
        ])->assertRedirect('/account')->assertSessionHasNoErrors();

        $this->assertSame('Ada Lovelace', $user->fresh()->name);
    }

    public function test_email_and_password_require_the_current_password(): void
    {
        $user = $this->user();
        $hash = $user->password;

        $this->actingAs($user)->from('/account')->put('/account', [
            'name' => 'Ada',
            'email' => 'other@example.com',
        ])->assertSessionHasErrors('current_password');

        $this->actingAs($user)->from('/account')->put('/account', [
            'name' => 'Ada',
            'email' => $user->email,
            'password' => 'new-secret-1',
            'password_confirmation' => 'new-secret-1',
        ])->assertSessionHasErrors('current_password');

        $fresh = $user->fresh();

        $this->assertSame('ada@example.com', $fresh->email);
        $this->assertSame($hash, $fresh->password);
    }

    public function test_password_is_stored_hashed_without_a_hashed_cast(): void
    {
        $user = $this->user();

        $this->actingAs($user)->from('/account')->put('/account', [
            'name' => 'Ada',
            'email' => $user->email,
            'current_password' => 'secret-pass',
            'password' => 'new-secret-1',
            'password_confirmation' => 'new-secret-1',
        ])->assertRedirect('/account');

        $stored = $user->fresh()->password;

        $this->assertNotSame('new-secret-1', $stored);
        $this->assertTrue(Hash::check('new-secret-1', $stored));
    }

    public function test_a_duplicate_email_is_rejected_on_the_user_model(): void
    {
        $user = $this->user();

        User::query()->create([
            'name' => 'Other',
            'email' => 'other@example.com',
            'password' => Hash::make('secret-pass'),
        ]);

        $this->actingAs($user)->from('/account')->put('/account', [
            'name' => 'Ada',
            'email' => 'other@example.com',
            'current_password' => 'secret-pass',
        ])->assertSessionHasErrors('email');

        $this->assertSame('ada@example.com', $user->fresh()->email);
    }

    public function test_password_reset_stores_a_hash_without_a_hashed_cast(): void
    {
        $user = $this->user();

        $this->post('/password/reset', [
            'email' => $user->email,
            'token' => Password::createToken($user),
            'password' => 'new-secret-1',
            'password_confirmation' => 'new-secret-1',
        ])->assertRedirect('/login');

        $stored = $user->fresh()->password;

        $this->assertNotSame('new-secret-1', $stored);
        $this->assertTrue(Hash::check('new-secret-1', $stored));
    }

    private function user(): User
    {
        return User::query()->create([
            'name' => 'Ada',
            'email' => 'ada@example.com',
            'password' => Hash::make('secret-pass'),
        ]);
    }
}
