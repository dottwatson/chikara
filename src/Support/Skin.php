<?php

namespace Chikara\Support;

use Illuminate\Support\Facades\Vite;
use Throwable;

class Skin
{
    /**
     * Original compiled Bootstrap skins. Each file has a light palette and a dark one.
     *
     * @var list<string>
     */
    public const STUDIO = [
        'clean',
        'quill',
        'quartz',
        'inkwell',
        'ledger',
        'harbor',
        'north',
        'mist',
        'atelier',
        'grove',
        'vellum',
        'linen',
        'cedar',
        'parchment',
    ];

    /**
     * The Bootswatch themes shipped as CSS, in the bootstrap.build gallery order.
     *
     * @var list<string>
     */
    public const BOOTSWATCH = [
        'superhero',
        'materia',
        'journal',
        'solar',
        'sandstone',
        'cerulean',
        'cyborg',
        'slate',
        'united',
        'lumen',
        'pulse',
        'simplex',
        'cosmo',
        'flatly',
        'litera',
        'sketchy',
        'spacelab',
        'minty',
    ];

    /**
     * @return list<string>
     */
    public static function choices(): array
    {
        $names = array_merge(['neutral'], self::STUDIO, self::BOOTSWATCH);
        $configured = (string) config('chikara.skin', 'neutral');

        if (! in_array($configured, $names, true)) {
            $names[] = $configured;
        }

        return $names;
    }

    /**
     * Stylesheet URLs for the head script. `base` replaces Bootstrap.
     * `extra` is the small neutral palette. `php` keeps the inline PHP skin.
     *
     * @return array<string, array{base: ?string, extra: ?string, php: bool}>
     */
    public static function stylesheets(): array
    {
        $bootstrap = self::viteAsset('node_modules/bootstrap/dist/css/bootstrap.min.css');
        $map = [];

        foreach (self::choices() as $name) {
            $path = self::stylesheetPath($name);
            $href = is_file(base_path($path)) ? self::viteAsset($path) : null;

            if ($name === 'neutral') {
                $map[$name] = ['base' => $bootstrap, 'extra' => $href, 'php' => false];

                continue;
            }

            if ($href !== null) {
                $map[$name] = ['base' => $href, 'extra' => null, 'php' => false];

                continue;
            }

            $map[$name] = ['base' => $bootstrap, 'extra' => null, 'php' => true];
        }

        return $map;
    }

    public static function css(): string
    {
        $name = (string) config('chikara.skin', 'neutral');

        if (is_file(base_path(self::stylesheetPath($name)))) {
            return '';
        }

        $variables = self::load($name);
        $css = '';

        foreach (['light' => ':root, [data-bs-theme="light"]', 'dark' => '[data-bs-theme="dark"]'] as $mode => $selector) {
            $body = '';

            foreach ($variables[$mode] ?? [] as $variable => $value) {
                $body .= $variable.':'.$value.';';
            }

            $css .= $selector.'{'.$body.'}';
        }

        return $css;
    }

    public static function stylesheetPath(string $name): string
    {
        return 'vendor/dottwatson/chikara/resources/css/skins/'.$name.'.css';
    }

    /**
     * @return array{light?: array<string, string>, dark?: array<string, string>}
     */
    protected static function load(string $name): array
    {
        $appSkin = resource_path('chikara/skins/'.$name.'.php');

        if (is_file($appSkin)) {
            return require $appSkin;
        }

        $packageSkin = dirname(__DIR__, 2).'/resources/skins/'.$name.'.php';

        if (is_file($packageSkin)) {
            return require $packageSkin;
        }

        return [];
    }

    protected static function viteAsset(string $path): ?string
    {
        if (! is_file(base_path($path))) {
            return null;
        }

        try {
            return Vite::asset($path);
        } catch (Throwable) {
            return null;
        }
    }
}
