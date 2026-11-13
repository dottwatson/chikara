<?php

namespace Chikara\Support;

class Skin
{
    public static function css(): string
    {
        $name = (string) config('chikara.skin', 'neutral');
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
}
