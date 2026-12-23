<?php

namespace Chikara\Tests;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;

class PublishTest extends TestCase
{
    protected function tearDown(): void
    {
        foreach ([
            config_path('chikara.php'),
            base_path('routes/chikara.php'),
            public_path('vendor/chikara/marker.txt'),
        ] as $path) {
            if (is_file($path)) {
                unlink($path);
            }
        }

        File::deleteDirectory(resource_path('views/vendor/chikara'));
        File::deleteDirectory(lang_path('vendor/chikara'));
        File::deleteDirectory(public_path('vendor/chikara'));

        parent::tearDown();
    }

    public function test_each_tag_publishes_the_expected_files(): void
    {
        $this->artisan('vendor:publish', ['--tag' => 'chikara-config', '--force' => true])
            ->assertSuccessful();

        $config = (string) file_get_contents(config_path('chikara.php'));
        $this->assertStringContainsString("'middleware' => []", $config);
        $this->assertStringContainsString("'guard' => null", $config);

        $this->artisan('vendor:publish', ['--tag' => 'chikara-views', '--force' => true])
            ->assertSuccessful();

        $this->assertFileExists(resource_path('views/vendor/chikara/auth/login.blade.php'));
        $this->assertFileExists(resource_path('views/vendor/chikara/layouts/panel.blade.php'));

        $this->artisan('vendor:publish', ['--tag' => 'chikara-lang', '--force' => true])
            ->assertSuccessful();

        $this->assertFileExists(lang_path('vendor/chikara/it/chikara.php'));
        $this->assertFileExists(lang_path('vendor/chikara/en/chikara.php'));
        $this->assertFileExists(lang_path('vendor/chikara/fr/chikara.php'));
        $this->assertFileExists(lang_path('vendor/chikara/pt_BR/chikara.php'));
        $this->assertFileExists(lang_path('vendor/chikara/zh_CN/chikara.php'));

        $this->artisan('vendor:publish', ['--tag' => 'chikara-routes', '--force' => true])
            ->assertSuccessful();

        $this->assertStringContainsString(
            'Chikara::routes(',
            (string) file_get_contents(base_path('routes/chikara.php')),
        );

        $this->assertArrayNotHasKey('chikara:publish', Artisan::all());
    }

    public function test_the_assets_tag_publishes_dist(): void
    {
        $manifest = dirname(__DIR__).'/dist/manifest.json';

        $this->assertFileExists($manifest);

        $this->artisan('vendor:publish', ['--tag' => 'chikara-assets', '--force' => true])
            ->assertSuccessful();

        $this->assertSame(
            (string) file_get_contents($manifest),
            (string) file_get_contents(public_path('vendor/chikara/manifest.json')),
        );
    }
}
