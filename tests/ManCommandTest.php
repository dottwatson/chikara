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

    public function test_a_file_number_opens_its_caption_tree_without_printing_the_body(): void
    {
        $this->useFixture();

        $this->artisan('chikara:man')
            ->expectsOutputToContain('Chikara user manual')
            ->expectsOutputToContain('user-manual/manuale.md')
            ->expectsOutputToContain('user-manual/tabella/colonne.md')
            ->expectsQuestion('Number (0 exits)', '1')
            ->expectsOutputToContain('Confine')
            ->expectsOutputToContain('Rotte')
            ->doesntExpectOutputToContain('Il pacchetto non registra rotte.')
            ->expectsQuestion('Choice (number, v view, n next, p previous, 0 back)', '1')
            ->expectsOutputToContain('View this section')
            ->expectsOutputToContain('Next')
            ->expectsOutputToContain('Previous')
            ->expectsOutputToContain('Back')
            ->doesntExpectOutputToContain('Il pacchetto non registra rotte.')
            ->expectsQuestion('Choice (number, v view, n next, p previous, 0 back)', '0')
            ->expectsQuestion('Choice (number, v view, n next, p previous, 0 back)', '0')
            ->expectsQuestion('Number (0 exits)', '0')
            ->assertSuccessful();
    }

    public function test_view_prints_the_caption_and_its_nested_captions(): void
    {
        $this->useFixture();

        $this->artisan('chikara:man')
            ->expectsQuestion('Number (0 exits)', '1')
            ->expectsQuestion('Choice (number, v view, n next, p previous, 0 back)', '2')
            ->expectsOutputToContain('Dettaglio')
            ->expectsQuestion('Choice (number, v view, n next, p previous, 0 back)', 'v')
            ->expectsOutputToContain('Solo le rotte ajax restano JSON.')
            ->expectsOutputToContain('# non è un titolo')
            ->doesntExpectOutputToContain('## Rotte')
            ->doesntExpectOutputToContain('```')
            ->expectsQuestion('Choice (number, v view, n next, p previous, 0 back)', '0')
            ->expectsQuestion('Choice (number, v view, n next, p previous, 0 back)', '0')
            ->expectsQuestion('Number (0 exits)', '0')
            ->assertSuccessful();
    }

    public function test_next_and_previous_move_between_sibling_captions(): void
    {
        $this->useFixture();

        $this->artisan('chikara:man')
            ->expectsQuestion('Number (0 exits)', '1')
            ->expectsQuestion('Choice (number, v view, n next, p previous, 0 back)', '1')
            ->expectsOutputToContain('Confine')
            ->expectsQuestion('Choice (number, v view, n next, p previous, 0 back)', 'n')
            ->expectsOutputToContain('Rotte')
            ->expectsQuestion('Choice (number, v view, n next, p previous, 0 back)', 'p')
            ->expectsOutputToContain('Confine')
            ->expectsQuestion('Choice (number, v view, n next, p previous, 0 back)', '0')
            ->expectsQuestion('Choice (number, v view, n next, p previous, 0 back)', '0')
            ->expectsQuestion('Number (0 exits)', '0')
            ->assertSuccessful();
    }

    public function test_search_shows_snippets_and_opens_the_chosen_caption(): void
    {
        $this->useFixture();

        $this->artisan('chikara:man')
            ->expectsQuestion('Number (0 exits)', '3')
            ->expectsQuestion('Search (enter cancels)', 'rotte ajax')
            ->expectsOutputToContain('user-manual/manuale.md')
            ->expectsOutputToContain('Solo le rotte ajax restano JSON.')
            ->expectsQuestion('Result (0 cancels)', '1')
            ->expectsOutputToContain('Dettaglio')
            ->expectsQuestion('Choice (number, v view, n next, p previous, 0 back)', 'v')
            ->expectsOutputToContain('# non è un titolo')
            ->doesntExpectOutputToContain('## Rotte')
            ->doesntExpectOutputToContain('```')
            ->expectsQuestion('Choice (number, v view, n next, p previous, 0 back)', '0')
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
            ->expectsQuestion('Number (0 exits)', '3')
            ->expectsQuestion('Search (enter cancels)', '')
            ->expectsQuestion('Number (0 exits)', '3')
            ->expectsQuestion('Search (enter cancels)', 'a')
            ->expectsOutputToContain('Type at least two letters.')
            ->expectsQuestion('Number (0 exits)', '3')
            ->expectsQuestion('Search (enter cancels)', 'zzqq')
            ->expectsOutputToContain('No results for "zzqq".')
            ->expectsQuestion('Number (0 exits)', '0')
            ->assertSuccessful();
    }

    public function test_an_empty_manual_directory_fails(): void
    {
        $this->docs = sys_get_temp_dir().'/chikara-man-empty-'.uniqid('', true);
        mkdir($this->docs);
        $this->app->instance(Manual::class, new Manual($this->docs));

        $this->artisan('chikara:man')
            ->expectsOutputToContain('No files in user-manual.')
            ->assertFailed();
    }

    public function test_the_package_manual_lists_files(): void
    {
        $this->artisan('chikara:man')
            ->expectsOutputToContain('Chikara user manual')
            ->expectsOutputToContain('Chikara documentation')
            ->expectsOutputToContain('Artisan command reference')
            ->expectsOutputToContain('Search')
            ->expectsOutputToContain('Exit')
            ->expectsOutputToContain('user-manual/index.md')
            ->expectsOutputToContain('user-manual/commands.md')
            ->doesntExpectOutputToContain('docs/manuale.md')
            ->doesntExpectOutputToContain('Confine')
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
