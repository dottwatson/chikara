<?php

namespace Chikara\Tests;

use Chikara\Docs\Manual;
use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

class ManCommandTest extends TestCase
{
    private ?string $docs = null;

    protected function tearDown(): void
    {
        if ($this->docs !== null) {
            $this->deleteTree($this->docs);
        }

        parent::tearDown();
    }

    public function test_a_chapter_number_prints_its_file_and_zero_exits(): void
    {
        $this->useFixture();

        $this->artisan('chikara:man')
            ->expectsOutputToContain('Chikara manual')
            ->expectsOutputToContain('docs/manuale.md')
            ->expectsOutputToContain('docs/tabella/colonne.md')
            ->expectsQuestion('Number (0 exits)', '2')
            ->expectsOutputToContain('Il pacchetto non registra rotte.')
            ->doesntExpectOutputToContain('## Confine')
            ->expectsQuestion('Enter for the index', '')
            ->expectsQuestion('Number (0 exits)', '5')
            ->expectsOutputToContain('Le azioni di riga.')
            ->expectsQuestion('Enter for the index', '')
            ->expectsQuestion('Number (0 exits)', '0')
            ->assertSuccessful();
    }

    public function test_search_shows_snippets_and_opens_the_chosen_section(): void
    {
        $this->useFixture();

        $this->artisan('chikara:man')
            ->expectsQuestion('Number (0 exits)', '6')
            ->expectsQuestion('Search (enter cancels)', 'rotte ajax')
            ->expectsOutputToContain('docs/manuale.md')
            ->expectsOutputToContain('Solo le rotte ajax restano JSON.')
            ->expectsQuestion('Result (0 cancels)', '1')
            ->expectsOutputToContain('# non è un titolo')
            ->doesntExpectOutputToContain('## Rotte')
            ->doesntExpectOutputToContain('```')
            ->expectsQuestion('Enter for the index', '')
            ->expectsQuestion('Number (0 exits)', '0')
            ->assertSuccessful();
    }

    public function test_an_unknown_number_asks_again(): void
    {
        $this->useFixture();

        $this->artisan('chikara:man')
            ->expectsQuestion('Number (0 exits)', '99')
            ->expectsOutputToContain('Choose an index number, or 0 to exit.')
            ->expectsQuestion('Number (0 exits)', '0')
            ->assertSuccessful();
    }

    public function test_a_blank_or_short_search_returns_to_the_index(): void
    {
        $this->useFixture();

        $this->artisan('chikara:man')
            ->expectsQuestion('Number (0 exits)', '6')
            ->expectsQuestion('Search (enter cancels)', '')
            ->expectsQuestion('Number (0 exits)', '6')
            ->expectsQuestion('Search (enter cancels)', 'a')
            ->expectsOutputToContain('Type at least two letters.')
            ->expectsQuestion('Number (0 exits)', '6')
            ->expectsQuestion('Search (enter cancels)', 'zzqq')
            ->expectsOutputToContain('No results for "zzqq".')
            ->expectsQuestion('Number (0 exits)', '0')
            ->assertSuccessful();
    }

    public function test_an_empty_docs_directory_fails(): void
    {
        $this->docs = sys_get_temp_dir().'/chikara-man-empty-'.uniqid('', true);
        mkdir($this->docs);
        $this->app->instance(Manual::class, new Manual($this->docs));

        $this->artisan('chikara:man')
            ->expectsOutputToContain('No files in docs.')
            ->assertFailed();
    }

    public function test_the_package_manual_is_listed(): void
    {
        $this->artisan('chikara:man')
            ->expectsOutputToContain('Confine')
            ->expectsOutputToContain('Search')
            ->expectsOutputToContain('docs/manuale.md')
            ->expectsOutputToContain('docs/tabella/colonne.md')
            ->expectsQuestion('Number (0 exits)', '0')
            ->assertSuccessful();
    }

    private function useFixture(): void
    {
        $this->docs = sys_get_temp_dir().'/chikara-man-'.uniqid('', true);
        mkdir($this->docs.'/tabella', 0777, true);
        file_put_contents($this->docs.'/manuale.md', <<<'MD'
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
        file_put_contents($this->docs.'/tabella/colonne.md', <<<'MD'
# Colonne

Testo colonne.

## Azioni

Le azioni di riga.
MD);
        $this->app->instance(Manual::class, new Manual($this->docs));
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
