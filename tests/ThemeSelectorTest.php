<?php

namespace Chikara\Tests;

use Chikara\Chikara;
use Chikara\Tests\Fixtures\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;

class ThemeSelectorTest extends TestCase
{
    /**
     * @param  Application  $app
     */
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        $app['config']->set('auth.providers.users.model', User::class);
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

        Chikara::routes();
    }

    public function test_the_panel_renders_light_dark_and_system_theme_controls(): void
    {
        $html = $this->actingAs($this->user())->get('/admin')->assertOk()->getContent();
        $this->assertIsString($html);

        $this->assertStringContainsString('aria-label="Theme"', $html);
        $this->assertStringContainsString('data-chikara-theme="light"', $html);
        $this->assertStringContainsString('aria-label="Light theme"', $html);
        $this->assertStringContainsString('ti ti-sun', $html);
        $this->assertStringContainsString('data-chikara-theme="dark"', $html);
        $this->assertStringContainsString('aria-label="Dark theme"', $html);
        $this->assertStringContainsString('ti ti-moon', $html);
        $this->assertStringContainsString('data-chikara-theme="system"', $html);
        $this->assertStringContainsString('aria-label="System theme"', $html);
        $this->assertStringContainsString('ti ti-device-desktop', $html);
        $this->assertStringContainsString('data-chikara-theme="light" aria-pressed="false"', $html);
        $this->assertStringContainsString('data-chikara-theme="dark" aria-pressed="false"', $html);
        $this->assertStringContainsString('data-chikara-theme="system" aria-pressed="false"', $html);
        $this->assertStringContainsString('data-default-theme="light"', $html);
        $this->assertStringContainsString("localStorage.getItem('chikara-theme')", $html);
        $this->assertStringContainsString("matchMedia('(prefers-color-scheme: dark)')", $html);
        $this->assertStringContainsString("chikaraThemePreference() === 'system'", $html);
        $this->assertSame('Theme', trans('chikara::chikara.theme', [], 'en'));
        $this->assertSame('Tema', trans('chikara::chikara.theme', [], 'it'));
        $this->assertSame('Tema chiaro', trans('chikara::chikara.theme_light', [], 'it'));
        $this->assertSame('Tema scuro', trans('chikara::chikara.theme_dark', [], 'it'));
        $this->assertSame('Tema di sistema', trans('chikara::chikara.theme_system', [], 'it'));

        $script = file_get_contents(dirname(__DIR__).'/resources/js/chikara.js');

        $this->assertIsString($script);
        $this->assertStringContainsString("localStorage.setItem('chikara-theme', mode)", $script);
        $this->assertStringContainsString("'light', 'dark', 'system'", $script);
        $this->assertStringNotContainsString("=== 'dark' ? 'light' : 'dark'", $script);
    }

    public function test_a_system_theme_config_is_exposed_before_paint(): void
    {
        config(['chikara.theme' => 'system']);

        $html = $this->actingAs($this->user())->get('/admin')->assertOk()->getContent();
        $this->assertIsString($html);

        $this->assertStringContainsString('data-default-theme="system"', $html);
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
