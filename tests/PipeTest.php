<?php

namespace Chikara\Tests;

use Chikara\Helpers\Pipe;

class PipeTest extends TestCase
{
    public function test_get_returns_the_value_from_the_last_step(): void
    {
        $result = (new Pipe('ruolo'))
            ->then(fn (string $label): string => $label.' ok')
            ->then(fn (string $label): string => strtoupper($label))
            ->get();

        $this->assertSame('RUOLO OK', $result);
    }
}
