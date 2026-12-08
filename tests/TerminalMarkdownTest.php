<?php

namespace Chikara\Tests;

use Chikara\Console\TerminalMarkdown;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Output\BufferedOutput;

use function Termwind\parse;
use function Termwind\renderUsing;

class TerminalMarkdownTest extends TestCase
{
    public function test_headings_code_and_tables_become_termwind_markup(): void
    {
        $html = (new TerminalMarkdown)->html(<<<'MD'
## Confine

Il pacchetto non registra rotte. `slug()`

| A | B |
| --- | --- |
| uno | `due` |

```php
echo 'ciao';
```
MD);

        $this->assertStringContainsString('font-bold text-green', $html);
        $this->assertStringContainsString('Confine', $html);
        $this->assertStringNotContainsString('<h2', $html);
        $this->assertStringContainsString('text-yellow', $html);
        $this->assertStringContainsString('slug()', $html);
        $this->assertStringContainsString('<pre', $html);
        $this->assertStringContainsString("echo 'ciao';", $html);
        $this->assertStringNotContainsString('<code', $html);
        $this->assertStringContainsString('<table', $html);
        $this->assertStringContainsString('due', $html);
    }

    public function test_raw_html_in_the_manual_stays_visible_text(): void
    {
        $html = (new TerminalMarkdown)->html('Vedi <x-chikara.table>.');

        $this->assertStringNotContainsString('<x-chikara.table>', $html);

        renderUsing(new BufferedOutput);
        $visible = (new OutputFormatter(false))->format(parse($html));

        $this->assertStringContainsString('<x-chikara.table>', $visible);
    }
}
