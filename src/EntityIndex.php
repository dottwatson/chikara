<?php

namespace Chikara;

use Chikara\Entities\Filters;
use Chikara\Entities\Listing;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Builder;

/**
 * List definition: columns, order, filters, and the starting query.
 *
 * It does not authorize entry to the list. scheme() declares the columns, order() the order,
 * filters() the column filters, and query() the starting query. The adapter reads those four
 * methods through EntityList. canExport() only decides whether the page shows Copy, CSV, Excel,
 * and Print. The export is the same rows JSON, so anyone who can see the list can copy the data.
 */
abstract class EntityIndex extends EntityContext
{
    /**
     * Declare the visible columns on the listing.
     *
     * @param  Listing  $list  Column builder. The method adds columns to it.
     */
    abstract public function scheme(Listing $list): void;

    /**
     * Declare the default order and which columns can be ordered.
     *
     * @param  Listing  $list  Column builder whose order is configured here.
     */
    abstract public function order(Listing $list): void;

    /**
     * Adjust the column filters built from the blueprint.
     *
     * @param  Filters  $filters  Filter set. The method may replace or configure individual filters.
     */
    abstract public function filters(Filters $filters): void;

    /**
     * Constrain the list query before paging and search.
     *
     * @param  Builder  $query  Eloquent query of the screen model, already scoped by the definition.
     */
    abstract public function query(Builder $query): void;

    /**
     * Decide whether the export buttons are shown.
     *
     * @param  Authenticatable|null  $user  The guard user. The default ignores it and returns true.
     * @return bool True shows Copy, CSV, Excel, and Print. False hides those buttons. It does not remove the row data.
     */
    public function canExport(?Authenticatable $user): bool
    {
        return true;
    }
}
