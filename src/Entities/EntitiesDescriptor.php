<?php

namespace Chikara\Entities;

use Brick\VarExporter\VarExporter;
use Chikara\Http\Entities\Screen;
use Chikara\Http\Entities\Screens;
use InvalidArgumentException;
use ParseError;

/**
 * Read and write the entity directory.
 *
 * The file is bootstrap/chikara-entities.php, or config("chikara.entities") when that path is set.
 * Nothing else opens it. read() fails when the file is missing or a stored class is not a Screen.
 * write(), put(), and forget() replace the file. The parsed list stays in memory until flush().
 */
final class EntitiesDescriptor
{
    /** @var array<string, array<string, mixed>>|null */
    private ?array $entries = null;

    /**
     * Return the path of the entity directory.
     *
     * @return string config("chikara.entities") when it is a non-empty string, otherwise bootstrap/chikara-entities.php.
     */
    public function path(): string
    {
        $configured = config('chikara.entities');

        if (is_string($configured) && $configured !== '') {
            return $configured;
        }

        return app()->basePath('bootstrap/chikara-entities.php');
    }

    /**
     * Return every stored entry.
     *
     * @return array<string, array<string, mixed>> Entries keyed by slug. Throws when the file is missing or a stored class is not a Screen.
     */
    public function read(): array
    {
        if ($this->entries !== null) {
            return $this->entries;
        }

        $path = $this->path();

        if (! is_file($path)) {
            throw new InvalidArgumentException('The entity directory does not exist: '.$path);
        }

        $loaded = $this->import($path);

        if (! is_array($loaded)) {
            throw new InvalidArgumentException('The entity directory is not valid.');
        }

        foreach ($loaded as $slug => $entry) {
            if (! is_string($slug) || ! is_array($entry)) {
                throw new InvalidArgumentException('The entity directory is not valid.');
            }

            $this->assertEntry($slug, $entry);
        }

        return $this->entries = $loaded;
    }

    /**
     * Return every stored entry, or an empty list when the file does not exist.
     *
     * @return array<string, array<string, mixed>> Entries keyed by slug. A present file is checked by read().
     */
    public function all(): array
    {
        if (! is_file($this->path())) {
            return [];
        }

        return $this->read();
    }

    /**
     * Replace the directory with these entries.
     *
     * @param  array<string, array<string, mixed>>  $entries  Entries keyed by slug. Each one is checked before the file is written.
     */
    public function write(array $entries): void
    {
        ksort($entries, SORT_STRING);

        foreach ($entries as $slug => $entry) {
            if (! is_string($slug) || ! is_array($entry)) {
                throw new InvalidArgumentException('The entity directory is not valid.');
            }

            $this->assertEntry($slug, $entry);
        }

        $this->store($entries);
        $this->entries = $entries;
        $this->forgetScreenMap();
    }

    /**
     * Return one stored entry.
     *
     * @param  string  $slug  Entity slug.
     * @return array<string, mixed>|null The entry, or null when the slug is absent. A missing file is an empty directory for this call.
     */
    public function get(string $slug): ?array
    {
        $entries = is_file($this->path()) ? $this->read() : [];

        return $entries[$slug] ?? null;
    }

    /**
     * Store one entry and rewrite the file.
     *
     * @param  string  $slug  Entity slug.
     * @param  array<string, mixed>  $entry  Entry checked by write(). A missing file is created.
     */
    public function put(string $slug, array $entry): void
    {
        $entries = is_file($this->path()) ? $this->read() : [];
        $entries[$slug] = $entry;
        $this->write($entries);
    }

    /**
     * Remove one slug and rewrite the file.
     *
     * @param  string  $slug  Entity slug. An unknown slug leaves the file unchanged. A missing file does nothing.
     */
    public function forget(string $slug): void
    {
        if (! is_file($this->path())) {
            return;
        }

        $entries = $this->read();

        if (! array_key_exists($slug, $entries)) {
            return;
        }

        unset($entries[$slug]);
        $this->write($entries);
    }

