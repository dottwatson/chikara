<?php

namespace Chikara\Http\Entities;

use Chikara\Entities\DefinitionRegistry;
use InvalidArgumentException;
use PhpToken;
use ReflectionClass;
use Symfony\Component\Finder\Finder;

/**
 * Registry of Screens. The key is the slug.
 *
 * The first read discovers classes that implement Screen under config("chikara.screens"), which
 * defaults to app/Entities, or reads bootstrap/cache/chikara-screens.php when that cache exists.
 * It then hands the map to DefinitionRegistry. find() looks up a slug. forDefinition() and
 * forModel() walk the map. flush() also clears the definition registry. A configured class that
 * does not implement Screen is an error. A class found in a directory that does not implement
 * Screen is skipped.
 */
final class Screens
{
    /** @var array<string, class-string<Screen>>|null */
    private ?array $map = null;

    /**
     * Return the Screen class registered under this slug.
     *
     * @param  string  $slug  Screen slug.
     * @return class-string<Screen>|null The Screen class, or null when the slug is unknown.
     */
    public static function find(string $slug): ?string
    {
        return app(self::class)->map()[$slug] ?? null;
    }

    /**
     * Return the Screen that exposes this definition class.
     *
     * @param  class-string  $definition  Definition class name compared with Screen::definition().
     * @return class-string<Screen>|null The Screen class, or null when no Screen exposes that definition.
     */
    public static function forDefinition(string $definition): ?string
    {
        foreach (app(self::class)->map() as $screen) {
            if ($screen::definition() === $definition) {
                return $screen;
            }
        }

        return null;
    }

    /**
     * Return every Screen whose model is this class.
     *
     * @param  string  $model  Model class name compared with Screen::model().
     * @return list<class-string<Screen>> Matching Screen classes. Empty when none match.
     */
    public static function forModel(string $model): array
    {
        $screens = [];

        foreach (app(self::class)->map() as $screen) {
            if ($screen::model() === $model) {
                $screens[] = $screen;
            }
        }

        return $screens;
    }

    /**
     * Forget the map and clear the definition registry.
     */
    public function flush(): void
    {
        $this->map = null;
        app(DefinitionRegistry::class)->flush();
    }

    /**
     * Return the path of the Screen cache file.
     *
     * @return string bootstrap/cache/chikara-screens.php.
     */
    public function cachePath(): string
    {
        return app()->bootstrapPath('cache/chikara-screens.php');
    }

    /**
     * Return the slug-to-Screen map, discovering or reading the cache on the first call.
     *
     * The discovered map is passed to DefinitionRegistry::ingest() before it is stored.
     *
     * @return array<string, class-string<Screen>> Screens keyed by slug.
     */
    public function map(): array
    {
        if ($this->map !== null) {
            return $this->map;
        }

        $discovered = $this->readCache() ?? $this->discover();
        app(DefinitionRegistry::class)->ingest($discovered);
        $this->map = $discovered;

        return $this->map;
    }

    /**
     * Scan the configured paths and classes for Screens.
     *
     * @return array<string, class-string<Screen>> Screens keyed by slug. Throws when chikara.screens is not a list, an entry is empty, or a configured class is not a Screen.
     */
    public function discover(): array
    {
        $entries = config('chikara.screens');

        if ($entries === null) {
            $entries = [app_path('Entities')];
        }

        if (! is_array($entries)) {
            throw new InvalidArgumentException('chikara.screens non è un elenco di percorsi.');
        }

        $map = [];

        foreach ($entries as $entry) {
            if (! is_string($entry) || $entry === '') {
                throw new InvalidArgumentException('Una voce di chikara.screens non è un percorso.');
            }

            if (is_dir($entry)) {
                $this->discoverDirectory($entry, $map);

                continue;
            }

            if (class_exists($entry) || $this->looksLikeClass($entry)) {
                if (! class_exists($entry)) {
                    throw new InvalidArgumentException("[{$entry}] non è una Screen.");
                }

                $this->consider($entry, $map, true);

                continue;
            }
        }

        return $map;
    }

    /**
     * Require every PHP file in a directory and consider the classes it declares.
     *
     * @param  string  $directory  Directory passed to Finder.
     * @param  array<string, class-string<Screen>>  $map  Map updated in place. Classes that are not instantiable Screens are skipped.
     */
    private function discoverDirectory(string $directory, array &$map): void
    {
        foreach (Finder::create()->files()->name('*.php')->in($directory) as $file) {
            $classes = $this->classNames($file->getContents());
            require_once $file->getRealPath();

            foreach ($classes as $class) {
                $this->consider($class, $map, false);
            }
        }
    }

    /**
     * Add a class to the map when it is an instantiable Screen.
     *
     * @param  string  $class  Class name.
     * @param  array<string, class-string<Screen>>  $map  Map updated in place.
     * @param  bool  $required  True when a missing class or a non-Screen must throw. False skips those cases.
     */
    private function consider(string $class, array &$map, bool $required): void
    {
        if (! class_exists($class)) {
            if ($required) {
                throw new InvalidArgumentException("[{$class}] non è una Screen.");
            }

            return;
        }

        $reflection = new ReflectionClass($class);

        if (! $reflection->implementsInterface(Screen::class) || ! $reflection->isInstantiable()) {
            if ($required) {
                throw new InvalidArgumentException("[{$class}] non è una Screen.");
            }

            return;
        }

        $this->add($reflection->getName(), $map);
    }

