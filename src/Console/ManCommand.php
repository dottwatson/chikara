<?php

namespace Chikara\Console;

use Chikara\Docs\Caption;
use Chikara\Docs\Manual;
use Chikara\Docs\Snippet;
use Dottwatson\CliRenderMd\CliRenderMd;
use Illuminate\Console\Command;
use Illuminate\Support\Str;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Terminal;

/**
 * Artisan command chikara:man.
 *
 * Opens the manual file index and stays in a loop. A file number opens that file's caption tree.
 * Inside a file the user can open a nested caption, view the current caption with its nested
 * captions, move to the next or previous sibling, or go back. Viewing pages the rendered Markdown
 * like more when the output is a terminal. The last number searches. Zero exits from the index.
 * An empty search cancels. A search shorter than the manual minimum reports that at least two
 * letters are required. A result number opens that caption in its file.
 */
class ManCommand extends Command
{
    protected $signature = 'chikara:man';

    protected $description = 'Open the Chikara user manual index';

    /**
     * Show the file index until the user exits.
     *
     * @param  Manual  $manual  Manual whose files fill the index.
     * @return int Command::FAILURE when there are no files. Command::SUCCESS when the user enters 0.
     */
    public function handle(Manual $manual): int
    {
        $documents = $manual->documents();

        if ($documents === []) {
            $this->components->error('No files in user-manual.');

            return self::FAILURE;
        }

        while (true) {
            $this->writeIndex($documents);
            $answer = trim((string) $this->ask('Number (0 exits)'));

            if ($answer === '0') {
                return self::SUCCESS;
            }

            if ($answer === (string) (count($documents) + 1)) {
                $this->search($manual);

                continue;
            }

            if (preg_match('/^[1-9][0-9]*$/', $answer) !== 1 || ! isset($documents[(int) $answer - 1])) {
                $this->components->error('Choose an index number, or 0 to exit.');

                continue;
            }

            $path = $documents[(int) $answer - 1]['path'];
            $roots = $this->roots($manual);
            $rootIndex = $this->rootIndex($roots, $path);

            if ($rootIndex === null) {
                $this->components->error('Cannot open user-manual/'.$path.'.');

                continue;
            }

            $this->browse($roots, $rootIndex);
        }
    }

    /**
     * Print the numbered file list and the search entry in two columns.
     *
     * @param  list<array{path: string, title: string}>  $documents  Files in index order. The search entry is one past the last file.
     */
    private function writeIndex(array $documents): void
    {
        $numbers = strlen((string) (count($documents) + 1));
        $rows = [];

        foreach ($documents as $index => $document) {
            $rows[] = $this->indexCell(
                $index + 1,
                $numbers,
                $document['title'],
                'user-manual/'.$document['path'],
            );
        }

        $rows[] = $this->indexCell(count($documents) + 1, $numbers, 'Search', '');

        $this->newLine();
        $this->line('Chikara user manual');
        $this->newLine();
        $this->writeColumnRows($rows);
        $this->newLine();
        $this->writeFooter([
            ['0', 'Exit'],
        ]);
        $this->newLine();
    }

    /**
     * Build one index entry with a title line and a path line.
     *
     * @param  int  $number  Choice number.
     * @param  int  $numbers  Digit width used to align the numbers.
     * @param  string  $title  File title or Search.
     * @param  string  $path  Path printed under the title. Empty for Search.
     * @return list<array{plain: string, tagged: string}> Title line, and a path line when the path is not empty.
     */
    private function indexCell(int $number, int $numbers, string $title, string $path): array
    {
        $titleLine = $this->fit(sprintf('  %'.$numbers.'d  %s', $number, $title), $this->columnWidth());
        $lines = [
            [
                'plain' => $titleLine,
                'tagged' => OutputFormatter::escape($titleLine),
            ],
        ];

        if ($path === '') {
            return $lines;
        }

        $pathLine = $this->fit('     '.$path, $this->columnWidth());
        $lines[] = [
            'plain' => $pathLine,
            'tagged' => '     <fg=gray>'.OutputFormatter::escape(Str::substr($pathLine, 5)).'</>',
        ];

        return $lines;
    }

    /**
     * Load the caption tree of every listed file.
     *
     * @param  Manual  $manual  Manual that opens each file.
     * @return list<Caption> Document captions in index order. Unreadable files are skipped.
     */
    private function roots(Manual $manual): array
    {
        $roots = [];

        foreach ($manual->documents() as $document) {
            $caption = $manual->document($document['path']);

            if ($caption !== null) {
                $roots[] = $caption;
            }
        }

        return $roots;
    }

