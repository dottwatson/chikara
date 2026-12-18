<?php

namespace Chikara\Ai;

use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Support\Facades\Storage;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
use RuntimeException;

/**
 * A private CSV, Excel, or PDF file created for one panel user.
 *
 * The download name is cleaned. The path uses the user id and a new uuid, so the
 * requested name cannot point at another file.
 */
class GeneratedFile
{
    public const DISK = 'chikara-ai';

    public const MAX_COLUMNS = 40;

    public const MAX_ROWS = 2000;

    public const MAX_CELL = 1000;

    /**
     * @param  string  $path  Relative path on the private disk.
     * @param  string  $name  Download name, with the real extension.
     * @param  string  $mime  Content type.
     */
    public function __construct(
        public readonly string $path,
        public readonly string $name,
        public readonly string $mime,
    ) {}

    /**
     * Write a table and return the stored file.
     *
     * @param  object  $user  Authenticated user. The file is stored under this user's id.
     * @param  string  $filename  Requested download name.
     * @param  string  $format  csv, xlsx, or pdf.
     * @param  list<string>  $columns  Header cells.
     * @param  list<list<string>>  $rows  Body cells, one list per row.
     * @param  string  $title  Optional heading, used on the PDF.
     */
    public static function store(object $user, string $filename, string $format, array $columns, array $rows, string $title = ''): self
    {
        $format = strtolower($format);
        $owner = self::ownerKey($user);
        $id = (string) str()->uuid();
        $name = self::downloadName($filename, $format);
        $path = $owner.'/'.$id.'.'.$format;

        Storage::disk(self::DISK)->put($path, self::contents($format, $columns, $rows, $title));
        Storage::disk(self::DISK)->put($owner.'/'.$id.'.json', json_encode([
            'name' => $name,
            'mime' => self::mime($format),
        ], JSON_THROW_ON_ERROR));

        return new self($path, $name, self::mime($format));
    }

    /**
     * Load a file only when it belongs to this user.
     *
     * @param  object  $user  Authenticated user.
     * @param  string  $id  File uuid from the download URL.
     */
    public static function forUser(object $user, string $id): ?self
    {
        if (! str($id)->isUuid()) {
            return null;
        }

        $owner = self::ownerKey($user);
        $metaPath = $owner.'/'.$id.'.json';
        $disk = Storage::disk(self::DISK);

        if (! $disk->exists($metaPath)) {
            return null;
        }

        $meta = json_decode($disk->get($metaPath), true);
        if (! is_array($meta) || ! is_string($meta['name'] ?? null) || ! is_string($meta['mime'] ?? null)) {
            return null;
        }

        $extension = pathinfo($meta['name'], PATHINFO_EXTENSION);
        $path = $owner.'/'.$id.'.'.$extension;

        if (! in_array($extension, ['csv', 'xlsx', 'pdf'], true) || ! $disk->exists($path)) {
            return null;
        }

        return new self($path, $meta['name'], $meta['mime']);
    }

    /**
     * @param  list<string>  $columns
     * @param  list<list<string>>  $rows
     */
    private static function contents(string $format, array $columns, array $rows, string $title): string
    {
        return match ($format) {
            'csv' => self::csv($columns, $rows),
            'xlsx' => self::xlsx($columns, $rows),
            'pdf' => self::pdf($columns, $rows, $title),
            default => throw new RuntimeException('The file format must be csv, xlsx, or pdf.'),
        };
    }

    /**
     * @param  list<string>  $columns
     * @param  list<list<string>>  $rows
     */
    private static function csv(array $columns, array $rows): string
    {
        $handle = fopen('php://temp', 'r+');
        if ($handle === false) {
            throw new RuntimeException('The CSV file could not be created.');
        }

        fwrite($handle, "\xEF\xBB\xBF");
        fputcsv($handle, $columns, ',', '"', '\\', "\n");
        foreach ($rows as $row) {
            fputcsv($handle, $row, ',', '"', '\\', "\n");
        }
        rewind($handle);
        $contents = stream_get_contents($handle);
        fclose($handle);

        if ($contents === false) {
            throw new RuntimeException('The CSV file could not be created.');
        }

        return $contents;
    }

    /**
     * @param  list<string>  $columns
     * @param  list<list<string>>  $rows
     */
    private static function xlsx(array $columns, array $rows): string
    {
        $temporary = tempnam(sys_get_temp_dir(), 'chikara-xlsx-');
        if ($temporary === false) {
            throw new RuntimeException('The Excel file could not be created.');
        }

        $writer = new Writer;
        $writer->openToFile($temporary);
        $writer->addRow(Row::fromValues($columns));
        foreach ($rows as $row) {
            $writer->addRow(Row::fromValues($row));
        }
        $writer->close();

        $contents = file_get_contents($temporary);
        unlink($temporary);

        if ($contents === false) {
            throw new RuntimeException('The Excel file could not be created.');
        }

        return $contents;
    }

    /**
     * @param  list<string>  $columns
     * @param  list<list<string>>  $rows
     */
    private static function pdf(array $columns, array $rows, string $title): string
    {
        $heading = $title !== '' ? '<h1>'.self::escape($title).'</h1>' : '';
        $head = '';
        foreach ($columns as $column) {
            $head .= '<th>'.self::escape($column).'</th>';
        }

        $body = '';
        foreach ($rows as $row) {
            $body .= '<tr>';
            foreach ($columns as $index => $column) {
                $body .= '<td>'.self::escape($row[$index] ?? '').'</td>';
            }
            $body .= '</tr>';
        }

        $html = '<!DOCTYPE html><html><head><meta charset="utf-8"><style>'
            .'body{font-family:DejaVu Sans,sans-serif;font-size:11px;}'
            .'table{width:100%;border-collapse:collapse;}'
            .'th,td{border:1px solid #cccccc;padding:4px;text-align:left;vertical-align:top;}'
            .'</style></head><body>'.$heading.'<table><thead><tr>'.$head.'</tr></thead><tbody>'.$body.'</tbody></table></body></html>';

        $options = new Options;
        $options->setDefaultFont('DejaVu Sans');
        $document = new Dompdf($options);
        $document->loadHtml($html);
        $document->render();

        return $document->output();
    }

    private static function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    private static function mime(string $format): string
    {
        return match ($format) {
            'csv' => 'text/csv',
            'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'pdf' => 'application/pdf',
            default => 'application/octet-stream',
        };
    }

    private static function downloadName(string $filename, string $format): string
    {
        $base = pathinfo($filename, PATHINFO_FILENAME);
        $base = preg_replace('/[^\p{L}\p{N}\-_ ]+/u', '', $base) ?? '';
        $base = trim(preg_replace('/\s+/u', ' ', $base) ?? '');
        $base = mb_substr($base, 0, 80);

        if ($base === '') {
            $base = 'export';
        }

        return $base.'.'.$format;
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
