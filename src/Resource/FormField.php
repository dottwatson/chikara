<?php

namespace Chikara\Resource;

final readonly class FormField
{
    public function __construct(
        public string $name,
        public bool $input,
        public string $label,
        public ?string $hint,
    ) {}
}
