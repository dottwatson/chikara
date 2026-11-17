<?php

namespace Chikara\Resource;

final readonly class ListColumn
{
    public function __construct(
        public string $name,
        public bool $inline,
        public string $label,
    ) {}
}
