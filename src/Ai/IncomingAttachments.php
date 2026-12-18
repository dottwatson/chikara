<?php

namespace Chikara\Ai;

use DateInterval;
use DateTimeInterface;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Laravel\Ai\Files\StoredImage;
use OpenSpout\Reader\CSV\Options as CsvOptions;
use OpenSpout\Reader\CSV\Reader as CsvReader;
use OpenSpout\Reader\XLSX\Reader as XlsxReader;
use RuntimeException;
use Throwable;

/**
 * Turns files sent with a chat message into something the assistant can read.
 *
 * Images are stored on the private assistant disk and passed as image attachments.
 * CSV and xlsx are read here and appended to the message as text. DeepSeek rejects
 * document attachments, so the spreadsheet never leaves this process as a file.
 */
class IncomingAttachments
{
    public const MAX_FILES = 4;

    public const MAX_IMAGE_BYTES = 4194304;

    public const MAX_SHEET_BYTES = 2097152;

    public const MAX_COLUMNS = 40;

    public const MAX_ROWS = 200;

    public const MAX_CELL = 200;

    private const MAX_TEXT = 50000;

    /**
     * @var array<string, list<string>>
     */
    private const IMAGE_MIMES = [
        'jpg' => ['image/jpeg'],
        'jpeg' => ['image/jpeg'],
        'png' => ['image/png'],
        'gif' => ['image/gif'],
        'webp' => ['image/webp'],
    ];

    /**
     * @var array<string, list<string>>
     */
    private const SHEET_MIMES = [
        'csv' => ['text/csv', 'text/plain', 'application/csv', 'text/x-csv'],
        'xlsx' => [
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'application/zip',
            'application/octet-stream',
        ],
    ];

    /**
     * Build the message text and the image attachments for one turn.
     *
     * A blank message becomes the translated "analyze the attachments" sentence.
     * An image is stored under the user's id. A later rejection deletes images
     * already stored for this turn.
     *
     * @param  object  $user  Authenticated user. Images are stored under this user's id.
     * @param  string  $message  The text the person typed. May be empty when files are present.
     * @param  list<UploadedFile>  $files  Uploads from attachments[]. At most MAX_FILES.
     * @return array{text: string, images: list<StoredImage>}
     */
    public static function prepare(object $user, string $message, array $files): array
    {
        $text = trim($message);

        if ($text === '') {
            $text = __('chikara::chikara.assistant.analyze');
        }

        $images = [];
        $tables = [];
        $stored = [];
        $truncated = false;

        try {
            foreach ($files as $file) {
                $kind = self::kind($file);

                if ($kind === 'image') {
                    $image = self::storeImage($user, $file);
                    $stored[] = $image->path;
                    $images[] = $image;

                    continue;
                }

                $tables[] = self::table($file, self::displayName($file), $truncated);
            }
        } catch (ValidationException $exception) {
            self::deleteStored($stored);

            throw $exception;
        }

        $blocks = [$text];

        foreach ($images as $image) {
            $blocks[] = 'Attached image: '.$image->name();
        }

        if ($tables !== []) {
            $blocks[] = implode("\n\n", $tables);
        }

        if ($truncated) {
            $blocks[] = __('chikara::chikara.assistant.table_truncated');
        }

        return [
            'text' => implode("\n\n", $blocks),
            'images' => $images,
        ];
    }

    /**
     * Decide whether the upload is an image or a spreadsheet.
     *
     * The extension and the MIME type sniffed from the contents must agree.
     * A spreadsheet larger than MAX_SHEET_BYTES is rejected before it is read.
     */
    private static function kind(UploadedFile $file): string
    {
        $extension = strtolower($file->getClientOriginalExtension());
        $mime = (string) $file->getMimeType();
        $size = $file->getSize() ?: 0;

        if (isset(self::SHEET_MIMES[$extension]) && $size > self::MAX_SHEET_BYTES) {
            throw ValidationException::withMessages([
                'attachments' => [__('chikara::chikara.assistant.attachment_large')],
            ]);
        }

        if (isset(self::IMAGE_MIMES[$extension]) && in_array($mime, self::IMAGE_MIMES[$extension], true)) {
            if ($size > self::MAX_IMAGE_BYTES) {
                throw ValidationException::withMessages([
                    'attachments' => [__('chikara::chikara.assistant.attachment_large')],
                ]);
            }

            return 'image';
        }

        if (isset(self::SHEET_MIMES[$extension]) && in_array($mime, self::SHEET_MIMES[$extension], true)) {
            return 'sheet';
        }

        throw ValidationException::withMessages([
            'attachments' => [__('chikara::chikara.assistant.attachment_type')],
        ]);
    }

    /**
     * Store one image and return the attachment the agent can replay later.
     */
    private static function storeImage(object $user, UploadedFile $file): StoredImage
    {
        $extension = strtolower($file->getClientOriginalExtension());
        $extension = $extension === 'jpeg' ? 'jpg' : $extension;
        $path = self::ownerKey($user).'/inbox/'.((string) str()->uuid()).'.'.$extension;
        $contents = $file->get();

        if ($contents === '' || ! Storage::disk(GeneratedFile::DISK)->put($path, $contents)) {
            throw ValidationException::withMessages([
                'attachments' => [__('chikara::chikara.assistant.attachment_unreadable')],
            ]);
        }

        $image = (new StoredImage($path, GeneratedFile::DISK))->as(self::displayName($file));
        $image->mime = (string) $file->getMimeType();

        return $image;
    }