    /**
     * Find the index of a document caption by path.
     *
     * @param  list<Caption>  $roots  Document captions in index order.
     * @param  string  $path  Relative manual path.
     * @return int|null The index, or null when that file is not in the list.
     */
    private function rootIndex(array $roots, string $path): ?int
    {
        foreach ($roots as $index => $root) {
            if ($root->path === $path) {
                return $index;
            }
        }

        return null;
    }

    /**
     * Walk one caption among its siblings until the user goes back.
     *
     * A number opens that child caption. v views the current caption and its nested captions. n and
     * p move to the next or previous sibling. 0 returns to the parent caption, or to the file index
     * when the current caption is a file root.
     *
     * @param  list<Caption>  $siblings  Captions at this level, in document order.
     * @param  int  $index  Index of the caption to show first.
     */
    private function browse(array $siblings, int $index): void
    {
        while (true) {
            $caption = $siblings[$index];
            $this->writeCaption($caption);
            $answer = Str::lower(trim((string) $this->ask('Choice (number, v view, n next, p previous, 0 back)')));

            if ($answer === '0') {
                return;
            }

            if ($answer === 'v') {
                $this->show($caption->path, $caption->body);

                continue;
            }

            if ($answer === 'n') {
                if ($index === count($siblings) - 1) {
                    $this->components->error('No next caption.');

                    continue;
                }

                $index++;

                continue;
            }

            if ($answer === 'p') {
                if ($index === 0) {
                    $this->components->error('No previous caption.');

                    continue;
                }

                $index--;

                continue;
            }

            if (preg_match('/^[1-9][0-9]*$/', $answer) !== 1 || ! isset($caption->children[(int) $answer - 1])) {
                $this->components->error('Choose a caption number, v, n, p, or 0 to go back.');

                continue;
            }

            $this->browse($caption->children, (int) $answer - 1);
        }
    }

    /**
     * Print the current caption, its nested captions, and the available moves.
     *
     * @param  Caption  $caption  Caption whose children are numbered.
     */
    private function writeCaption(Caption $caption): void
    {
        $this->newLine();
        $this->line('<fg=gray>user-manual/'.OutputFormatter::escape($caption->path).'</>');
        $this->line(OutputFormatter::escape($caption->title));
        $this->newLine();

        if ($caption->children !== []) {
            $numbers = strlen((string) count($caption->children));
            $cells = [];

            foreach ($caption->children as $index => $child) {
                $plain = $this->fit(
                    sprintf('  %'.$numbers.'d  %s', $index + 1, $child->title),
                    $this->columnWidth(),
                );
                $cells[] = [
                    'plain' => $plain,
                    'tagged' => OutputFormatter::escape($plain),
                ];
            }

            $this->writeColumns($cells);
            $this->newLine();
        }

        $this->writeFooter([
            ['v', 'View this section'],
            ['n', 'Next'],
            ['p', 'Previous'],
            ['0', 'Back'],
        ]);
        $this->newLine();
    }

    /**
     * Ask for a query, print the hits, and optionally open one.
     *
     * @param  Manual  $manual  Manual that splits the query and searches.
     * @return void Returns immediately when the query is empty, too short, or has no hits.
     */
    private function search(Manual $manual): void
    {
        $query = trim((string) $this->ask('Search (enter cancels)'));

        if ($query === '') {
            return;
        }

        $terms = $manual->terms($query);

        if ($terms === []) {
            $this->components->error('Type at least two letters.');

            return;
        }

        $snippets = $manual->search($query);

        if ($snippets === []) {
            $this->components->warn('No results for "'.$query.'".');

            return;
        }

        $this->newLine();
        $this->writeSearchHits($snippets, $terms);
        $this->newLine();
        $this->writeFooter([
            ['0', 'Cancel'],
        ]);
        $this->newLine();

        while (true) {
            $answer = trim((string) $this->ask('Result (0 cancels)'));

            if ($answer === '0' || $answer === '') {
                return;
            }

            if (preg_match('/^[1-9][0-9]*$/', $answer) !== 1 || ! isset($snippets[(int) $answer - 1])) {
                $this->components->error('Choose a result number.');

                continue;
            }

            $snippet = $snippets[(int) $answer - 1];
            $this->openSnippet($manual, $snippet->path, $snippet->title, $snippet->body);

            return;
        }
    }

    /**
     * Open the caption that matches a search hit, or show the hit body when the caption is missing.
     *
     * @param  Manual  $manual  Manual that loads the file tree.
     * @param  string  $path  Relative manual path of the hit.
     * @param  string  $title  Heading of the hit.
     * @param  string  $body  Hit body used when the caption cannot be found.
     */
    private function openSnippet(Manual $manual, string $path, string $title, string $body): void
    {
        $roots = $this->roots($manual);

        foreach ($roots as $index => $root) {
            if ($root->path !== $path) {
                continue;
            }

            if ($root->title === $title) {
                $this->browse($roots, $index);

                return;
            }

            $found = $this->findCaption($root->children, $title);

            if ($found !== null) {
                $this->browse($found['siblings'], $found['index']);

                return;
            }
        }

        $this->show($path, $body);
    }

