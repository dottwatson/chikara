<?php

namespace Chikara;

use Chikara\Entities\AbilityChecker;
use Chikara\Entities\Column;
use Chikara\Entities\EntityBlueprint;
use Chikara\Entities\EntityBlueprintAttribute;
use Chikara\Entities\Filter;
use Chikara\Entities\Filters;
use Chikara\Entities\Listing;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

/**
 * The columns and filters a list engine reads from one Index.
 *
 * fromIndex() runs the Index scheme, order, and filters, then keeps the query callback. columns()
 * drops columns whose see() ability is denied. filters() follows the visible columns. query()
 * starts from the model, eager-loads relations named by visible columns, applies scopeRecords(),
 * then the Index query.
 */
class EntityList
{
    /**
     * Store the pieces fromIndex() assembled.
     *
     * @param  class-string<Model>  $model  Eloquent model of the list.
     * @param  EntityBlueprint  $blueprint  Field scheme of the definition.
     * @param  Listing  $listing  Columns and order declared by the Index.
     * @param  Filters  $filters  Filters after the Index has adjusted them.
     * @param  Closure  $listQuery  Receives the Eloquent builder and applies EntityIndex::query(). The shape is Closure(Builder): void.
     * @param  AbilityChecker  $access  Named-ability check used to hide columns.
     * @param  EntityDefinition  $definition  Definition that scopes the query.
     * @return void
     */
    public function __construct(
        private string $model,
        private EntityBlueprint $blueprint,
        private Listing $listing,
        private Filters $filters,
        private Closure $listQuery,
        private AbilityChecker $access,
        private EntityDefinition $definition,
    ) {}

    /**
     * Build a list from an Index that has already been constructed.
     *
     * @param  EntityIndex  $index  Index whose scheme, order, filters, and query are read.
     * @param  AbilityChecker  $access  Check passed to the new list.
     * @return self The assembled list.
     */
    public static function fromIndex(EntityIndex $index, AbilityChecker $access): self
    {
        $definition = $index->definition();
        $blueprint = $definition->scheme();
        $listing = new Listing($blueprint);
        $index->scheme($listing);
        $index->order($listing);
        $filters = new Filters($blueprint);
        $index->filters($filters);

        return new self(
            $definition->getModel(),
            $blueprint,
            $listing,
            $filters,
            function (Builder $query) use ($index): void {
                $index->query($query);
            },
            $access,
            $definition,
        );
    }

    /**
     * Return the columns the current user may see.
     *
     * @return list<array{name: string, label: string, searchable: bool, searchable_explicit: bool, orderable: bool, hidden: bool, exportable: bool, align: string, render?: Closure, orderLogic?: Closure, editor: string|false|null, relation?: string}> One row per visible column, in listing order.
     */
    public function columns(): array
    {
        $columns = [];

        foreach ($this->listing->columns() as $column) {
            if (! $this->access->allows($column->resolvedSee())) {
                continue;
            }

            $columns[] = $this->column($column);
        }

        return $columns;
    }

    /**
     * Return a filter for each visible column that has one.
     *
     * @return list<array{name: string, label: string, type: string, options: array<array-key, mixed>, logic?: Closure}> Filters in column order. A column with no filter type is skipped.
     */
    public function filters(): array
    {
        $filters = [];

        foreach ($this->columns() as $column) {
            $attribute = $this->attribute($column['name']);

            if ($attribute === null) {
                continue;
            }

            $filter = $this->filter($column['name'], $column['label'], $attribute);

            if ($filter === null) {
                continue;
            }

            $filters[] = $filter;
        }

        return $filters;
    }

    /**
     * Build the Eloquent query for the list.
     *
     * @return Builder Model query, with eager relations, the definition scope, and the Index query applied.
     */
    public function query(): Builder
    {
        $model = $this->model;
        $query = $model::query();
        $with = $this->eagerRelations();

        if ($with !== []) {
            $query->with($with);
        }

        $this->definition->scopeRecords($query);
        ($this->listQuery)($query);

        return $query;
    }

