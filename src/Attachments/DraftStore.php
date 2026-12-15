<?php

namespace Chikara\Attachments;

use Chikara\EntityAttachment;
use Chikara\EntityDefinition;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

/**
 * Draft folders for attachment boards.
 *
 * The session holds the ids opened for the current user. The folder is created on the local
 * disk at the first ajax gesture, not when the form opens. attachments.json is a list of
 * entries. Bytes sit beside it. An id that is not in the session is never read.
 */
final class DraftStore
{
    public const string SESSION = 'chikara.attachment_drafts';

    public const string FIELD = 'attachment_draft';

    /**
     * @var list<string>
     */
    private const array KEYS = [
        'id',
        'slot',
        'source',
        'stored_id',
        'name',
        'mime',
        'size',
        'position',
        'temp',
        'thumb',
        'icon',
        'meta',
        'removed',
    ];

    /**
     * Open a draft id for this form, or reuse the id already posted.
     *
     * The folder is not created here.
     *
     * @param  EntityDefinition  $definition  Definition that declared the slots.
     * @param  string  $operation  create or edit.
     * @param  Model|null  $model  Row being edited. Null on create.
     * @return string Uuid stored in the session.
     */
    public function open(EntityDefinition $definition, string $operation, ?Model $model): string
    {
        $current = request()->old(self::FIELD);

        if (! is_string($current) || $current === '') {
            $current = request()->input(self::FIELD);
        }

        if (is_string($current) && $this->owns($current)) {
            return $current;
        }

        $id = (string) Str::uuid();
        $drafts = session(self::SESSION, []);

        if (! is_array($drafts)) {
            $drafts = [];
        }

        $drafts[$id] = [
            'definition' => $definition::class,
            'operation' => $operation,
            'key' => $model?->getKey(),
        ];
        session([self::SESSION => $drafts]);

        return $id;
    }

    /**
     * Report whether this id belongs to the current session.
     *
     * @param  string  $id  Candidate draft id. A value that is not a uuid is not owned.
     */
    public function owns(string $id): bool
    {
        if (! $this->identifier($id)) {
            return false;
        }

        $drafts = session(self::SESSION, []);

        return is_array($drafts) && isset($drafts[$id]) && is_array($drafts[$id]);
    }

    /**
     * Read the session record of an owned draft.
     *
     * @param  string  $id  Draft id that owns() accepted.
     * @return array{definition: string, operation: string, key: mixed}|null Null when the id is not owned. The folder is not touched.
     */
    public function context(string $id): ?array
    {
        if (! $this->owns($id)) {
            return null;
        }

        $drafts = session(self::SESSION, []);
        $context = is_array($drafts) ? ($drafts[$id] ?? null) : null;

        if (! is_array($context) || ! is_string($context['definition'] ?? null) || ! is_string($context['operation'] ?? null)) {
            return null;
        }

        return [
            'definition' => $context['definition'],
            'operation' => $context['operation'],
            'key' => $context['key'] ?? null,
        ];
    }

    /**
     * Report whether the draft folder already exists.
     *
     * An id that is not owned returns false and does not touch the disk.
     *
     * @param  string  $id  Draft id.
     */
    public function hasDirectory(string $id): bool
    {
        if (! $this->owns($id)) {
            return false;
        }

        return is_dir($this->directory($id));
    }

    /**
     * Read the current entries.
     *
     * @param  string  $id  Owned draft id.
     * @return list<array<string, mixed>> Entries, or an empty list when the folder is absent.
     */
    public function read(string $id): array
    {
        if (! $this->hasDirectory($id)) {
            return [];
        }

        $path = $this->directory($id).'/attachments.json';

        if (! is_file($path)) {
            return [];
        }

        $decoded = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);

