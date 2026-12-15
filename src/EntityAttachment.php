<?php

namespace Chikara;

use Chikara\Attachments\AttachmentOutcome;
use Chikara\Attachments\AttachmentRecord;
use Chikara\Attachments\AttachmentScheme;
use InvalidArgumentException;

/**
 * One attachment slot declared by an entity.
 *
 * The class is the contract. The permanent row is AttachmentRecord, and its type column stores
 * this class name. A concrete slot lives in the application. assertDeclared() checks view, mime,
 * and the metadata scheme. The definition checks that entity() is its model.
 */
abstract class EntityAttachment
{
    /**
     * Eloquent model this slot hangs from.
     *
     * @return class-string
     */
    abstract public function entity(): string;

    /**
     * Slot name stored on the row and in the draft.
     */
    abstract public function name(): string;

    /**
     * Mime types the endpoint accepts before process().
     *
     * @return list<string> A non-empty list. An empty list is rejected by assertDeclared().
     */
    abstract public function mime(): array;

    /**
     * Board layout.
     *
     * @return string gallery or grid. The default is grid. Any other value is rejected by assertDeclared().
     */
    public function view(): string
    {
        return 'grid';
    }

    /**
     * Let the operator switch between gallery and grid in the browser.
     *
     * The choice is not stored on the server.
     */
    public function switchable(): bool
    {
        return false;
    }

    /**
     * Gallery cards on one row.
     *
     * Grid ignores this number. assertDeclared() rejects an integer below 1. The default is 4.
     */
    public function columns(): int
    {
        return 4;
    }

    /**
     * Maximum number of files that are not marked removed.
     *
     * @return int|null Null means no ceiling.
     */
    public function max(): ?int
    {
        return null;
    }

    /**
     * Maximum size of one file, in bytes.
     *
     * This is not max(), which counts files. Null means no ceiling. An integer below 1 is rejected
     * by assertDeclared().
     */
    public function maxBytes(): ?int
    {
        return null;
    }

    /**
     * Piece size in bytes, or null to use chikara.attachments.chunk.
     *
     * An integer from the class replaces the config. An integer below 1 is rejected by assertDeclared().
     * chunk() is the piece the board and the endpoint actually use.
     */
    public function chunkBytes(): ?int
    {
        return null;
    }

    /**
     * Piece size in bytes after the config and the PHP upload limits.
     *
     * A configured piece that is already under both limits is kept. A larger piece is reduced so the
     * multipart body stays under the limit.
     */
    public function chunk(): int
    {
        $chosen = $this->chunkBytes() ?? $this->configuredChunk();

        return $this->fitChunk($chosen);
    }

    /**
     * Disk that receives the permanent file.
     *
     * @return string chikara.attachments.disk, or public when that value is missing or empty.
     */
    public function disk(): string
    {
        $disk = config('chikara.attachments.disk');

        return is_string($disk) && $disk !== '' ? $disk : 'public';
    }

    /**
     * Allow the operator to reorder the files on this page.
     */
    public function sortable(): bool
    {
        return true;
    }

    /**
     * Allow the operator to remove a file on this page.
     */
    public function deletable(): bool
    {
        return true;
    }

    /**
     * Allow the operator to add a file on this page.
     */
    public function uploadable(): bool
    {
        return true;
    }

    /**
     * Allow the operator to edit the metadata on this page.
     */
    public function editable(): bool
    {
        return true;
    }

    /**
     * Declare the extra metadata. The default declares nothing.
     *
     * @param  AttachmentScheme  $scheme  Empty scheme the subclass fills.
     */
    public function scheme(AttachmentScheme $scheme): void {}

    /**
     * Blade view of one file, both as a gallery card and as a grid row.
     */
    public function itemView(): string
    {
        return 'chikara::attachments.item';
    }

    /**
     * Validate the assembled file and choose whether it is kept.
     *
     * Mime and the ceilings are checked by the endpoint before this runs. The default keeps the
     * file already stored at the path. A rejection stores nothing and adds no draft entry. A slot
     * that transforms the file rewrites that path. The package does not read it.
     *
     * @param  string  $path  Absolute path of the assembled temporary file.
     */
    public function process(string $path): AttachmentOutcome
    {
        return AttachmentOutcome::keep();
    }

