<?php

namespace Chikara\Http\Lists;

use Illuminate\Contracts\Support\Responsable;
use Illuminate\View\View;

/**
 * A list engine. page() returns the view and table() returns the data that view consumes.
 *
 * DatatablesAdapter and StaticAdapter implement it. Screen::listing() may point at a hand-written
 * engine instead of the definition Index.
 */
interface Engine
{
    /**
     * Build the data the list view renders.
     *
     * @param  Context  $context  Title and URLs for this list page. Header actions may already be attached.
     * @return array<string, mixed> The payload the list view reads. The keys depend on the engine.
     */
    public function table(Context $context): array;

    /**
     * Render the list page.
     *
     * @param  Context  $context  Title and URLs for this list page.
     * @return View|Responsable The list page response.
     */
    public function page(Context $context): View|Responsable;
}
