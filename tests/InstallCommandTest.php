<?php

namespace Chikara\Tests;

class InstallCommandTest extends TestCase
{
    private bool $createdWeb = false;

    protected function setUp(): void
    {
        parent::setUp();

        foreach ([base_path('routes/chikara.php'), config_path('menu/top.php'), config_path('menu/sidebar.php'), config_path('chikara.php')] as $path) {
            if (is_file($path)) {
                unlink($path);
            }
        }

        $web = base_path('routes/web.php');
        $this->createdWeb = ! is_file($web);

        if ($this->createdWeb) {
            file_put_contents($web, "<?php\n");
        }
    }

    protected function tearDown(): void
    {
        if ($this->createdWeb && is_file(base_path('routes/web.php'))) {
            unlink(base_path('routes/web.php'));
        }

        foreach ([base_path('routes/chikara.php'), config_path('menu/top.php'), config_path('menu/sidebar.php'), config_path('chikara.php')] as $path) {
            if (is_file($path)) {
                unlink($path);
            }
        }

        parent::tearDown();
    }

    public function test_dry_run_prints_the_plan_and_writes_nothing(): void
    {
        $web = (string) file_get_contents(base_path('routes/web.php'));

        $this->artisan('chikara:install', ['--dry-run' => true])
            ->expectsOutputToContain('would write routes/chikara.php')
            ->expectsOutputToContain('would write config/menu/top.php')
            ->expectsOutputToContain('would write config/menu/sidebar.php')
            ->expectsOutputToContain('would publish config/chikara.php')
            ->expectsOutputToContain("would add require __DIR__.'/chikara.php'")
            ->assertSuccessful();

        $this->assertSame($web, (string) file_get_contents(base_path('routes/web.php')));
        $this->assertFileDoesNotExist(base_path('routes/chikara.php'));
        $this->assertFileDoesNotExist(config_path('menu/top.php'));
        $this->assertFileDoesNotExist(config_path('menu/sidebar.php'));
        $this->assertFileDoesNotExist(config_path('chikara.php'));
    }

    public function test_install_writes_config_routes_and_the_web_require(): void
    {
        $this->artisan('chikara:install')->assertSuccessful();

        $this->assertFileExists(config_path('chikara.php'));
        $this->assertStringContainsString(
            'Chikara::routes(',
            (string) file_get_contents(base_path('routes/chikara.php')),
        );
        $this->assertStringContainsString(
            'return [',
            (string) file_get_contents(config_path('menu/top.php')),
        );
        $this->assertStringContainsString(
            'chikara.dashboard',
            (string) file_get_contents(config_path('menu/sidebar.php')),
        );
        $web = (string) file_get_contents(base_path('routes/web.php'));
        $this->assertStringContainsString("require __DIR__.'/chikara.php';", $web);
        $this->assertStringNotContainsString("require __DIR__.'/menu.php';", $web);
    }
}