    /**
     * Return one entry as a value object.
     *
     * @param  string  $slug  Entity slug.
     * @return EntityEntry|null The entry, or null when the slug is absent. A missing file is an empty directory for this call.
     */
    public function describe(string $slug): ?EntityEntry
    {
        $entry = $this->get($slug);

        if ($entry === null) {
            return null;
        }

        return new EntityEntry(
            slug: $slug,
            screen: $entry['screen'],
            model: $entry['model'],
            definition: $entry['definition'],
            listing: $entry['listing'],
            operations: $entry['operations'],
            softDeletes: $entry['soft_deletes'],
        );
    }

    /**
     * Forget the parsed list so the next read opens the file again.
     */
    public function flush(): void
    {
        $this->entries = null;
    }

    /**
     * Load the PHP file without the include cache.
     *
     * A second require of the same path would return true. The source is evaluated so a rewrite in
     * this process is visible after flush().
     *
     * @param  string  $path  Absolute path of the directory file.
     * @return mixed The value returned by the file. Throws when the source cannot be read or parsed.
     */
    private function import(string $path): mixed
    {
        $source = file_get_contents($path);

        if (! is_string($source)) {
            throw new InvalidArgumentException('The entity directory cannot be read.');
        }

        $source = preg_replace('/^\s*<\?php\s*/', '', $source) ?? $source;

        try {
            return eval($source);
        } catch (ParseError) {
            throw new InvalidArgumentException('The entity directory is not valid.');
        }
    }

    /**
     * Write the PHP file that returns the entries.
     *
     * @param  array<string, array<string, mixed>>  $entries  Entries already checked.
     */
    private function store(array $entries): void
    {
        $path = $this->path();
        $directory = dirname($path);

        if (! is_dir($directory)) {
            mkdir($directory, 0755, true);
        }

        file_put_contents($path, "<?php\n\n".VarExporter::export($entries, VarExporter::ADD_RETURN | VarExporter::TRAILING_COMMA_IN_ARRAY));
    }

    /**
     * Drop the Screen map so the next lookup reads the new entries.
     */
    private function forgetScreenMap(): void
    {
        if (app()->resolved(Screens::class)) {
            app(Screens::class)->flush();
        }
    }

    /**
     * Reject an entry whose shape or Screen class is wrong.
     *
     * @param  string  $slug  Key the entry is stored under.
     * @param  array<string, mixed>  $entry  One directory entry.
     * @return void Throws when a field is missing, the class is not a Screen, or its slug differs.
     */
    private function assertEntry(string $slug, array $entry): void
    {
        foreach (['screen', 'model', 'definition', 'listing', 'operations', 'soft_deletes'] as $key) {
            if (! array_key_exists($key, $entry)) {
                throw new InvalidArgumentException("The entry [{$slug}] is incomplete.");
            }
        }

        $screen = $entry['screen'];

        if (! is_string($screen) || ! class_exists($screen) || ! is_a($screen, Screen::class, true)) {
            throw new InvalidArgumentException('['.(is_string($screen) ? $screen : $slug).'] is not a Screen.');
        }

        if ($screen::slug() !== $slug) {
            throw new InvalidArgumentException("The slug [{$slug}] does not belong to [{$screen}].");
        }

        if (! is_string($entry['model'])) {
            throw new InvalidArgumentException("The model of [{$slug}] is not a class.");
        }

        if (! is_string($entry['definition']) && $entry['definition'] !== null) {
            throw new InvalidArgumentException("The definition of [{$slug}] is not a class.");
        }

        if (! is_string($entry['listing']) && $entry['listing'] !== null) {
            throw new InvalidArgumentException("The listing of [{$slug}] is not a class.");
        }

        if (! is_bool($entry['soft_deletes']) || ! is_array($entry['operations']) || ! array_is_list($entry['operations'])) {
            throw new InvalidArgumentException("The operations of [{$slug}] are not valid.");
        }

        foreach ($entry['operations'] as $operation) {
            if (! in_array($operation, ['list', 'show', 'create', 'update', 'inline', 'delete'], true)) {
                throw new InvalidArgumentException("The operation [{$operation}] of [{$slug}] is not valid.");
            }
        }
    }
}