        return $this->normalize(is_array($decoded) ? $decoded : []);
    }

    /**
     * Read the entries a download may serve, without creating the folder.
     *
     * When the folder exists, the JSON is the source. Before the first write, the permanent rows
     * are returned the same way the board lists them. An id that is not owned yields an empty list
     * and the disk is not touched.
     *
     * @param  string  $id  Draft id.
     * @return list<array<string, mixed>>
     */
    public function entries(string $id): array
    {
        if (! $this->owns($id)) {
            return [];
        }

        if ($this->hasDirectory($id)) {
            return $this->read($id);
        }

        return $this->seed($id);
    }

    /**
     * Create the folder if needed, seed it on the first write, then replace the entries.
     *
     * The lock covers only this JSON write. An empty result deletes the folder.
     *
     * @param  string  $id  Owned draft id. An id that is not owned throws InvalidArgumentException and does not touch the disk.
     * @param  Closure(list<array<string, mixed>>): list<array<string, mixed>>  $change  Receives the current entries and returns the next ones.
     * @return list<array<string, mixed>> The entries that were written. Empty when the folder was removed.
     */
    public function mutate(string $id, Closure $change): array
    {
        if (! $this->owns($id)) {
            throw new InvalidArgumentException('La bozza non è in sessione.');
        }

        $directory = $this->directory($id);

        if (! is_dir($directory) && ! mkdir($directory, 0775, true) && ! is_dir($directory)) {
            throw new RuntimeException('La cartella della bozza non si crea.');
        }

        $lock = fopen($directory.'/.lock', 'c');

        if ($lock === false) {
            throw new RuntimeException('Il lucchetto della bozza non si apre.');
        }

        $items = [];
        $empty = false;

        try {
            if (! flock($lock, LOCK_EX)) {
                throw new RuntimeException('Il lucchetto della bozza non si ottiene.');
            }

            $items = $this->readUnlocked($directory, $id);
            $items = $this->normalize($change($items));
            $empty = $items === [];

            if (! $empty) {
                $this->writeUnlocked($directory, $items);
            }
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }

        if ($empty) {
            $this->deleteDirectory($directory);

            return [];
        }

        return $items;
    }

    /**
     * Write one temporary file beside the JSON.
     *
     * @param  string  $id  Owned draft id.
     * @param  string  $name  File name without a directory.
     * @param  string  $bytes  Contents.
     */
    public function putBytes(string $id, string $name, string $bytes): void
    {
        if (! $this->owns($id) || ! $this->safeName($name)) {
            throw new InvalidArgumentException('Il file temporaneo non è ammesso.');
        }

        $directory = $this->directory($id);

        if (! is_dir($directory) && ! mkdir($directory, 0775, true) && ! is_dir($directory)) {
            throw new RuntimeException('La cartella della bozza non si crea.');
        }

        if (file_put_contents($directory.'/'.$name, $bytes) === false) {
            throw new RuntimeException('Il file temporaneo non si scrive.');
        }
    }

    /**
     * Delete one temporary file when it is present.
     *
     * @param  string  $id  Owned draft id.
     * @param  string|null  $name  File name, or null when there is nothing to delete.
     */
    public function deleteBytes(string $id, ?string $name): void
    {
        if (! $this->owns($id) || ! is_string($name) || ! $this->safeName($name)) {
            return;
        }

        $path = $this->directory($id).'/'.$name;

        if (is_file($path)) {
            unlink($path);
        }
    }

    /**
     * Read one temporary file.
     *
     * @param  string  $id  Owned draft id.
     * @param  string  $name  File name.
     * @return string The contents. Throws when the file is missing.
     */
    public function bytes(string $id, string $name): string
    {
        if (! $this->owns($id) || ! $this->safeName($name)) {
            throw new InvalidArgumentException('Il file temporaneo non è ammesso.');
        }

        $path = $this->directory($id).'/'.$name;
        $bytes = is_file($path) ? file_get_contents($path) : false;

        if ($bytes === false) {
            throw new RuntimeException('Il file temporaneo manca.');
        }

        return $bytes;
    }

    /**
     * Relative path of one temporary file on the local disk.
     *
     * The name is the entry's temp value. A path taken from the request is not accepted here.
     * The file contents are not read.
     *
     * @param  string  $id  Owned draft id.
     * @param  string|null  $name  Single path segment, or null when the entry has no temporary file.
     * @return string|null Null when the id is not owned, the name is unsafe, or the file is missing.
     */
    public function temporary(string $id, ?string $name): ?string
    {
        if ($name === null || ! $this->owns($id) || ! $this->safeName($name)) {
            return null;
        }

        $relative = 'draft/'.$id.'/'.$name;

        return Storage::disk('local')->exists($relative) ? $relative : null;
    }

    /**
     * Delete the draft folder after a committed promotion, or when a gesture emptied it.
     *
     * @param  string  $id  Owned draft id. An id that is not owned is ignored and not read.
     */
    public function forget(string $id): void
    {
        if (! $this->owns($id)) {
            return;
        }

        $directory = $this->directory($id);

        if (is_dir($directory)) {
            $this->deleteDirectory($directory);
        }
    }

    /**
     * Build the draft entries of the files already stored on a row.
     *
     * The local id is derived from the row id so the board and the first gesture use the same id.
     *
     * @param  Model  $model  Parent row.
     * @param  class-string<EntityAttachment>  $class  Slot class.
     * @return list<array<string, mixed>> Entries with source stored.
     */
    public function entriesFrom(Model $model, string $class): array
    {
        $attachment = new $class;
        $rows = AttachmentRecord::query()
            ->where('attachable_type', $model->getMorphClass())
            ->where('attachable_id', $model->getKey())
            ->where('type', $class)
            ->where('slot', $attachment->name())
            ->orderBy('position')
            ->orderBy('id')
            ->get();

        $items = [];

        foreach ($rows as $row) {
            if (! $row instanceof AttachmentRecord) {
                continue;
            }

            $items[] = $this->entryFromRecord($row);
        }

        return $items;
    }

    /**
     * Local id of a permanent row.
     *
     * The shape is a uuid so it can travel in the item route. The same row always gets the same id.
     *
     * @param  int|string  $storedId  Primary key of the attachment row.
     */
    public static function localId(int|string $storedId): string
    {
        $hash = md5('chikara-attachment-'.$storedId);

        return substr($hash, 0, 8).'-'.substr($hash, 8, 4).'-4'.substr($hash, 13, 3).'-8'.substr($hash, 17, 3).'-'.substr($hash, 20, 12);
    }

    /**
     * Absolute draft directory on the local disk.
     *
     * @param  string  $id  Uuid that already passed the identifier check.
     */
    public function directory(string $id): string
    {
        if (! $this->identifier($id)) {
            throw new InvalidArgumentException('La bozza non è un uuid.');
        }

        return Storage::disk('local')->path('draft/'.$id);
    }

    /**
     * Turn a permanent row into a draft entry.
     *
     * @param  AttachmentRecord  $row  Stored file.
     * @return array<string, mixed> Entry whose source is stored.
     */
    public function entryFromRecord(AttachmentRecord $row): array
    {
        $mime = (string) $row->mime;

        return [
            'id' => self::localId((string) $row->getKey()),
            'slot' => (string) $row->slot,
            'source' => 'stored',
            'stored_id' => $row->getKey(),
            'name' => (string) $row->original_name,
            'mime' => $mime,
            'size' => (int) $row->size,
            'position' => (int) $row->position,
            'temp' => null,
            'thumb' => null,
            'icon' => AttachmentIcon::forMime($mime),
            'meta' => is_array($row->meta) ? $row->meta : [],
            'removed' => false,
        ];
    }

    /**
     * Read the JSON, seeding it from the permanent rows the first time.
     *
     * @param  string  $directory  Draft directory.
     * @param  string  $id  Owned draft id.
     * @return list<array<string, mixed>>
     */
    private function readUnlocked(string $directory, string $id): array
    {
        $path = $directory.'/attachments.json';

        if (! is_file($path)) {
            return $this->seed($id);
        }

        try {
            $decoded = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
        } catch (Throwable $exception) {
            throw new RuntimeException('Il descrittore della bozza non si legge.', 0, $exception);
        }

        return $this->normalize(is_array($decoded) ? $decoded : []);
    }

    /**
     * Build the first JSON of an edit form from the permanent rows.
     *
     * @param  string  $id  Owned draft id.
     * @return list<array<string, mixed>> Empty on create, or when the parent key is missing.
     */
    private function seed(string $id): array
    {
        $context = $this->context($id);

        if ($context === null || $context['operation'] !== 'edit' || $context['key'] === null) {
            return [];
        }

        $definition = $context['definition'];

        if (! is_a($definition, EntityDefinition::class, true)) {
            return [];
        }

        $instance = app($definition);

        if (! $instance instanceof EntityDefinition) {
            return [];
        }

        $modelClass = $instance->getModel();
        $model = $modelClass::query()->find($context['key']);

        if (! $model instanceof Model) {
            return [];
        }

        $items = [];

        foreach ($instance->attachmentTypes() as $class) {
            array_push($items, ...$this->entriesFrom($model, $class));
        }

        return $items;
    }

    /**
     * Replace attachments.json by writing a temporary file and renaming it.
     *
     * @param  string  $directory  Draft directory.
     * @param  list<array<string, mixed>>  $items  Entries to store.
     */
    private function writeUnlocked(string $directory, array $items): void
    {
        $export = [];

        foreach ($items as $item) {
            $item['meta'] = (object) (is_array($item['meta'] ?? null) ? $item['meta'] : []);
            $export[] = $item;
        }

        $json = json_encode($export, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        $temporary = $directory.'/attachments.json.'.bin2hex(random_bytes(8));

        if (file_put_contents($temporary, $json) === false) {
            throw new RuntimeException('Il descrittore della bozza non si scrive.');
        }

        if (! rename($temporary, $directory.'/attachments.json')) {
            @unlink($temporary);

            throw new RuntimeException('Il descrittore della bozza non si sostituisce.');
        }
    }

    /**
     * Keep only well-formed entries and the keys the draft is allowed to store.
     *
     * @param  array<mixed>  $items  Decoded JSON, or the list returned by a gesture.
     * @return list<array<string, mixed>>
     */
    private function normalize(array $items): array
    {
        $normalized = [];

        foreach ($items as $item) {
            if (! is_array($item) || ! is_string($item['id'] ?? null) || ! is_string($item['slot'] ?? null)) {
                continue;
            }

            $meta = $item['meta'] ?? [];
            $entry = [];

            foreach (self::KEYS as $key) {
                $entry[$key] = $item[$key] ?? null;
            }

            $entry['source'] = ($item['source'] ?? null) === 'stored' ? 'stored' : 'draft';
            $entry['stored_id'] = $entry['source'] === 'stored' ? $item['stored_id'] ?? null : null;
            $entry['size'] = (int) ($item['size'] ?? 0);
            $entry['position'] = (int) ($item['position'] ?? 0);
            $entry['removed'] = (bool) ($item['removed'] ?? false);
            $entry['meta'] = is_array($meta) ? $meta : [];
            $entry['temp'] = is_string($item['temp'] ?? null) ? $item['temp'] : null;
            $entry['thumb'] = is_string($item['thumb'] ?? null) ? $item['thumb'] : null;
            $entry['icon'] = is_string($item['icon'] ?? null) ? $item['icon'] : null;
            $entry['name'] = is_string($item['name'] ?? null) ? $item['name'] : '';
            $entry['mime'] = is_string($item['mime'] ?? null) ? $item['mime'] : '';
            $normalized[] = $entry;
        }

        return $normalized;
    }

    /**
     * Remove a draft directory and everything inside it.
     *
     * @param  string  $directory  Absolute directory.
     */
    private function deleteDirectory(string $directory): void
    {
        if (! is_dir($directory)) {
            return;
        }

        $items = scandir($directory);

        if ($items === false) {
            return;
        }

        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }

            $path = $directory.'/'.$item;

            if (is_dir($path)) {
                $this->deleteDirectory($path);

                continue;
            }

            unlink($path);
        }

        rmdir($directory);
    }

    /**
     * Accept only a uuid, so a draft id cannot escape its directory.
     *
     * @param  string  $id  Candidate id.
     */
    private function identifier(string $id): bool
    {
        return preg_match('/^[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{12}$/', $id) === 1;
    }

    /**
     * Accept a single path segment.
     *
     * @param  string  $name  File name.
     */
    private function safeName(string $name): bool
    {
        return $name !== '' && $name !== '.' && $name !== '..' && basename($name) === $name && ! str_contains($name, '\\');
    }
}
