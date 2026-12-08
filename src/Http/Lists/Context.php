<?php

namespace Chikara\Http\Lists;

use Chikara\Actions\EntityAction;

/**
 * The URLs and title a list page is rendered with.
 *
 * Each URL is null when that operation is not allowed or its route does not exist. withHeader()
 * adds header actions on a copy, so the original context stays unchanged. $headerActions starts
 * empty.
 */
class Context
{
    /** @var list<EntityAction> */
    public array $headerActions = [];

    /**
     * Store the list title and the operation URLs.
     *
     * @param  string  $title  Heading of the list page.
     * @param  string|null  $createUrl  URL of the create form, or null when create is not available.
     * @param  string|null  $showUrl  URL template of the detail page, or null.
     * @param  string|null  $editUrl  URL template of the edit form, or null.
     * @param  string|null  $destroyUrl  URL template of delete or soft-delete, or null.
     * @param  string|null  $dataUrl  URL of the rows endpoint, or null.
     * @param  string|null  $inlineUrl  URL template of the inline cell save, or null.
     * @return void
     */
    public function __construct(
        public string $title,
        public ?string $createUrl,
        public ?string $showUrl,
        public ?string $editUrl,
        public ?string $destroyUrl,
        public ?string $dataUrl,
        public ?string $inlineUrl,
    ) {}

    /**
     * Return a copy that also carries these header actions.
     *
     * @param  EntityAction  ...$actions  Actions appended to the copy's header list.
     * @return self The cloned context. The original is left unchanged.
     */
    public function withHeader(EntityAction ...$actions): self
    {
        $context = clone $this;
        array_push($context->headerActions, ...$actions);

        return $context;
    }
}
