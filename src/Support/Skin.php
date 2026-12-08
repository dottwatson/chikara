<?php

namespace Chikara\Support;

/**
 * The skin catalog and the CSS the panel head loads.
 *
 * compiled() is the shipped list: neutral, the studio skins, then the Bootswatch skins. choices()
 * is that list plus the configured skin when the configured name is not shipped. stylesheets()
 * maps each choice to the head URLs. css() returns inline variables only for a skin that is not in
 * the shipped list, loaded from a PHP palette in the app or in the package.
 */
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
     * List the skin CSS files shipped in dist.
     *
     * @return list<string> "neutral", then the studio names, then the Bootswatch names. Pages do not scan the directory.
     */
    public static function compiled(): array
    {
        return array_merge(['neutral'], self::STUDIO, self::BOOTSWATCH);
    }

    /**
     * List the skins the switcher can offer.
     *
     * @return list<string> The compiled names, with chikara.skin appended when it is not already in that list.
     */
    public static function choices(): array
    {
        $names = self::compiled();
        $configured = (string) config('chikara.skin', 'neutral');

        if (! in_array($configured, $names, true)) {
            $names[] = $configured;
        }

        return $names;
    }

    /**
     * Map each choice to the stylesheet URLs the head script swaps.
     *
     * base replaces Bootstrap. extra is the small neutral palette. php is true when the skin is not a
     * shipped CSS file and css() must print variables instead.
     *
     * @return array<string, array{base: ?string, extra: ?string, php: bool}> One entry per choice, keyed by skin name.
     */
    public static function stylesheets(): array
    {
        $bootstrap = Assets::url(Assets::BOOTSTRAP);
        $compiled = array_flip(self::compiled());
        $map = [];

        foreach (self::choices() as $name) {
            if (! isset($compiled[$name])) {
                $map[$name] = ['base' => $bootstrap, 'extra' => null, 'php' => true];

                continue;
            }

            $href = Assets::url(Assets::skin($name));

            if ($name === 'neutral') {
                $map[$name] = ['base' => $bootstrap, 'extra' => $href, 'php' => false];

                continue;
            }

            $map[$name] = ['base' => $href, 'extra' => null, 'php' => false];
        }

        return $map;
    }

    /**
     * Build the inline palette for a skin that has no shipped CSS file.
     *
     * @return string CSS custom properties for light and dark, or an empty string when the configured skin is shipped.
     */
    public static function css(): string
    {
        $name = (string) config('chikara.skin', 'neutral');

        if (in_array($name, self::compiled(), true)) {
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

    /**
     * Return the package-relative path of one skin stylesheet.
     *
     * @param  string  $name  Skin name, used as the file name.
     * @return string vendor/dottwatson/chikara/resources/css/skins/{name}.css.
     */
    public static function stylesheetPath(string $name): string
    {
        return 'vendor/dottwatson/chikara/resources/css/skins/'.$name.'.css';
    }

    /**
     * Load a PHP palette, preferring the application file.
     *
     * @param  string  $name  Skin name.
     * @return array{light?: array<string, string>, dark?: array<string, string>} The required PHP array, or an empty array when neither the app nor the package file exists.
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
}
