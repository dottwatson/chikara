<?php

namespace Chikara;

use Chikara\Console\InlineEditorCommand;
use Chikara\Console\InstallCommand;
use Chikara\Console\ResourceCommand;
use Chikara\Exceptions\Renderer;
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
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'chikara');
        $this->loadTranslationsFrom(__DIR__.'/../lang', 'chikara');

        foreach (['input', 'select', 'date', 'money', 'switch', 'repeatable', 'field'] as $component) {
            Blade::component('chikara::components.form.'.$component, 'form.'.$component);
        }

        $this->publishes([
            __DIR__.'/../config/chikara.php' => config_path('chikara.php'),
        ], 'chikara-config');

        if ($this->app->runningInConsole()) {
            $this->commands([
                InstallCommand::class,
                InlineEditorCommand::class,
                ResourceCommand::class,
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
