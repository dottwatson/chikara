<?php

namespace Chikara\Tests;

use Chikara\Chikara;
use Chikara\Http\Middleware\Authenticate;
use Chikara\Http\Middleware\SetLocale;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Contracts\Auth\CanResetPassword;
use Illuminate\Support\Facades\Route;
use ReflectionProperty;

class RoutesTest extends TestCase
{
    public function test_package_routes_are_named_once_under_chikara(): void
    {
        Chikara::routes();

        $this->assertSame([
            'chikara.login',
            'chikara.login.store',
            'chikara.logout',
            'chikara.dashboard',
            'chikara.password.request',
            'chikara.password.email',
            'chikara.password.reset',
            'chikara.password.update',
            'chikara.account',
            'chikara.account.update',
            'chikara.relations',
            'chikara.attachments.upload',
            'chikara.attachments.order',
            'chikara.attachments.meta',
            'chikara.attachments.destroy',
            'chikara.attachments.download',
            'chikara.attachments.file',
        ], Chikara::packageRouteNames());

        foreach (Chikara::packageRouteNames() as $name) {
            $this->assertSame(1, $this->named($name), $name);
        }

        $this->assertSame(0, $this->named('login'));
        $this->assertSame(0, $this->named('logout'));
        $this->assertSame(0, $this->named('dashboard'));
        $this->assertSame(0, $this->named('password.request'));

        $dashboard = Route::getRoutes()->getByName('chikara.dashboard');
        $this->assertNotNull($dashboard);
        $this->assertContains(Authenticate::class, $dashboard->gatherMiddleware());
        $this->assertContains(SetLocale::class, $dashboard->gatherMiddleware());

        $callback = (new ReflectionProperty(ResetPassword::class, 'createUrlCallback'))->getValue();
        $user = new class implements CanResetPassword
        {
            public function getEmailForPasswordReset(): string
            {
                return 'ada@example.com';
            }

            public function sendPasswordResetNotification($token): void {}
        };

        $this->assertSame(
            route('chikara.password.reset', ['token' => 'token-1', 'email' => 'ada@example.com']),
            $callback($user, 'token-1'),
        );
    }

    public function test_a_non_numeric_id_is_not_found(): void
    {
        Chikara::routes(function (): void {
            Route::get('widgets/{id}', fn () => 'ok')->name('chikara.widgets.show');
        });

        $this->get('/admin/widgets/1abc')->assertNotFound();
        $this->get('/admin/widgets/1')->assertRedirectToRoute('chikara.login');
    }

    public function test_the_login_page_renders(): void
    {
        Chikara::routes();

        $this->get('/admin/login')->assertOk();
    }

    public function test_an_ajax_request_to_the_dashboard_returns_401_json(): void
    {
        Chikara::routes();

        $this->get('/admin')->assertRedirectToRoute('chikara.login');

        $this->withHeader('X-Requested-With', 'XMLHttpRequest')
            ->get('/admin')
            ->assertUnauthorized()
            ->assertJsonPath('message', 'Unauthenticated.');

        $this->getJson('/admin')
            ->assertUnauthorized()
            ->assertJsonPath('message', 'Unauthenticated.');
    }

    public function test_an_ajax_request_for_a_missing_panel_page_returns_404_json(): void
    {
        Chikara::routes();

        $this->withHeader('X-Requested-With', 'XMLHttpRequest')
            ->get('/admin/missing-page')
            ->assertNotFound()
            ->assertJsonPath('message', 'Not Found.');
    }

    public function test_configured_middleware_is_on_the_panel_group(): void
    {
        config(['chikara.middleware' => [Marker::class]]);

        Chikara::routes();

        $login = Route::getRoutes()->getByName('chikara.login');

        $this->assertNotNull($login);
        $this->assertContains(Marker::class, $login->gatherMiddleware());
    }

    private function named(string $name): int
    {
        $count = 0;

        foreach (Route::getRoutes() as $route) {
            if ($route->getName() === $name) {
                $count++;
            }
        }

        return $count;
    }
}

class Marker
{
    public function handle(mixed $request, mixed $next): mixed
    {
        return $next($request);
    }
}
