<?php

namespace Chikara\Docs;

final readonly class Snippet
{
    public function __construct(
        public string $title,
        public string $path,
        public string $excerpt,
        public string $body,
    ) {}
}
