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
            ->expectsOutputToContain('Manuale di Chikara')
            ->expectsOutputToContain('docs/manuale.md')
            ->expectsOutputToContain('docs/tabella/colonne.md')
            ->expectsQuestion('Numero (0 esce)', '2')
            ->expectsOutputToContain('Il pacchetto non registra rotte.')
            ->doesntExpectOutputToContain('## Confine')
            ->expectsQuestion('Invio per l\'indice', '')
            ->expectsQuestion('Numero (0 esce)', '5')
            ->expectsOutputToContain('Le azioni di riga.')
            ->expectsQuestion('Invio per l\'indice', '')
            ->expectsQuestion('Numero (0 esce)', '0')
            ->assertSuccessful();
    }

    public function test_search_shows_snippets_and_opens_the_chosen_section(): void
    {
        $this->useFixture();

        $this->artisan('chikara:man')
            ->expectsQuestion('Numero (0 esce)', '6')
            ->expectsQuestion('Cerca (invio annulla)', 'rotte ajax')
            ->expectsOutputToContain('docs/manuale.md')
            ->expectsOutputToContain('Solo le rotte ajax restano JSON.')
            ->expectsQuestion('Risultato (0 annulla)', '1')
            ->expectsOutputToContain('# non è un titolo')
            ->doesntExpectOutputToContain('## Rotte')
            ->doesntExpectOutputToContain('```')
            ->expectsQuestion('Invio per l\'indice', '')
            ->expectsQuestion('Numero (0 esce)', '0')
            ->assertSuccessful();
    }

    public function test_an_unknown_number_asks_again(): void
    {
        $this->useFixture();

        $this->artisan('chikara:man')
            ->expectsQuestion('Numero (0 esce)', '99')
            ->expectsOutputToContain('Scegli un numero dell\'indice, oppure 0 per uscire.')
            ->expectsQuestion('Numero (0 esce)', '0')
            ->assertSuccessful();
    }

    public function test_a_blank_or_short_search_returns_to_the_index(): void
    {
        $this->useFixture();

        $this->artisan('chikara:man')
            ->expectsQuestion('Numero (0 esce)', '6')
            ->expectsQuestion('Cerca (invio annulla)', '')
            ->expectsQuestion('Numero (0 esce)', '6')
            ->expectsQuestion('Cerca (invio annulla)', 'a')
            ->expectsOutputToContain('Scrivi almeno due lettere.')
            ->expectsQuestion('Numero (0 esce)', '6')
            ->expectsQuestion('Cerca (invio annulla)', 'zzqq')
            ->expectsOutputToContain('Nessun risultato per «zzqq».')
            ->expectsQuestion('Numero (0 esce)', '0')
            ->assertSuccessful();
    }

    public function test_an_empty_docs_directory_fails(): void
    {
        $this->docs = sys_get_temp_dir().'/chikara-man-empty-'.uniqid('', true);
        mkdir($this->docs);
        $this->app->instance(Manual::class, new Manual($this->docs));

        $this->artisan('chikara:man')
            ->expectsOutputToContain('Nessun file in docs.')
            ->assertFailed();
    }

    public function test_the_package_manual_is_listed(): void
    {
        $this->artisan('chikara:man')
            ->expectsOutputToContain('Confine')
            ->expectsOutputToContain('Cerca')
            ->expectsOutputToContain('docs/manuale.md')
            ->expectsOutputToContain('docs/tabella/colonne.md')
            ->expectsQuestion('Numero (0 esce)', '0')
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
