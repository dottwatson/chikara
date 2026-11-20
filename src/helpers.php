<?php

use Chikara\Support\FluentPipe;

if (! function_exists('pipe')) {
    function pipe(mixed $passable): FluentPipe
    {
        return new FluentPipe($passable);
    }
}
