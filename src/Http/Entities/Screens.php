<?php

namespace Chikara\Http\Entities;

use Illuminate\Support\Facades\Cache;
use InvalidArgumentException;
use Symfony\Component\Finder\Finder;

final class Screens
{
    /**
     * @return class-string<Screen>|null
     */
    public static function find(string $slug): ?string
    {
        $class = self::map()[$slug] ?? null;

        if (! is_string($class) || ! is_a($class, Screen::class, true)) {
            return null;
        }

        return $class;
    }

    /**
     * @return array<string, class-string<Screen>>
     */
    private static function map(): array
    {
        $directory = app_path('Entities');
        $stamp = self::stamp($directory);
        $cached = Cache::get('chikara.screens');

        if (is_array($cached) && ($cached['stamp'] ?? null) === $stamp && is_array($cached['map'] ?? null)) {
            /** @var array<string, class-string<Screen>> $map */
            $map = $cached['map'];

            return $map;
        }

        $map = self::discover($directory);
        Cache::forever('chikara.screens', ['stamp' => $stamp, 'map' => $map]);

        return $map;
    }

    private static function stamp(string $directory): string
    {
        if (! is_dir($directory)) {
            return 'missing';
        }

        $parts = [];

        foreach (Finder::create()->files()->name('*.php')->in($directory) as $file) {
            $parts[] = $file->getRelativePathname().':'.$file->getMTime();
        }

        sort($parts);

        return sha1(implode("\n", $parts));
    }

    /**
     * @return array<string, class-string<Screen>>
     */
    private static function discover(string $directory): array
    {
        if (! is_dir($directory)) {
            return [];
        }

        $map = [];

        foreach (Finder::create()->files()->name('*.php')->in($directory) as $file) {
            $source = $file->getContents();

            if (! str_contains($source, 'implements Screen')) {
                continue;
            }

            $class = self::className($source);

            if ($class === null || ! is_a($class, Screen::class, true)) {
                continue;
            }

            $slug = $class::slug();

            if ($slug === '') {
                throw new InvalidArgumentException("Lo slug di [{$class}] è vuoto.");
            }

            if (isset($map[$slug])) {
                throw new InvalidArgumentException("Lo slug [{$slug}] è usato da [{$map[$slug]}] e da [{$class}].");
            }

            $map[$slug] = $class;
        }

        return $map;
    }

    private static function className(string $source): ?string
    {
        if (preg_match('/^\s*namespace\s+([A-Za-z0-9_\\\\]+)\s*;/m', $source, $namespace) !== 1) {
            return null;
        }

        if (preg_match('/\bclass\s+([A-Za-z0-9_]+)/', $source, $class) !== 1) {
            return null;
        }

        return $namespace[1].'\\'.$class[1];
    }
}
