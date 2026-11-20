<?php

namespace Chikara\Http\Lists;

use Chikara\Actions\EntityAction;
use Illuminate\Database\Eloquent\Builder;

class Context
{
    /** @var list<EntityAction> */
    public array $headerActions = [];

    public function __construct(
        public string $title,
        public Builder $query,
        public ?string $createUrl,
        public ?string $showUrl,
        public ?string $editUrl,
        public ?string $destroyUrl,
        public ?string $dataUrl,
        public ?string $inlineUrl,
    ) {}

    public function withHeader(EntityAction ...$actions): self
    {
        $context = clone $this;
        array_push($context->headerActions, ...$actions);

        return $context;
    }
}