    /**
     * Run after a new row has been promoted. The default does nothing.
     *
     * @param  AttachmentRecord  $row  The new permanent row. Existing rows are not passed here.
     */
    public function stored(AttachmentRecord $row): void {}

    /**
     * Run before a permanent row is deleted. The default does nothing.
     *
     * The package still deletes the file at path.
     *
     * @param  AttachmentRecord  $row  Row that is about to be deleted.
     */
    public function deleting(AttachmentRecord $row): void {}

    /**
     * Reject a slot whose view, columns, mime, name, byte ceiling, chunk, or metadata scheme is not allowed.
     *
     * Called when a definition resolves the class.
     */
    public function assertDeclared(): void
    {
        $view = $this->view();

        if (! in_array($view, ['gallery', 'grid'], true)) {
            throw new InvalidArgumentException("La vista [{$view}] non è gallery o grid.");
        }

        $columns = $this->columns();

        if ($columns < 1) {
            throw new InvalidArgumentException("Il numero di colonne [{$columns}] è minore di 1.");
        }

        $name = $this->name();

        if ($name === '') {
            throw new InvalidArgumentException('Il nome dello slot è vuoto.');
        }

        $mime = $this->mime();

        if ($mime === []) {
            throw new InvalidArgumentException('L\'elenco dei mime è vuoto.');
        }

        foreach ($mime as $type) {
            if (! is_string($type) || $type === '') {
                throw new InvalidArgumentException('Un mime non è una stringa.');
            }
        }

        $maxBytes = $this->maxBytes();

        if ($maxBytes !== null && $maxBytes < 1) {
            throw new InvalidArgumentException("Il tetto in byte [{$maxBytes}] è minore di 1.");
        }

        $chunk = $this->chunkBytes();

        if ($chunk !== null && $chunk < 1) {
            throw new InvalidArgumentException("Il pezzo [{$chunk}] è minore di 1.");
        }

        $this->describedScheme();
    }

    /**
     * Configured piece size, or 1 MiB when the config is missing or not a positive integer.
     */
    private function configuredChunk(): int
    {
        $configured = config('chikara.attachments.chunk');

        if (is_int($configured) && $configured >= 1) {
            return $configured;
        }

        if (is_string($configured) && preg_match('/^[0-9]+$/', $configured) === 1) {
            $value = (int) $configured;

            if ($value >= 1) {
                return $value;
            }
        }

        return 1048576;
    }

    /**
     * Keep a piece that is already under the PHP limits, otherwise stay just under them.
     */
    private function fitChunk(int $bytes): int
    {
        if ($bytes < 1) {
            $bytes = 1048576;
        }

        $limits = [];

        foreach (['upload_max_filesize', 'post_max_size'] as $key) {
            $limit = self::iniBytes($key);

            if ($limit !== null && $limit >= 1) {
                $limits[] = $limit;
            }
        }

        if ($limits === []) {
            return $bytes;
        }

        $ceiling = min($limits);

        if ($bytes < $ceiling) {
            return $bytes;
        }

        $reduced = $ceiling - 1024;

        if ($reduced < 1) {
            return max(1, $ceiling - 1);
        }

        return $reduced;
    }

    /**
     * Parse a PHP size directive.
     *
     * @return int|null Null when the directive is empty, negative, or post_max_size is unlimited.
     */
    private static function iniBytes(string $key): ?int
    {
        $raw = ini_get($key);

        if (! is_string($raw)) {
            return null;
        }

        $raw = trim($raw);

        if ($raw === '' || $raw === '-1' || ($key === 'post_max_size' && $raw === '0')) {
            return null;
        }

        if (preg_match('/^([0-9]+)\s*([KMG])?$/i', $raw, $matches) !== 1) {
            return null;
        }

        $value = (int) $matches[1];
        $unit = strtoupper($matches[2] ?? '');
        $multiplier = match ($unit) {
            'G' => 1024 * 1024 * 1024,
            'M' => 1024 * 1024,
            'K' => 1024,
            default => 1,
        };

        return $value * $multiplier;
    }

    /**
     * Build the metadata scheme and finish it.
     *
     * @return AttachmentScheme The finished scheme. An invalid field throws InvalidArgumentException.
     */
    public function describedScheme(): AttachmentScheme
    {
        $scheme = new AttachmentScheme;
        $this->scheme($scheme);
        $scheme->finish();

        return $scheme;
    }
}
