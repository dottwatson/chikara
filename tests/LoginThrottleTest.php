<?php

namespace Chikara\Tests;

use Chikara\Http\Controllers\PasswordController;
use Chikara\Http\Controllers\SessionController;
use Chikara\Tests\Fixtures\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;

class LoginThrottleTest extends TestCase
{
    /**
     * @param  Application  $app
     */
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        $app['config']->set('auth.providers.users.model', User::class);
        $app['config']->set('auth.passwords.users.throttle', 0);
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
            Route::get('login', fn () => 'login')->name('chikara.login');
            Route::post('login', [SessionController::class, 'store']);
            Route::post('logout', [SessionController::class, 'destroy'])->name('chikara.logout');
            Route::get('dashboard', fn () => 'dashboard')->name('chikara.dashboard');
            Route::post('password/forgot', [PasswordController::class, 'email']);
            Route::post('password/reset', [PasswordController::class, 'update']);
            Route::get('password/reset/{token}', fn () => 'reset')->name('password.reset');
        });
    }

    public function test_the_sixth_login_is_blocked_with_the_package_message(): void
    {
        $user = $this->user();

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->from('/login')->post('/login', [
                'email' => $user->email,
                'password' => 'wrong-pass',
            ])->assertSessionHasErrors('email');
        }

        $this->from('/login')->post('/login', [
            'email' => $user->email,
            'password' => 'secret-pass',
        ])->assertSessionHasErrors('email');

        $this->assertGuest();
        $this->assertThrottleMessage();
    }

    public function test_a_successful_login_clears_the_attempt_counter(): void
    {
        $user = $this->user();

        for ($attempt = 0; $attempt < 4; $attempt++) {
            $this->from('/login')->post('/login', [
                'email' => $user->email,
                'password' => 'wrong-pass',
            ]);
        }

        $this->post('/login', [
            'email' => $user->email,
            'password' => 'secret-pass',
        ])->assertRedirect('/dashboard');

        $this->post('/logout');

        $this->from('/login')->post('/login', [
            'email' => $user->email,
            'password' => 'wrong-pass',
        ])->assertSessionHasErrors('email');

        $this->assertSame(__('chikara::chikara.auth.failed'), session('errors')->get('email')[0]);
    }

    public function test_the_sixth_password_email_is_blocked(): void
    {
        Notification::fake();
        $user = $this->user();

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->from('/password/forgot')->post('/password/forgot', [
                'email' => $user->email,
            ])->assertSessionHasNoErrors();
        }

        $this->from('/password/forgot')->post('/password/forgot', [
            'email' => $user->email,
        ])->assertSessionHasErrors('email');

        $this->assertThrottleMessage();
    }

    public function test_the_sixth_password_reset_is_blocked(): void
    {
        $user = $this->user();
        $token = Password::createToken($user);

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->from('/password/reset')->post('/password/reset', [
                'email' => $user->email,
                'token' => 'bad-token',
                'password' => 'new-secret-1',
                'password_confirmation' => 'new-secret-1',
            ])->assertSessionHasErrors('email');
        }

        $this->from('/password/reset')->post('/password/reset', [
            'email' => $user->email,
            'token' => $token,
            'password' => 'new-secret-1',
            'password_confirmation' => 'new-secret-1',
        ])->assertSessionHasErrors('email');

        $this->assertThrottleMessage();
        $this->assertTrue(Hash::check('secret-pass', $user->fresh()->password));
    }

    private function user(): User
    {
        return User::query()->create([
            'name' => 'Ada',
            'email' => 'ada@example.com',
            'password' => Hash::make('secret-pass'),
        ]);
    }

    private function assertThrottleMessage(): void
    {
        $message = (string) session('errors')->get('email')[0];

        $this->assertMatchesRegularExpression('/(\d+)/', $message);
        preg_match('/(\d+)/', $message, $seconds);
        $this->assertSame(
            __('chikara::chikara.auth.throttle', ['seconds' => $seconds[1]]),
            $message,
        );
    }
}
