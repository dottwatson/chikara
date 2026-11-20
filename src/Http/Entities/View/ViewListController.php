<?php

namespace Chikara\Http\Entities\View;

use Chikara\Http\Entities\Operation;
use Illuminate\View\View;

abstract class ViewListController extends Operation
{
    public function __invoke(): View
    {
        return Present::list($this->table(...$this->headerActions()));
    }

    public function removeActions(array &$table): array
    {
        $table['showUrl'] = null;
        $table['editUrl'] = null;
        $table['destroyUrl'] = null;
        $table['columns'] = collect($table['columns'])
            ->whereNotIn('name', ['actions'])
            ->values()
            ->all();

        return $table;
    }

    public function removeFilters(array &$table, ?array $filters = null): array
    {
        // dump($table['filters']);
        $table['filters'] = collect($table['filters'])
            ->whereNotIn('name', $filters ?: array_column($table['filters'], 'name'))
            ->values()
            ->all();

        return $table;
    }

    public function disableColumnVisibility(array &$table): array
    {
        $table['colvis'] = false;

        return $table;
    }

    public function disableInlineEditing(array &$table, ?array $editors = null): array
    {
        $table['editors'] = collect($table['editors'])
            ->whereNotIn('name', $editors ?: array_keys($table['editors']))
            ->values()
            ->all();

        return $table;
    }

    public function disableShowAction(array &$table): array
    {
        $table['showUrl'] = null;
        $table = $this->engine()->omitRowActions($table, ['show']);

        return $table;
    }

    public function disableEditAction(array &$table): array
    {
        $table['editUrl'] = null;
        $table = $this->engine()->omitRowActions($table, ['edit']);

        return $table;
    }

    public function disableDestroyAction(array &$table): array
    {
        $table['destroyUrl'] = null;
        $table = $this->engine()->omitRowActions($table, ['destroy']);

        return $table;
    }
}
