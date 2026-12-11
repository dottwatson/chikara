<?php

namespace Chikara\Tests;

use Chikara\ChikaraServiceProvider;
use Chikara\Entities\EntitiesDescriptor;
use Chikara\Support\Assets;
use Chikara\Support\Skin;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\File;
use Orchestra\Testbench\TestCase as Orchestra;
use ReflectionProperty;

abstract class TestCase extends Orchestra
{
    protected ?string $entitiesFile = null;

    /**
     * @param  Application  $app
     * @return array<int, class-string>
     */
    protected function getPackageProviders($app): array
    {
        return [
            ChikaraServiceProvider::class,
        ];
    }

    /**
     * Testbench moves the default to `testing` when the sqlite file does not exist.
     * The suite contract is the `sqlite` connection on `:memory:`.
     *
     * @param  Application  $app
     */
    protected function defineEnvironment($app): void
    {
        $app['config']->set('app.key', 'base64:'.base64_encode(str_repeat('a', 32)));
        $app['config']->set('database.default', 'sqlite');
        $app['config']->set('database.connections.sqlite.driver', 'sqlite');
        $app['config']->set('database.connections.sqlite.database', ':memory:');
        $app['config']->set('database.connections.sqlite.url', null);
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->entitiesFile = sys_get_temp_dir().'/chikara-entities-'.uniqid('', true).'.php';
        file_put_contents($this->entitiesFile, "<?php\n\nreturn [];\n");
        config(['chikara.entities' => $this->entitiesFile]);
        $this->publishFakeAssets();
    }

    protected function tearDown(): void
    {
        $callback = new ReflectionProperty(ResetPassword::class, 'createUrlCallback');
        $callback->setValue(null, null);

        Assets::flush();
        File::deleteDirectory(public_path('vendor/chikara'));

        if (is_string($this->entitiesFile) && is_file($this->entitiesFile)) {
            unlink($this->entitiesFile);
        }

        parent::tearDown();
    }

    /**
     * Replace the entity directory with one empty-operation entry per Screen.
     *
     * @param  class-string  ...$screens  Screen classes. Each slug, model, definition, and listing is copied from the class.
     */
    protected function registerScreens(string ...$screens): void
    {
        $entries = [];

        foreach ($screens as $screen) {
            $entries[$screen::slug()] = [
                'screen' => $screen,
                'model' => $screen::model(),
                'definition' => $screen::definition(),
                'listing' => $screen::listing(),
                'operations' => [],
                'soft_deletes' => false,
            ];
        }

        $this->app->make(EntitiesDescriptor::class)->write($entries);
    }

    /**
     * Pages read a published manifest. The suite does not run Vite.
     */
    private function publishFakeAssets(): void
    {
        $entries = [
            Assets::PANEL_STYLE => 'css',
            Assets::PANEL_SCRIPT => 'js',
            Assets::TABLE_STYLE => 'css',
            Assets::TABLE_SCRIPT => 'js',
            Assets::BOOTSTRAP => 'css',
        ];

        foreach (Skin::compiled() as $name) {
            $entries[Assets::skin($name)] = 'css';
        }

        $manifest = [];

        foreach ($entries as $entry => $extension) {
            $manifest[$entry] = [
                'file' => 'assets/'.substr(hash('sha256', $entry), 0, 12).'.'.$extension,
                'isEntry' => true,
            ];
        }

        File::ensureDirectoryExists(public_path('vendor/chikara'));
        File::put(
            public_path('vendor/chikara/manifest.json'),
            (string) json_encode($manifest, JSON_THROW_ON_ERROR),
        );
        Assets::flush();
    }
}
