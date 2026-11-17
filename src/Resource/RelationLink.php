<?php

namespace Chikara\Resource;

final readonly class RelationLink
{
    public function __construct(
        public string $name,
        public string $model,
    ) {}
}
