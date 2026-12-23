<?php

namespace Chikara\Support;

/**
 * Panel language files shipped by the package, and the fallback chain for a locale tag.
 *
 * Directory names use underscores, such as pt_BR and zh_CN. A regional tag tries the exact
 * directory, then the language, then a shipped alias such as zh for zh_CN.
 */
class Locales
{
    /**
     * Language directories under lang/.
     *
     * @return list<string>
     */
    public static function shipped(): array
    {
        return [
            'ar',
            'bg',
            'cs',
            'da',
            'de',
            'el',
            'en',
            'es',
            'fi',
            'fr',
            'hi',
            'hr',
            'hu',
            'id',
            'it',
            'ja',
            'ko',
            'nb',
            'nl',
            'pl',
            'pt',
            'pt_BR',
            'ro',
            'ru',
            'sk',
            'sv',
            'tr',
            'uk',
            'zh_CN',
        ];
    }

    /**
     * Locale tags to try, in order, before the application fallback locale.
     *
     * @return list<string>
     */
    public static function candidates(string $locale): array
    {
        $normalized = str_replace('-', '_', $locale);
        $parts = explode('_', $normalized);
        $language = strtolower($parts[0] ?? '');
        $region = strtoupper($parts[1] ?? '');
        $candidates = [$locale, $normalized];

        if ($language === 'pt' && $region === 'BR') {
            $candidates[] = 'pt_BR';
        }

        if ($language === 'zh' && ($region === '' || $region === 'CN' || $region === 'HANS' || $region === 'SG')) {
            $candidates[] = 'zh_CN';
        }

        if (in_array($language, ['no', 'nn', 'nb'], true)) {
            $candidates[] = 'nb';
        }

        if ($language !== '') {
            $candidates[] = $language;
        }

        return array_values(array_unique(array_filter($candidates, fn (string $candidate): bool => $candidate !== '')));
    }

    /**
     * Whether the locale is written right to left.
     */
    public static function rtl(string $locale): bool
    {
        $language = strtolower(explode('_', str_replace('-', '_', $locale))[0] ?? '');

        return in_array($language, ['ar', 'fa', 'he', 'ur'], true);
    }
}
