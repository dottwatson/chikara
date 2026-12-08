<?php

namespace Chikara\Console;

use Chikara\Docs\Manual;
use Chikara\Docs\Topic;
use Illuminate\Console\Command;
use Illuminate\Support\Str;
use Symfony\Component\Console\Formatter\OutputFormatter;

use function Termwind\parse;
use function Termwind\renderUsing;

/**
 * Artisan command chikara:man.
 *
 * Opens the manual index and stays in a loop. A topic number shows that topic through Termwind.
 * The last number searches. Zero exits. An empty search cancels. A search shorter than the manual
 * minimum reports that at least two letters are required. A result number shows that topic and
 * returns to the index prompt.
 */
class ManCommand extends Command
{
    protected $signature = 'chikara:man';

    protected $description = 'Apre l\'indice del manuale di Chikara';

    /**
     * Show the index until the user exits.
     *
     * @param  Manual  $manual  Manual whose topics fill the index.
     * @return int Command::FAILURE when there are no topics. Command::SUCCESS when the user enters 0.
     */
    public function handle(Manual $manual): int
    {
        $topics = $manual->topics();

        if ($topics === []) {
            $this->components->error('Nessun file in docs.');

            return self::FAILURE;
        }

        while (true) {
            $this->writeIndex($topics);
            $answer = trim((string) $this->ask('Numero (0 esce)'));

            if ($answer === '0') {
                return self::SUCCESS;
            }

            if ($answer === (string) (count($topics) + 1)) {
                $this->search($manual);

                continue;
            }

            if (preg_match('/^[1-9][0-9]*$/', $answer) !== 1 || ! isset($topics[(int) $answer - 1])) {
                $this->components->error('Scegli un numero dell\'indice, oppure 0 per uscire.');

                continue;
            }

            $topic = $topics[(int) $answer - 1];
            $this->show($topic->path, $topic->body);
            $this->ask('Invio per l\'indice');
        }
    }

    /**
     * Print the numbered topic list and the search entry.
     *
     * @param  list<Topic>  $topics  Topics in index order. The search entry is one past the last topic.
     */
    private function writeIndex(array $topics): void
    {
        $numbers = strlen((string) (count($topics) + 1));
        $titleWidth = min(52, max(array_map(
            fn (Topic $topic): int => Str::length($topic->title),
            $topics,
        )));

        $this->newLine();
        $this->line('Manuale di Chikara');
        $this->newLine();

        foreach ($topics as $index => $topic) {
            $this->line(sprintf(
                '  %'.$numbers.'d  %s  <fg=gray>%s</>',
                $index + 1,
                OutputFormatter::escape($this->fit($topic->title, $titleWidth)),
                'docs/'.$topic->path,
            ));
        }

        $this->newLine();
        $this->line(sprintf('  %'.$numbers.'d  Cerca', count($topics) + 1));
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
        $query = trim((string) $this->ask('Cerca (invio annulla)'));

        if ($query === '') {
            return;
        }

        $terms = $manual->terms($query);

        if ($terms === []) {
            $this->components->error('Scrivi almeno due lettere.');

            return;
        }

        $snippets = $manual->search($query);

        if ($snippets === []) {
            $this->components->warn('Nessun risultato per «'.$query.'».');

            return;
        }

        $this->newLine();

        foreach ($snippets as $index => $snippet) {
            $this->line(sprintf('  %d  %s', $index + 1, $this->highlight($snippet->title, $terms)));
            $this->line('     <fg=gray>docs/'.$snippet->path.'</>');
            $this->line('     '.$this->highlight($snippet->excerpt, $terms));
            $this->newLine();
        }

        while (true) {
            $answer = trim((string) $this->ask('Risultato (0 annulla)'));

            if ($answer === '0' || $answer === '') {
                return;
            }

            if (preg_match('/^[1-9][0-9]*$/', $answer) !== 1 || ! isset($snippets[(int) $answer - 1])) {
                $this->components->error('Scegli un numero dei risultati.');

                continue;
            }

            $snippet = $snippets[(int) $answer - 1];
            $this->show($snippet->path, $snippet->body);
            $this->ask('Invio per l\'indice');

            return;
        }
    }

    /**
     * Render one topic body in the terminal.
     *
     * @param  string  $path  Topic path printed above the body.
     * @param  string  $body  Markdown body passed through TerminalMarkdown and Termwind.
     */
    private function show(string $path, string $body): void
    {
        $this->newLine();
        $this->line('<fg=gray>docs/'.OutputFormatter::escape($path).'</>');
        $this->newLine();

        renderUsing($this->output);

        foreach (preg_split("/\R/u", parse((new TerminalMarkdown)->html($body))) ?: [] as $line) {
            $this->line($line);
        }

        $this->newLine();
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