    /**
     * Read a CSV or xlsx into a fenced text table.
     *
     * Rows stop at MAX_ROWS across every sheet. Columns stop at MAX_COLUMNS.
     * A semicolon-heavy CSV is read with a semicolon delimiter.
     */
    private static function table(UploadedFile $file, string $name, bool &$truncated): string
    {
        $path = $file->getRealPath() ?: $file->getPathname();
        $reader = strtolower($file->getClientOriginalExtension()) === 'csv'
            ? self::csvReader($path)
            : new XlsxReader;
        $opened = false;
        $blocks = [];
        $rowsLeft = self::MAX_ROWS;
        $used = 0;

        try {
            $reader->open($path);
            $opened = true;

            foreach ($reader->getSheetIterator() as $sheet) {
                if ($rowsLeft === 0) {
                    $truncated = true;
                    break;
                }

                $lines = [];
                $stop = false;

                foreach ($sheet->getRowIterator() as $row) {
                    if ($rowsLeft === 0) {
                        $truncated = true;
                        $stop = true;
                        break;
                    }

                    $cells = self::cells($row->toArray(), $truncated);

                    if (self::blank($cells)) {
                        continue;
                    }

                    $line = implode("\t", $cells);

                    if ($used + strlen($line) > self::MAX_TEXT) {
                        $truncated = true;
                        $stop = true;
                        break;
                    }

                    $lines[] = $line;
                    $used += strlen($line) + 1;
                    $rowsLeft--;
                }

                $heading = 'Attached spreadsheet: '.$name;
                $sheetName = trim($sheet->getName());

                if ($sheetName !== '') {
                    $heading .= "\nSheet: ".$sheetName;
                }

                $blocks[] = $lines === []
                    ? $heading."\n(no rows)"
                    : $heading."\n```\n".implode("\n", $lines)."\n```";

                if ($stop) {
                    break;
                }
            }
        } catch (ValidationException $exception) {
            throw $exception;
        } catch (Throwable) {
            throw ValidationException::withMessages([
                'attachments' => [__('chikara::chikara.assistant.attachment_unreadable')],
            ]);
        } finally {
            if ($opened) {
                $reader->close();
            }
        }

        return implode("\n\n", $blocks);
    }

    private static function csvReader(string $path): CsvReader
    {
        $sample = (string) file_get_contents($path, false, null, 0, 4096);
        $options = new CsvOptions;

        if (substr_count($sample, ';') > substr_count($sample, ',')) {
            $options->FIELD_DELIMITER = ';';
        }

        return new CsvReader($options);
    }

    /**
     * @param  list<mixed>  $values
     * @return list<string>
     */
    private static function cells(array $values, bool &$truncated): array
    {
        $values = array_values($values);

        if (count($values) > self::MAX_COLUMNS) {
            $values = array_slice($values, 0, self::MAX_COLUMNS);
            $truncated = true;
        }

        return array_map(function (mixed $value) use (&$truncated): string {
            $text = self::cellText($value);

            if (mb_strlen($text) > self::MAX_CELL) {
                $truncated = true;

                return mb_substr($text, 0, self::MAX_CELL);
            }

            return $text;
        }, $values);
    }

    private static function cellText(mixed $value): string
    {
        if ($value instanceof DateTimeInterface) {
            $text = $value->format('Y-m-d H:i:s');
        } elseif ($value instanceof DateInterval) {
            $text = $value->format('P%yY%mM%dD');
        } elseif (is_bool($value)) {
            $text = $value ? 'true' : 'false';
        } elseif ($value === null) {
            $text = '';
        } else {
            $text = (string) $value;
        }

        return str_replace(["\t", "\r", "\n", '`'], [' ', ' ', ' ', "'"], $text);
    }

    /**
     * @param  list<string>  $cells
     */
    private static function blank(array $cells): bool
    {
        foreach ($cells as $cell) {
            if ($cell !== '') {
                return false;
            }
        }

        return true;
    }

    private static function displayName(UploadedFile $file): string
    {
        $extension = strtolower($file->getClientOriginalExtension());
        $extension = $extension === 'jpeg' ? 'jpg' : $extension;
        $base = pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME);
        $base = preg_replace('/[^\p{L}\p{N}\-_ ]+/u', '', (string) $base) ?? '';
        $base = trim((string) (preg_replace('/\s+/u', ' ', $base) ?? ''));
        $base = mb_substr($base, 0, 80);

        if ($base === '') {
            $base = 'attachment';
        }

        return $base.'.'.$extension;
    }

    /**
     * @param  list<string>  $paths
     */
    private static function deleteStored(array $paths): void
    {
        if ($paths === []) {
            return;
        }

        Storage::disk(GeneratedFile::DISK)->delete($paths);
    }

    private static function ownerKey(object $user): string
    {
        $key = method_exists($user, 'getKey') ? $user->getKey() : data_get($user, 'id');
        $key = (string) $key;

        if ($key === '' || str_contains($key, '/') || str_contains($key, '\\') || str_contains($key, '..')) {
            throw new RuntimeException('The assistant cannot store a file for this user.');
        }

        return $key;
    }
}