    /**
     * Find a caption title among nested captions.
     *
     * The first match in document order is kept. The returned siblings are the children of the
     * parent that holds the match.
     *
     * @param  list<Caption>  $captions  Captions to search, including their descendants.
     * @param  string  $title  Heading to find.
     * @return array{siblings: list<Caption>, index: int}|null The sibling list and index, or null when the title is absent.
     */
    private function findCaption(array $captions, string $title): ?array
    {
        foreach ($captions as $index => $caption) {
            if ($caption->title === $title) {
                return [
                    'siblings' => $captions,
                    'index' => $index,
                ];
            }

            $found = $this->findCaption($caption->children, $title);

            if ($found !== null) {
                return $found;
            }
        }

        return null;
    }

    /**
     * Render one caption body in the terminal.
     *
     * @param  string  $path  Caption path printed above the body.
     * @param  string  $body  Markdown body passed through CliRenderMd.
     */
    private function show(string $path, string $body): void
    {
        $this->newLine();
        $this->line('<fg=gray>user-manual/'.OutputFormatter::escape($path).'</>');
        $this->newLine();

        $rendered = (new CliRenderMd([
            'enabled' => $this->output->isDecorated(),
        ]))->parseText($body);

        $this->page($rendered);
        $this->newLine();
    }

    /**
     * Write rendered text, paging it when the output is a terminal.
     *
     * A non-terminal writes the whole text. On a terminal, each page is one screen minus the prompt.
     * Enter or space shows the next page. q stops paging and leaves the rest unread.
     *
     * @param  string  $rendered  Text already passed through CliRenderMd.
     */
    private function page(string $rendered): void
    {
        if (! $this->canPage()) {
            $this->output->write($rendered, false, OutputInterface::OUTPUT_RAW);

            return;
        }

        $lines = preg_split("/\n/", str_replace("\r\n", "\n", $rendered)) ?: [];

        if ($lines !== [] && end($lines) === '') {
            array_pop($lines);
        }

        $height = max(1, (new Terminal)->getHeight() - 1);
        $offset = 0;
        $total = count($lines);

        while ($offset < $total) {
            $chunk = array_slice($lines, $offset, $height);
            $this->output->write(implode("\n", $chunk)."\n", false, OutputInterface::OUTPUT_RAW);
            $offset += count($chunk);

            if ($offset >= $total) {
                break;
            }

            $answer = Str::lower(trim((string) $this->ask('--More--')));

            if ($answer === 'q') {
                return;
            }
        }
    }

    /**
     * Report whether viewing should page like more.
     *
     * @return bool True when input is interactive and standard output is a terminal.
     */
    private function canPage(): bool
    {
        if (! $this->input->isInteractive()) {
            return false;
        }

        $stream = defined('STDOUT') ? STDOUT : null;

        return is_resource($stream) && stream_isatty($stream);
    }

    /**
     * Print numbered cells in two columns, filling left to right.
     *
     * @param  list<array{plain: string, tagged: string}>  $cells  Cells in choice order.
     */
    private function writeColumns(array $cells): void
    {
        $rows = [];

        foreach ($cells as $cell) {
            $rows[] = [$cell];
        }

        $this->writeColumnRows($rows);
    }

    /**
     * Print multi-line entries in two columns, filling left to right.
     *
     * @param  list<list<array{plain: string, tagged: string}>>  $entries  Entries in choice order. Each entry is one or more lines.
     */
    private function writeColumnRows(array $entries): void
    {
        $width = $this->columnWidth();

        for ($index = 0; $index < count($entries); $index += 2) {
            $left = $entries[$index];
            $right = $entries[$index + 1] ?? [];
            $lines = max(count($left), count($right));

            for ($row = 0; $row < $lines; $row++) {
                $leftLine = $left[$row] ?? ['plain' => '', 'tagged' => ''];
                $line = $leftLine['tagged'].str_repeat(' ', max(0, $width - $this->visibleWidth($leftLine['tagged'])));

                if (isset($right[$row])) {
                    $line .= $right[$row]['tagged'];
                }

                $this->line(rtrim($line));
            }
        }
    }