    /**
     * Turn one listing column into the array the engine reads.
     *
     * @param  Column  $column  Listing column.
     * @return array<string, mixed> Name, label, search and order flags, alignment, and the optional render, order logic, editor, and relation.
     */
    private function column(Column $column): array
    {
        $attribute = $column->attribute();
        $resolved = [
            'name' => $column->name,
            'label' => $column->resolvedLabel(),
            'searchable' => $column->searchable,
            'searchable_explicit' => $column->searchSpecified(),
            'orderable' => $column->orderable,
            'hidden' => $column->hidden,
            'exportable' => $column->exportable,
            'align' => $column->align,
        ];

        $render = $column->resolvedRender();

        if ($render instanceof Closure) {
            $resolved['render'] = $render;
        }

        $orderLogic = $column->resolvedOrderLogic();

        if ($orderLogic instanceof Closure) {
            $resolved['orderLogic'] = $orderLogic;
        }

        $resolved['editor'] = $this->editor($column, $attribute);

        if ($resolved['editor'] !== false) {
            $configure = $column->resolvedEditorConfigure();

            if ($configure instanceof Closure) {
                $resolved['editorConfigure'] = $configure;
            }
        }

        if ($attribute instanceof EntityBlueprintAttribute) {
            $resolved['field'] = $attribute->field()->type();
        }

        if ($attribute instanceof EntityBlueprintAttribute && is_string($attribute->relation) && $attribute->relation !== '') {
            $resolved['relation'] = $attribute->relation;
        }

        return $resolved;
    }

    /**
     * Resolve the inline editor for one column.
     *
     * @param  Column  $column  Listing column.
     * @param  EntityBlueprintAttribute|null  $attribute  Blueprint attribute of the same name, or null when the column is not on the scheme.
     * @return string|false|null The editor name, false when the attribute exists but is not manageable, or null when there is no editor.
     */
    private function editor(Column $column, ?EntityBlueprintAttribute $attribute): string|false|null
    {
        if ($attribute === null || ! $attribute->manageable) {
            return $attribute === null ? $column->resolvedEditor() : false;
        }

        return $column->resolvedEditor();
    }

    /**
     * Collect relation names from the visible columns.
     *
     * @return list<string> Unique relation names, in column order.
     */
    private function eagerRelations(): array
    {
        $relations = [];

        foreach ($this->columns() as $column) {
            if (! isset($column['relation']) || in_array($column['relation'], $relations, true)) {
                continue;
            }

            $relations[] = $column['relation'];
        }

        return $relations;
    }

    /**
     * Build the filter array of one visible column.
     *
     * @param  string  $name  Attribute name.
     * @param  string  $label  Column label, used when the declared filter has no label.
     * @param  EntityBlueprintAttribute  $attribute  Blueprint attribute. Its type supplies the filter widget when no filter was declared.
     * @return array<string, mixed>|null The filter, or null when neither the declaration nor the column type has a filter widget. A logic option that is not a Closure throws.
     */
    private function filter(string $name, string $label, EntityBlueprintAttribute $attribute): ?array
    {
        $declared = $this->filters->named($name);
        $type = $declared instanceof Filter ? $declared->resolvedType() : $attribute->type->filterType();

        if (! is_string($type)) {
            return null;
        }

        $options = $declared instanceof Filter
            ? $declared->resolvedOptions()
            : ($type === 'relation' ? ['relation' => $attribute->relation, 'model' => $attribute->relatedModel] : []);

        $filter = [
            'name' => $name,
            'label' => $declared?->label ?? $label,
            'type' => $type,
            'options' => $options,
        ];

        if (! array_key_exists('logic', $options)) {
            return $filter;
        }

        $logic = $options['logic'];

        if (! $logic instanceof Closure) {
            throw new InvalidArgumentException("La chiave logic del filtro [{$name}] non è una Closure.");
        }

        $filter['logic'] = $logic;

        return $filter;
    }

    /**
     * Look up a blueprint attribute by name.
     *
     * @param  string  $name  Attribute name.
     * @return EntityBlueprintAttribute|null The attribute, or null when the blueprint has no such name.
     */
    private function attribute(string $name): ?EntityBlueprintAttribute
    {
        if (! $this->blueprint->has($name)) {
            return null;
        }

        return $this->blueprint->attribute($name);
    }
}
