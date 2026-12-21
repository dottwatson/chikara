<?php

namespace Chikara\Tests;

use Chikara\Docs\Caption;
use Chikara\Docs\Manual;
use Chikara\Docs\Topic;
use FilesystemIterator;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

class ManualTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        parent::setUp();

        $this->root = sys_get_temp_dir().'/chikara-manual-'.uniqid('', true);
        mkdir($this->root.'/tabella', 0777, true);
    }

    protected function tearDown(): void
    {
        $this->deleteTree($this->root);

        parent::tearDown();
    }

    public function test_chapters_follow_the_manual_and_skip_fenced_headings(): void
    {
        $this->writeManual();
        $topics = (new Manual($this->root))->topics();

        $this->assertSame([
            ['Manuale', 'manuale.md'],
            ['Confine', 'manuale.md'],
            ['Rotte', 'manuale.md'],
            ['Colonne', 'tabella/colonne.md'],
            ['Azioni', 'tabella/colonne.md'],
        ], array_map(
            fn (Topic $topic): array => [$topic->title, $topic->path],
            $topics,
        ));
        $this->assertStringNotContainsString('Confine', $topics[0]->body);
        $this->assertStringContainsString('### Dettaglio', $topics[2]->body);
        $this->assertStringContainsString('# non è un titolo', $topics[2]->body);
        $this->assertSame(
            "L'endpoint rows è una richiesta ajax.",
            (new Manual($this->root))->search('richiesta ajax')[0]->excerpt,
        );
    }

    public function test_search_ranks_a_title_and_keeps_a_specific_heading(): void
    {
        file_put_contents($this->root.'/manuale.md', <<<'MD'
# Manuale

## Nel corpo

ajax ajax ajax nel corpo.

## Ajax

Una volta.

### Dettaglio

Solo le rotte ajax restano JSON.
MD);

        $manual = new Manual($this->root);
        $ranked = $manual->search('ajax');

        $this->assertSame(['Ajax', 'Nel corpo', 'Dettaglio'], array_map(
            fn ($snippet) => $snippet->title,
            $ranked,
        ));
        $this->assertStringNotContainsString('Nel corpo', $ranked[0]->body);

        $specific = $manual->search('rotte ajax');

        $this->assertSame(['Dettaglio'], array_map(fn ($snippet) => $snippet->title, $specific));
        $this->assertSame('Solo le rotte ajax restano JSON.', $specific[0]->excerpt);
        $this->assertSame([], $manual->search('a'));
    }

    public function test_search_opens_the_parent_when_words_are_split_across_chapters(): void
    {
        file_put_contents($this->root.'/manuale.md', <<<'MD'
# Libro

alfa all'inizio

## Capitolo

beta alla fine
MD);

        $snippets = (new Manual($this->root))->search('alfa beta');

        $this->assertSame(['Libro'], array_map(fn ($snippet) => $snippet->title, $snippets));
        $this->assertStringContainsString('alfa all\'inizio', $snippets[0]->body);
        $this->assertStringContainsString('beta alla fine', $snippets[0]->body);
    }

    public function test_document_keeps_nested_captions_and_skips_fenced_headings(): void
    {
        $this->writeManual();
        $manual = new Manual($this->root);
        $documents = $manual->documents();
        $manuale = $manual->document('manuale.md');
        $colonne = $manual->document('tabella/colonne.md');

        $this->assertSame([
            ['manuale.md', 'Manuale'],
            ['tabella/colonne.md', 'Colonne'],
        ], array_map(
            fn (array $document): array => [$document['path'], $document['title']],
            $documents,
        ));
        $this->assertInstanceOf(Caption::class, $manuale);
        $this->assertSame('Manuale', $manuale->title);
        $this->assertSame(['Confine', 'Rotte'], array_map(
            fn (Caption $caption): string => $caption->title,
            $manuale->children,
        ));
        $this->assertSame(['Dettaglio'], array_map(
            fn (Caption $caption): string => $caption->title,
            $manuale->children[1]->children,
        ));
        $this->assertStringContainsString('Intro del manuale.', $manuale->body);
        $this->assertStringContainsString('## Confine', $manuale->body);
        $this->assertStringContainsString('### Dettaglio', $manuale->children[1]->body);
        $this->assertStringContainsString('# non è un titolo', $manuale->children[1]->body);
        $this->assertStringNotContainsString('## Rotte', $manuale->children[0]->body);
        $this->assertInstanceOf(Caption::class, $colonne);
        $this->assertSame(['Azioni'], array_map(
            fn (Caption $caption): string => $caption->title,
            $colonne->children,
        ));
        $this->assertNull($manual->document('../manuale.md'));
        $this->assertNull($manual->document('missing.md'));
    }

    public function test_package_reads_the_user_manual_directory(): void
    {
        $documents = Manual::package()->documents();
        $paths = array_map(
            fn (array $document): string => $document['path'],
            $documents,
        );

        $this->assertSame('README.md', $documents[0]['path']);
        $this->assertContains('16-commands.md', $paths);
        $this->assertNotContains('manuale.md', $paths);
        $this->assertNotContains('tabella/colonne.md', $paths);
    }

    public function test_excerpt_is_a_window_around_the_match(): void
    {
        $pad = str_repeat('parola ', 40);
        file_put_contents($this->root.'/manuale.md', "# Manuale\n\n{$pad}obiettivo nel mezzo {$pad}\n");

        $excerpt = (new Manual($this->root))->search('obiettivo')[0]->excerpt;

        $this->assertStringStartsWith('…', $excerpt);
        $this->assertStringEndsWith('…', $excerpt);
        $this->assertStringContainsString('obiettivo nel mezzo', $excerpt);
    }

    private function writeManual(): void
    {
        file_put_contents($this->root.'/manuale.md', <<<'MD'
# Manuale

Intro del manuale.

## Confine

Il pacchetto non registra rotte.

## Rotte

L'endpoint rows è una richiesta ajax.

```php
# non è un titolo
```

### Dettaglio

Solo le rotte ajax restano JSON.
MD);
        file_put_contents($this->root.'/tabella/colonne.md', <<<'MD'
# Colonne

Testo colonne.

## Azioni

Le azioni di riga.
MD);
    }

    private function deleteTree(string $directory): void
    {
        if (! is_dir($directory)) {
            return;
        }

        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST,
        );

        foreach ($iterator as $file) {
            if ($file->isDir()) {
                rmdir($file->getPathname());
            } else {
                unlink($file->getPathname());
            }
        }

        rmdir($directory);
    }
}
