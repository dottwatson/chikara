<?php

namespace Chikara;

use Chikara\Console\EntityCommand;
use Chikara\Console\InlineEditorCommand;
use Chikara\Console\InstallCommand;
use Chikara\Console\ManCommand;
use Chikara\Console\PublishCommand;
use Chikara\Docs\Manual;
use Chikara\Exceptions\Renderer;
use Chikara\Http\Controllers\RelationController;
use Chikara\Http\Middleware\Authenticate;
use Chikara\Http\Middleware\SetLocale;
use Chikara\Logging\Channel;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Throwable;

class ChikaraServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        Chikara::flush();

        $this->mergeConfigFrom(__DIR__.'/../config/chikara.php', 'chikara');
        $this->app->singleton(Manual::class, fn (): Manual => Manual::package());
    }

    public function boot(): void
    {
        Channel::register();

        Route::middleware(['web', SetLocale::class])
            ->prefix((string) config('chikara.prefix'))
            ->group(function (): void {
                Route::middleware(Authenticate::class)->group(function (): void {
                    Route::get('relations/{screen}/{column}', RelationController::class)
                        ->name('chikara.relations')
                        ->where([
                            'screen' => '[A-Za-z0-9_-]+',
                            'column' => '[A-Za-z0-9_]+',
                        ]);
                });
            });

        $this->loadViewsFrom(__DIR__.'/../resources/views', 'chikara');
        $this->loadTranslationsFrom(__DIR__.'/../lang', 'chikara');

        Blade::component('chikara::components.form.input', 'form.input');

        Blade::component('chikara::components.table', 'chikara.table');
        Blade::component('chikara::components.action', 'chikara.action');
        Blade::component('chikara::components.action-group', 'chikara.actions');
        Blade::component('chikara::components.action-group-dropdown', 'chikara.actions-dropdown');

        $this->publishes([
            __DIR__.'/../config/chikara.php' => config_path('chikara.php'),
        ], 'chikara-config');

        if ($this->app->runningInConsole()) {
            $this->commands([
                InstallCommand::class,
                InlineEditorCommand::class,
                EntityCommand::class,
                PublishCommand::class,
                ManCommand::class,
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
