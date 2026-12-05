<?php

namespace Chikara\Docs;

final readonly class Topic
{
    public function __construct(
        public string $title,
        public string $path,
        public string $body,
    ) {}
}
