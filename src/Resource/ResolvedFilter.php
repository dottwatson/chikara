<?php

namespace Chikara\Resource;

final readonly class ResolvedFilter
{
    /**
     * @param  array<array-key, mixed>  $options
     */
    public function __construct(
        public string $field,
        public string $type,
        public bool $override,
        public array $options = [],
        public string $label = '',
    ) {}
}