    /**
     * Store one Screen under its slug.
     *
     * @param  class-string<Screen>  $class  Screen class.
     * @param  array<string, class-string<Screen>>  $map  Map updated in place.
     * @return void Throws when the slug is empty or already used by another class.
     */
    private function add(string $class, array &$map): void
    {
        $slug = $class::slug();

        if ($slug === '') {
            throw new InvalidArgumentException("Lo slug di [{$class}] è vuoto.");
        }

        if (isset($map[$slug])) {
            throw new InvalidArgumentException("Lo slug [{$slug}] è usato da [{$map[$slug]}] e da [{$class}].");
        }

        $map[$slug] = $class;
    }

    /**
     * Load the Screen cache, or report that there is no cache file.
     *
     * @return array<string, class-string<Screen>>|null The verified map, or null when the file does not exist. Throws when the file is not a slug-to-class map or a cached slug does not belong to that class.
     */
    private function readCache(): ?array
    {
        $path = $this->cachePath();

        if (! is_file($path)) {
            return null;
        }

        $loaded = require $path;

        if (! is_array($loaded)) {
            throw new InvalidArgumentException('La cache delle Screen non è valida.');
        }

        $map = [];

        foreach ($loaded as $slug => $class) {
            if (! is_string($slug) || ! is_string($class)) {
                throw new InvalidArgumentException('La cache delle Screen non è valida.');
            }

            $this->consider($class, $map, true);

            if (($map[$slug] ?? null) !== $class) {
                throw new InvalidArgumentException("Lo slug [{$slug}] non appartiene a [{$class}].");
            }
        }

        return $map;
    }

    /**
     * List the classes declared in one PHP source.
     *
     * @param  string  $source  File contents. Anonymous classes created with new are skipped.
     * @return list<class-string> Qualified class names found in the source.
     */
    private function classNames(string $source): array
    {
        $tokens = PhpToken::tokenize($source);
        $namespace = '';
        $classes = [];
        $count = count($tokens);

        for ($index = 0; $index < $count; $index++) {
            if ($tokens[$index]->is(T_NAMESPACE)) {
                $namespace = $this->qualifiedName($tokens, $index + 1);

                continue;
            }

            if (! $tokens[$index]->is(T_CLASS)) {
                continue;
            }

            $previous = $this->previousMeaningful($tokens, $index);

            if ($previous instanceof PhpToken && $previous->is(T_NEW)) {
                continue;
            }

            $name = $this->qualifiedName($tokens, $index + 1);

            if ($name === '') {
                continue;
            }

            $classes[] = $namespace === '' ? $name : $namespace.'\\'.$name;
        }

        return $classes;
    }

    /**
     * Read a name starting at one token.
     *
     * @param  list<PhpToken>  $tokens  Tokenized source.
     * @param  int  $start  Index of the first token after namespace or class.
     * @return string The name without a leading slash. An empty string when no name follows.
     */
    private function qualifiedName(array $tokens, int $start): string
    {
        $name = '';
        $count = count($tokens);

        for ($index = $start; $index < $count; $index++) {
            $token = $tokens[$index];

            if ($token->is(T_WHITESPACE) || $token->is(T_COMMENT) || $token->is(T_DOC_COMMENT)) {
                if ($name === '') {
                    continue;
                }

                break;
            }

            if ($token->is(T_NAME_QUALIFIED) || $token->is(T_NAME_FULLY_QUALIFIED) || $token->is(T_STRING)) {
                if ($name !== '' && ! str_ends_with($name, '\\')) {
                    break;
                }

                $name .= $token->text;

                continue;
            }

            if ($token->is(T_NS_SEPARATOR)) {
                $name .= $token->text;

                continue;
            }

            break;
        }

        return ltrim($name, '\\');
    }

    /**
     * Guess whether a config entry is a class name rather than a path.
     *
     * @param  string  $entry  Config entry.
     * @return bool True when it contains no slash and matches a class-name pattern.
     */
    private function looksLikeClass(string $entry): bool
    {
        return ! str_contains($entry, '/') && preg_match('/^[A-Za-z_\\\\][A-Za-z0-9_\\\\]*$/', $entry) === 1;
    }

    /**
     * Return the nearest token that is not whitespace or a comment.
     *
     * @param  list<PhpToken>  $tokens  Tokenized source.
     * @param  int  $index  Index to look backward from.
     * @return PhpToken|null That token, or null at the start of the file.
     */
    private function previousMeaningful(array $tokens, int $index): ?PhpToken
    {
        for ($cursor = $index - 1; $cursor >= 0; $cursor--) {
            if ($tokens[$cursor]->is(T_WHITESPACE) || $tokens[$cursor]->is(T_COMMENT) || $tokens[$cursor]->is(T_DOC_COMMENT)) {
                continue;
            }

            return $tokens[$cursor];
        }

        return null;
    }
}
