<?php

namespace Chikara;

use Chikara\Console\EntityCommand;
use Chikara\Console\InlineEditorCommand;
use Chikara\Console\InstallCommand;
use Chikara\Exceptions\Renderer;
use Chikara\Logging\Channel;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\ServiceProvider;
use Throwable;

class ChikaraServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        Chikara::flush();

        $this->mergeConfigFrom(__DIR__.'/../config/chikara.php', 'chikara');
    }

    public function boot(): void
    {
        Channel::register();

        $this->loadViewsFrom(__DIR__.'/../resources/views', 'chikara');
        $this->loadTranslationsFrom(__DIR__.'/../lang', 'chikara');

        foreach (['input', 'select', 'date', 'money', 'switch', 'repeatable', 'field'] as $component) {
            Blade::component('chikara::components.form.'.$component, 'form.'.$component);
        }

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
