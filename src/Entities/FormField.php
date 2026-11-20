<?php

namespace Chikara\Entities;

final readonly class FormField
{
    /**
     * @param  array<array-key, mixed>  $options
     */
    public function __construct(
        public string $name,
        public bool $input,
        public string $label,
        public ?string $hint,
        public string $type,
        public array $options,
    ) {}
}
