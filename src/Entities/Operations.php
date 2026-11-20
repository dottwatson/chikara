<?php

namespace Chikara\Entities;

final readonly class Operations
{
    public function __construct(
        public bool $list,
        public bool $read,
        public bool $create,
        public bool $update,
        public bool $delete,
        public bool $export,
    ) {}
}
