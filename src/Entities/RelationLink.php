<?php

namespace Chikara\Entities;

final readonly class RelationLink
{
    public function __construct(
        public string $name,
        public string $model,
    ) {}
}
