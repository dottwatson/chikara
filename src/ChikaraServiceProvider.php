<?php

namespace Chikara;

use Chikara\Ai\GeneratedFile;
use Chikara\Attachments\AttachmentLifecycle;
use Chikara\Console\DoctorCommand;
use Chikara\Console\EmbedCommand;
use Chikara\Console\EntityCommand;
use Chikara\Console\InlineEditorCommand;
use Chikara\Console\InstallCommand;
use Chikara\Console\ManCommand;
use Chikara\Console\PermissionsCommand;
use Chikara\Console\RefreshCommand;
use Chikara\Docs\Manual;
use Chikara\Entities\DefinitionRegistry;
use Chikara\Entities\EntitiesDescriptor;
use Chikara\Exceptions\Renderer;
use Chikara\Http\Entities\Screens;
use Chikara\Logging\Channel;
use Chikara\Menu\MenuLoader;
use Chikara\Menu\MenuRegistry;
use Chikara\Support\Locales;
use Chikara\Support\SchemaInspector;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Events\MigrationsEnded;
use Illuminate\Database\Events\SchemaLoaded;
use Illuminate\Foundation\Console\AboutCommand;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Throwable;

/**
 * Boots the package.
 *
 * register() binds MenuRegistry, Screens, EntitiesDescriptor, DefinitionRegistry, and SchemaInspector,
 * merges config/chikara.php, and builds the Manual. It also flushes the
 * menu. boot() flushes the column cache after migrations, registers the log channel, the views,
 * the translations and their regional fallback, the Blade components chikara.table, chikara.action, and chikara.actions, the
 * menu from config/menu/top.php and config/menu/sidebar.php, the publish tags, and, in the console,
 * the commands. Exceptions under the panel prefix go through Exceptions\Renderer.
 */
class ChikaraServiceProvider extends ServiceProvider
{
    /**
     * Bind the package singletons and merge the config.
     */
    public function register(): void
    {
        $this->app->singleton(MenuRegistry::class);
        $this->app->singleton(Screens::class);
        $this->app->singleton(EntitiesDescriptor::class);
        $this->app->singleton(DefinitionRegistry::class);
        $this->app->singleton(SchemaInspector::class);
        $this->app->singleton(AttachmentLifecycle::class);

        Chikara::flush();

        $this->mergeConfigFrom(__DIR__.'/../config/chikara.php', 'chikara');
        $this->app->singleton(Manual::class, fn (): Manual => Manual::package());

        $this->app->booted(function (): void {
            $disk = 'filesystems.disks.'.GeneratedFile::DISK;

            if (config($disk) !== null) {
                return;
            }

            config([
                $disk => [
                    'driver' => 'local',
                    'root' => storage_path('app/private/chikara-ai'),
                    'throw' => true,
                ],
            ]);
        });
    }

    /**
     * Register views, translations, assets, commands, and the panel error renderer.
     */
    public function boot(): void
    {
        MenuLoader::fromConfig();

        Event::listen(MigrationsEnded::class, function (): void {
            $this->app->make(SchemaInspector::class)->flush();
        });
        Event::listen(SchemaLoaded::class, function (): void {
            $this->app->make(SchemaInspector::class)->flush();
        });

        Channel::register();

        AboutCommand::add('Chikara', function (): array {
            $guard = config('chikara.auth.guard');

            return [
                'Prefix' => (string) config('chikara.prefix'),
                'Guard' => is_string($guard) && $guard !== '' ? $guard : 'default',
                'Log level' => (string) config('chikara.log.level', 'debug'),
            ];
        });

        $this->loadViewsFrom(__DIR__.'/../resources/views', 'chikara');
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
        $this->loadTranslationsFrom(__DIR__.'/../lang', 'chikara');
        $this->app->afterResolving('translator', function ($translator): void {
            $translator->determineLocalesUsing(function (array $locales): array {
                $expanded = [];

                foreach ($locales as $locale) {
                    foreach (Locales::candidates((string) $locale) as $candidate) {
                        $expanded[] = $candidate;
                    }
                }

                return array_values(array_unique($expanded));
            });
        });

        // Eloquent fires eloquent.deleting:{subclass}. Model::deleting() listens only on the base class.
        Event::listen('eloquent.deleting: *', function (string $event, array $payload): void {
            $model = $payload[0] ?? null;

            if ($model instanceof Model) {
                $this->app->make(AttachmentLifecycle::class)->deleting($model);
            }
        });
        Event::listen('eloquent.deleted: *', function (string $event, array $payload): void {
            $model = $payload[0] ?? null;

            if ($model instanceof Model) {
                $this->app->make(AttachmentLifecycle::class)->deleted($model);
            }
        });

        Blade::component('chikara::components.table', 'chikara.table');
        Blade::component('chikara::components.action', 'chikara.action');
        Blade::component('chikara::components.action-group', 'chikara.actions');

        $this->publishes([
            __DIR__.'/../config/chikara.php' => config_path('chikara.php'),
        ], 'chikara-config');

        $this->publishes([
            __DIR__.'/../resources/views' => resource_path('views/vendor/chikara'),
        ], 'chikara-views');

        $this->publishes([
            __DIR__.'/../lang' => $this->app->langPath('vendor/chikara'),
        ], 'chikara-lang');

        $this->publishes([
            __DIR__.'/../stubs/routes/chikara.php' => base_path('routes/chikara.php'),
            __DIR__.'/../stubs/config/menu/top.php' => config_path('menu/top.php'),
            __DIR__.'/../stubs/config/menu/sidebar.php' => config_path('menu/sidebar.php'),
        ], 'chikara-routes');

        $this->publishes([
            __DIR__.'/../dist' => public_path('vendor/chikara'),
        ], 'chikara-assets');

        if ($this->app->runningInConsole()) {
            $this->commands([
                InstallCommand::class,
                DoctorCommand::class,
                InlineEditorCommand::class,
                EmbedCommand::class,
                EntityCommand::class,
                PermissionsCommand::class,
                ManCommand::class,
                RefreshCommand::class,
            ]);
        }

        $this->callAfterResolving(ExceptionHandler::class, function ($handler): void {
            if (method_exists($handler, 'renderable')) {
                $handler->renderable(function (Throwable $e, Request $request) {
                    return Renderer::render($e, $request);
                });
            }
        });
    }
}
