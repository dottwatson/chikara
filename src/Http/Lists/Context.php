<?php

namespace Chikara\Http\Lists;

/**
 * The URLs and title a list table is rendered with.
 *
 * Each URL is null when that operation is not allowed or its route does not exist. Create stays
 * on the Screen page heading.
 */
class Context
{
    /**
     * Store the list title and the row-operation URLs.
     *
     * @param  string  $title  Heading of the list page.
     * @param  string|null  $showUrl  URL template of the detail page, or null.
     * @param  string|null  $editUrl  URL template of the edit form, or null.
     * @param  string|null  $destroyUrl  URL template of delete or soft-delete, or null.
     * @param  string|null  $dataUrl  URL of the rows endpoint, or null.
     * @param  string|null  $inlineUrl  URL template of the inline cell save, or null.
     * @return void
     */
    public function __construct(
        public string $title,
        public ?string $showUrl,
        public ?string $editUrl,
        public ?string $destroyUrl,
        public ?string $dataUrl,
        public ?string $inlineUrl,
    ) {}
}
