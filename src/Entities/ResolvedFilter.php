<?php

namespace Chikara\Entities;

use Closure;

final readonly class ResolvedFilter
{
    /**
     * @param  array<array-key, mixed>  $options
     */
    public function __construct(
        public string $field,
        public string $type,
        public array $options = [],
        public string $label = '',
        public ?Closure $logic = null,
    ) {}
}
