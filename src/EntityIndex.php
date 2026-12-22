<?php

namespace Chikara;

use Chikara\Actions\ActionGroup;
use Chikara\Entities\Filters;
use Chikara\Entities\Listing;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Builder;

/**
 * List definition: columns, order, filters, and the starting query.
 *
 * It does not authorize entry to the list. scheme() declares the columns, order() the order,
 * filters() the column filters, and query() the starting query. The adapter reads those four
 * methods through EntityList. plugins() and settings() are optional. Null plugins and an empty
 * settings array leave the table adapter's defaults. The adapter applies a name or a key only
 * when it knows it. canExport() only decides whether the page shows Copy, CSV, Excel, and Print
 * while the export plugin stays on. The export is the same rows JSON, so anyone who can see the
 * list can copy the data. rowActions() receives a fresh row-column group for each record, after
 * show, edit, and delete are added, and may change its layout or its list. The default leaves
 * that group as it arrived. settings() may place the Actions column with the actions key: tail
 * keeps it at the end, head puts it first.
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

    /**
     * Name the table plugins that stay on.
     *
     * Null leaves the adapter defaults. An array is the set that stays on among the names that
     * adapter knows, and it replaces the adapter's own plugins() list. A known name missing from
     * the array is off. A name the adapter does not know is ignored.
     *
     * @return list<string>|null Null keeps the adapter defaults.
     */
    public function plugins(): ?array
    {
        return null;
    }

    /**
     * Override table settings the adapter recognizes.
     *
     * An empty array leaves every setting at the adapter default, including values from the
     * adapter's own settings(). A key the adapter knows replaces that default. A key it does not
     * know is ignored. The actions key, when the adapter lists it, accepts tail or head and
     * places the Actions column.
     *
     * @return array<string, mixed> Setting values keyed by name. The default is an empty array.
     */
    public function settings(): array
    {
        return [];
    }

    /**
     * Adjust the actions shown in the row column.
     *
     * The group already holds show, edit, and delete when those screen URLs exist. Their names are
     * show, edit, and delete. layout() changes how the column draws them. add() and prepend() append
     * or insert actions and nested groups. remove() drops one by name, or by the same object
     * actions() returned. The default leaves the group unchanged. An embed that binds this Index
     * uses the same method. An embed with row actions turned off does not call it.
     *
     * The adapter rebuilds a fresh group for each record and passes that record. A DataTables
     * column probe calls this method with null so the Actions header can be decided without a row.
     *
     * @param  ActionGroup  $actions  Row-column group. The method may change its layout and its list.
     * @param  object|null  $row  Current record. Null in a DataTables column probe.
     */
    public function rowActions(ActionGroup $actions, ?object $row = null): void {}
}