    /**
     * Print search hits in two columns, with path and excerpt under each title.
     *
     * @param  list<Snippet>  $snippets  Hits in rank order.
     * @param  list<string>  $terms  Terms highlighted in the title and excerpt.
     */
    private function writeSearchHits(array $snippets, array $terms): void
    {
        $width = $this->columnWidth();
        $numbers = strlen((string) count($snippets));

        for ($index = 0; $index < count($snippets); $index += 2) {
            $left = $this->searchCell($snippets[$index], $index + 1, $numbers, $terms, $width);
            $right = isset($snippets[$index + 1])
                ? $this->searchCell($snippets[$index + 1], $index + 2, $numbers, $terms, $width)
                : null;

            $this->writeColumnRows($right === null ? [$left] : [$left, $right]);
            $this->newLine();
        }
    }

    /**
     * Build the three lines of one search hit, fitted to a column.
     *
     * @param  Snippet  $snippet  Hit to show.
     * @param  int  $number  Choice number.
     * @param  int  $numbers  Digit width used to align the numbers.
     * @param  list<string>  $terms  Terms highlighted in the title and excerpt.
     * @param  int  $width  Column width.
     * @return list<array{plain: string, tagged: string}> Title, path, and excerpt lines.
     */
    private function searchCell(Snippet $snippet, int $number, int $numbers, array $terms, int $width): array
    {
        $prefix = sprintf('  %'.$numbers.'d  ', $number);
        $title = $this->fit($prefix.$snippet->title, $width);
        $path = $this->fit('     user-manual/'.$snippet->path, $width);
        $excerpt = $this->fit('     '.$snippet->excerpt, $width);
        $titleText = Str::substr($title, Str::length($prefix));
        $pathText = Str::substr($path, 5);
        $excerptText = Str::substr($excerpt, 5);

        return [
            [
                'plain' => $title,
                'tagged' => $prefix.$this->highlight($titleText, $terms),
            ],
            [
                'plain' => $path,
                'tagged' => '     <fg=gray>'.OutputFormatter::escape($pathText).'</>',
            ],
            [
                'plain' => $excerpt,
                'tagged' => '     '.$this->highlight($excerptText, $terms),
            ],
        ];
    }

    /**
     * Print choice keys in two columns under a list.
     *
     * @param  list<array{0: string, 1: string}>  $choices  Key and label pairs, in footer order.
     */
    private function writeFooter(array $choices): void
    {
        $cells = [];

        foreach ($choices as $choice) {
            $plain = $this->fit(sprintf('  %s  %s', $choice[0], $choice[1]), $this->columnWidth());
            $cells[] = [
                'plain' => $plain,
                'tagged' => OutputFormatter::escape($plain),
            ];
        }

        $this->writeColumns($cells);
    }

    /**
     * Width of one column in a two-column list.
     *
     * @return int Half the terminal width, at least 20 characters.
     */
    private function columnWidth(): int
    {
        return max(20, intdiv((new Terminal)->getWidth(), 2));
    }

    /**
     * Count the visible characters of a console-tagged string.
     *
     * @param  string  $tagged  Text that may contain output formatter tags.
     * @return int Visible width after the tags are removed.
     */
    private function visibleWidth(string $tagged): int
    {
        $plain = preg_replace('/<[^>]+>/', '', $tagged) ?? $tagged;

        return Str::length($plain);
    }

    /**
     * Pad or shorten a title to a fixed width.
     *
     * @param  string  $title  Title text.
     * @param  int  $width  Column width. A longer title is limited with an ellipsis.
     * @return string The padded or shortened title.
     */
    private function fit(string $title, int $width): string
    {
        if (Str::length($title) <= $width) {
            return $title.str_repeat(' ', $width - Str::length($title));
        }

        return Str::limit($title, $width, '…');
    }

    /**
     * Wrap each search term in a yellow bold console tag.
     *
     * @param  string  $text  Title or excerpt.
     * @param  list<string>  $terms  Terms already accepted by the manual. They are matched case-insensitively.
     * @return string The escaped text, with each match wrapped. The plain escaped text when the split fails.
     */
    private function highlight(string $text, array $terms): string
    {
        $pattern = '/('.implode('|', array_map(
            fn (string $term): string => preg_quote($term, '/'),
            $terms,
        )).')/iu';
        $parts = preg_split($pattern, $text, -1, PREG_SPLIT_DELIM_CAPTURE);

        if ($parts === false) {
            return OutputFormatter::escape($text);
        }

        $highlighted = '';

        foreach ($parts as $index => $part) {
            if ($part === '') {
                continue;
            }

            $escaped = OutputFormatter::escape($part);
            $highlighted .= $index % 2 === 1
                ? '<fg=yellow;options=bold>'.$escaped.'</>'
                : $escaped;
        }

        return $highlighted;
    }
}
