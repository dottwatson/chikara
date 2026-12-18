<?php

namespace Chikara\Ai\Tools;

use Chikara\Ai\GeneratedFile;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

/**
 * Writes a CSV, Excel, or PDF table the signed-in user can download.
 *
 * The model sends columns and rows. It never sends a path or a binary file.
 */
class GenerateFile implements Tool
{
    public function __construct(private readonly object $user) {}

    /**
     * Tell the model when to call this tool.
     */
    public function description(): Stringable|string
    {
        return 'Create a downloadable CSV, Excel (xlsx), or PDF table for the user. '
            .'Use this whenever the user asks for a file, export, spreadsheet, or PDF. '
            .'Put the returned download URL in the reply exactly as given.';
    }

    /**
     * Store the table and return the download URL.
     */
    public function handle(Request $request): Stringable|string
    {
        $this->stringifyCells($request);

        $data = $request->validate([
            'filename' => ['required', 'string', 'max:120'],
            'format' => ['required', 'string', 'in:csv,xlsx,pdf'],
            'columns' => ['required', 'array', 'min:1', 'max:'.GeneratedFile::MAX_COLUMNS],
            'columns.*' => ['required', 'string', 'max:'.GeneratedFile::MAX_CELL],
            'rows' => ['present', 'array', 'max:'.GeneratedFile::MAX_ROWS],
            'rows.*' => ['array', 'max:'.GeneratedFile::MAX_COLUMNS],
            'rows.*.*' => ['nullable', 'string', 'max:'.GeneratedFile::MAX_CELL],
            'title' => ['nullable', 'string', 'max:200'],
        ]);

        $columns = array_values($data['columns']);
        $rows = [];
        foreach ($data['rows'] as $row) {
            $cells = [];
            foreach (array_values($row) as $cell) {
                $cells[] = is_string($cell) ? $cell : '';
            }
            $rows[] = $cells;
        }

        $file = GeneratedFile::store(
            $this->user,
            $data['filename'],
            $data['format'],
            $columns,
            $rows,
            is_string($data['title'] ?? null) ? $data['title'] : '',
        );

        $url = route('chikara.ai.files.download', ['file' => pathinfo($file->path, PATHINFO_FILENAME)]);
        $url .= (str_contains($url, '?') ? '&' : '?').http_build_query(['name' => $file->name]);

        return "Download URL: {$url}\nTell the user they can download the {$data['format']} file at that URL. Paste the URL unchanged.";
    }

    /**
     * Turn numeric cells into strings so a model can send numbers.
     */
    private function stringifyCells(Request $request): void
    {
        $rows = $request['rows'] ?? null;

        if (! is_array($rows)) {
            return;
        }

        foreach ($rows as $index => $row) {
            if (! is_array($row)) {
                continue;
            }

            foreach ($row as $cellIndex => $cell) {
                if (is_int($cell) || is_float($cell) || is_bool($cell)) {
                    $rows[$index][$cellIndex] = (string) $cell;
                }
            }
        }

        $request['rows'] = $rows;
    }

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'filename' => $schema->string()->description('Download name, such as orders.csv. The extension is corrected from the format.')->required(),
            'format' => $schema->string()->enum(['csv', 'xlsx', 'pdf'])->description('csv, xlsx for Excel, or pdf.')->required(),
            'columns' => $schema->array()->items($schema->string())->description('Column headings.')->required(),
            'rows' => $schema->array()->items($schema->array()->items($schema->string()))->description('Table rows. Each row is a list of cell strings, in column order.')->required(),
            'title' => $schema->string()->description('Optional heading shown on a PDF.'),
        ];
    }
}
