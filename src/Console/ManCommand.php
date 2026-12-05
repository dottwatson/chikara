<?php

namespace Chikara\Console;

use Chikara\Docs\Manual;
use Chikara\Docs\Topic;
use Illuminate\Console\Command;
use Illuminate\Support\Str;
use Symfony\Component\Console\Formatter\OutputFormatter;

use function Termwind\parse;
use function Termwind\renderUsing;

class ManCommand extends Command
{
    protected $signature = 'chikara:man';

    protected $description = 'Apre l\'indice del manuale di Chikara';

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
     * @param  list<Topic>  $topics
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

    private function fit(string $title, int $width): string
    {
        if (Str::length($title) <= $width) {
            return $title.str_repeat(' ', $width - Str::length($title));
        }

        return Str::limit($title, $width, '…');
    }

    /**
     * @param  list<string>  $terms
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
