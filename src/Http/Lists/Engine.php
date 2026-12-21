<?php

namespace Chikara\Http\Lists;

use Illuminate\Contracts\Support\Responsable;
use Illuminate\View\View;

/**
 * A list engine. page() returns the table body and table() returns the data that body consumes.
 *
 * DatatablesAdapter and StaticAdapter implement it. Screen::listing() may point at a hand-written
 * engine instead of the definition Index. The Screen page heading stays on the application view.
 */
interface Engine
{
    /**
     * Build the data the list view renders.
     *
     * @param  Context  $context  Title and row URLs for this list. Header actions stay off this payload.
     * @return array<string, mixed> The payload the list view reads. The keys depend on the engine.
     */
    public function table(Context $context): array;

    /**
     * Render the list table.
     *
     * @param  Context  $context  Title and row URLs for this list.
     * @return View|Responsable The table body. The Screen page wraps it.
     */
    public function page(Context $context): View|Responsable;
}
