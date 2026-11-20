<?php

namespace Chikara\Entities;

final readonly class Definition
{
    public function __construct(
        public Data $data,
        public Listing $listing,
        public Filters $filters,
        public Form $form,
        public Relations $relations,
        public Crud $crud,
    ) {}
}
