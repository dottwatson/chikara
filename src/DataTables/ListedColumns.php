<?php

namespace Chikara\DataTables;

use Closure;
use InvalidArgumentException;

/**
 * Turn EntityList columns and filters into the arrays the DataTables adapter draws.
 *
 * translate() keeps column order and attaches the filter of the same name when there is one. A
 * text, number, or date filter keeps its type. A select or boolean filter becomes a list. A
 * relation filter becomes a list only when its options bag already contains an options array. Any
 * other filter type is dropped. A logic option that is not a Closure throws. An editor class is
 * passed through, a null editor becomes the default editable flag, and false drops the editor.
 * A configuration closure travels next to that choice. The field type travels with a default
 * editor so the table can pick the editor class.
 */
final class ListedColumns
{
    /**
     * Draw every column, with its filter when the names match.
     *
     * @param  list<array<string, mixed>>  $columns  Columns from EntityList.
     * @param  list<array<string, mixed>>  $filters  Filters from EntityList, matched by name.
     * @return list<array<string, mixed>> The drawn columns, in the same order.
     */
    public function translate(array $columns, array $filters): array
    {
        $byName = [];

        foreach ($filters as $filter) {
            $byName[$filter['name']] = $filter;
        }

        $drawn = [];

        foreach ($columns as $column) {
            $drawn[] = $this->column($column, $byName[$column['name']] ?? null);
        }

        return $drawn;
    }

    /**
     * Draw one column and attach its filter.
     *
     * @param  array<string, mixed>  $column  One EntityList column.
     * @param  array<string, mixed>|null  $filter  The filter of the same name, or null.
     * @return array<string, mixed> The drawn column. hidden, render, orderLogic, editable, and filter are present only when they apply.
     */
    private function column(array $column, ?array $filter): array
    {
        $drawn = [
            'name' => $column['name'],
            'label' => $column['label'],
            'searchable' => $column['searchable'],
            'searchable_explicit' => (bool) ($column['searchable_explicit'] ?? false),
            'orderable' => $column['orderable'],
            'exportable' => (bool) ($column['exportable'] ?? true),
            'align' => is_string($column['align'] ?? null) ? $column['align'] : 'left',
        ];

        if ($column['hidden'] === true) {
            $drawn['hidden'] = true;
        }

        if (($column['render'] ?? null) instanceof Closure) {
            $drawn['render'] = $column['render'];
        }

        if (($column['orderLogic'] ?? null) instanceof Closure) {
            $drawn['orderLogic'] = $column['orderLogic'];
        }

        $editable = $this->editable($column['editor']);

        if ($editable !== null) {
            $drawn['editable'] = $editable;

            if (is_string($column['field'] ?? null) && $column['field'] !== '') {
                $drawn['field'] = $column['field'];
            }

            if (($column['editorConfigure'] ?? null) instanceof Closure) {
                $drawn['editorConfigure'] = $column['editorConfigure'];
            }
        }

        if ($filter !== null) {
            $drawnFilter = $this->filter($filter, $column['label']);

            if ($drawnFilter !== null) {
                $drawn['filter'] = $drawnFilter;
            }
        }

        return $drawn;
    }

    /**
     * Translate the editor flag.
     *
     * @param  mixed  $editor  A class name, null for the default editor, or false to turn the editor off.
     * @return class-string<InlineEditor>|true|null The class, true for the default, or null when the editor is off or the value is neither a string nor null.
     */
    private function editable(mixed $editor): string|true|null
    {
        if (is_string($editor)) {
            return $editor;
        }

        if ($editor === null) {
            return true;
        }

        return null;
    }

    /**
     * Draw one filter, or drop it when the type cannot be drawn.
     *
     * @param  array<string, mixed>  $filter  Filter from EntityList. It has name, type, and options.
     * @param  string  $label  Column label used as the placeholder when the filter has none.
     * @return array{type: string, placeholder: string, options: array<array-key, mixed>, logic?: Closure}|null The drawn filter, or null for a relation without an options list and for any other unsupported type.
     */
    private function filter(array $filter, string $label): ?array
    {
        $container = is_array($filter['options']) ? $filter['options'] : [];
        $type = match ($filter['type']) {
            'text', 'number', 'date' => $filter['type'],
            'select', 'boolean' => 'list',
            'relation' => $this->relationLists($container) ? 'list' : null,
            default => null,
        };

        if ($type === null) {
            return null;
        }

        $dropdown = $container['options'] ?? null;
        $placeholder = $container['placeholder'] ?? null;
        $drawn = [
            'type' => $type,
            'placeholder' => is_string($placeholder) ? $placeholder : $label,
            'options' => is_array($dropdown) ? $dropdown : [],
        ];

        if (! array_key_exists('logic', $container)) {
            return $drawn;
        }

        $logic = $container['logic'];

        if (! $logic instanceof Closure) {
            throw new InvalidArgumentException("La chiave logic del filtro [{$filter['name']}] non è una Closure.");
        }

        $drawn['logic'] = $logic;

        return $drawn;
    }

    /**
     * Detect a relation filter that already carries a choice list.
     *
     * @param  array<array-key, mixed>  $container  The filter options bag.
     * @return bool True when the bag has an options key whose value is an array.
     */
    private function relationLists(array $container): bool
    {
        return array_key_exists('options', $container) && is_array($container['options']);
    }
}
