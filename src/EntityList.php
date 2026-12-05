<?php

namespace Chikara;

use Chikara\Entities\AbilityChecker;
use Chikara\Entities\ColumnType;
use Chikara\Entities\Data;
use Chikara\Entities\EntityBlueprint;
use Chikara\Entities\EntityBlueprintAttribute;
use Chikara\Entities\Filters;
use Chikara\Entities\Listing;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use InvalidArgumentException;

/**
 * Colonne e filtri visibili a un utente, letti dalla dichiarazione di {@see Entity::toArray()}.
 */
class EntityList
{
    /**
     * @param  array<string, mixed>  $resource  Dichiarazione di {@see Entity::toArray()}.
     */
    public function __construct(
        private array $resource,
        private AbilityChecker $access,
    ) {}

    public static function from(Entity $resource, AbilityChecker $access): self
    {
        return new self($resource->toArray(), $access);
    }

    /**
     * Colonne, filtri e query letti da Index, con gli attributi dello scheme della definizione.
     */
    public static function fromIndex(EntityContext $index, AbilityChecker $access): self
    {
        foreach (['scheme', 'order', 'filters', 'query'] as $method) {
            if (! method_exists($index, $method)) {
                throw new InvalidArgumentException($index::class.' non dichiara '.$method.'().');
            }
        }

        $definition = $index->definition();
        $singular = $definition::$singular;
        $plural = $definition::$plural;

        if (! is_string($singular) || $singular === '' || ! is_string($plural) || $plural === '') {
            throw new InvalidArgumentException('singular o plural mancante.');
        }

        $data = self::dataFromBlueprint($definition->scheme());
        $listing = new Listing($data);
        $index->scheme($listing);
        $index->order($listing);
        $filters = new Filters($data);
        $index->filters($filters);
        $resource = (new IndexResource($definition->getModel(), $singular, $plural))->export(
            $data,
            $listing,
            $filters,
            function (Builder $query) use ($index): void {
                $index->query($query);
            },
        );

        return new self($resource, $access);
    }

    /**
     * Colonne di lista visibili, nell'ordine di Listing: order, listable rimasti, custom.
     * `editor` è già il risultato dei permessi.
     *
     * @return list<array{
     *     name: string,
     *     label: string,
     *     searchable: bool,
     *     orderable: bool,
     *     hidden: bool,
     *     exportable: bool,
     *     align: string,
     *     render?: Closure,
     *     editor: string|false|null,
     *     relation?: string
     * }>
     */
    public function columns(): array
    {
        if (! $this->allows($this->resource['crud']['list'])) {
            return [];
        }

        $columns = [];

        foreach ($this->declaredColumns() as $declared) {
            if (! $this->allows($this->seeAbility($declared['column'], $declared['attribute']))) {
                continue;
            }

            $columns[] = $this->column($declared);
        }

        return $columns;
    }

    /**
     * Un filtro per ogni colonna visibile che ha un attributo e un tipo filtro.
     * Il tipo resta quello dichiarato: select non diventa list.
     *
     * @return list<array{
     *     name: string,
     *     label: string,
     *     type: string,
     *     options: array<array-key, mixed>,
     *     logic?: Closure
     * }>
     */
    public function filters(): array
    {
        $attributes = $this->attributesByName();
        $filters = [];

        foreach ($this->columns() as $column) {
            $attribute = $attributes[$column['name']] ?? null;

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
     * `model::query()`, le relation delle colonne visibili una volta sola, poi `listQuery`.
     * Senza colonne non c'è `with`, ma la Closure si applica lo stesso.
     */
    public function query(): Builder
    {
        $model = $this->resource['model'];
        $query = $model::query();
        $with = $this->eagerRelations();

        if ($with !== []) {
            $query->with($with);
        }

        ($this->resource['listQuery'])($query);

        return $query;
    }

    public function exportable(): bool
    {
        return $this->allows($this->resource['crud']['export'] ?? null);
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function attributesByName(): array
    {
        $attributes = [];

        foreach ($this->resource['attributes'] as $attribute) {
            $attributes[$attribute['name']] = $attribute;
        }

        return $attributes;
    }

    /**
     * @return list<array{name: string, column: array<string, mixed>, attribute: array<string, mixed>|null}>
     */
    private function declaredColumns(): array
    {
        $attributes = $this->attributesByName();
        $pending = [];

        foreach ($this->resource['attributes'] as $attribute) {
            if (! $attribute['listable']) {
                continue;
            }

            $pending[$attribute['name']] = $this->resource['list']['columns'][$attribute['name']];
        }

        $ordered = [];

        foreach ($this->resource['list']['order'] as $name) {
            $ordered[] = [
                'name' => $name,
                'column' => $pending[$name],
                'attribute' => $attributes[$name],
            ];
            unset($pending[$name]);
        }

        foreach ($pending as $name => $column) {
            $ordered[] = [
                'name' => $name,
                'column' => $column,
                'attribute' => $attributes[$name],
            ];
        }

        foreach ($this->resource['list']['custom'] as $column) {
            $ordered[] = [
                'name' => $column['name'],
                'column' => $column,
                'attribute' => null,
            ];
        }

        return $ordered;
    }

    /**
     * @param  array{name: string, column: array<string, mixed>, attribute: array<string, mixed>|null}  $declared
     * @return array<string, mixed>
     */
    private function column(array $declared): array
    {
        $column = $declared['column'];
        $attribute = $declared['attribute'];
        $resolved = [
            'name' => $declared['name'],
            'label' => $this->columnLabel($column, $attribute, $declared['name']),
            'searchable' => $column['searchable'],
            'orderable' => $column['orderable'],
            'hidden' => $column['hidden'],
            'exportable' => (bool) ($column['exportable'] ?? true),
            'align' => is_string($column['align'] ?? null) ? $column['align'] : 'left',
        ];

        if (($column['render'] ?? null) instanceof Closure) {
            $resolved['render'] = $column['render'];
        }

        if (($column['orderLogic'] ?? null) instanceof Closure) {
            $resolved['orderLogic'] = $column['orderLogic'];
        }

        $resolved['editor'] = $this->editor($column, $attribute);

        $relation = $attribute['relation'] ?? null;

        if (is_string($relation) && $relation !== '') {
            $resolved['relation'] = $relation;
        }

        return $resolved;
    }

    /**
     * @param  array<string, mixed>  $column
     * @param  array<string, mixed>|null  $attribute
     */
    private function columnLabel(array $column, ?array $attribute, string $name): string
    {
        if (is_string($column['label']) && $column['label'] !== '') {
            return $column['label'];
        }

        if ($attribute !== null && is_string($attribute['label']) && $attribute['label'] !== '') {
            return $attribute['label'];
        }

        return $name;
    }

    /**
     * @return list<string>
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
     * Senza attributo resta il valore dichiarato. Altrimenti è false se il campo
     * non è manageable, se manage non è consentito o se crud.update non è consentito.
     *
     * @param  array<string, mixed>  $column
     * @param  array<string, mixed>|null  $attribute
     */
    private function editor(array $column, ?array $attribute): string|false|null
    {
        if ($attribute === null) {
            return $column['editor'];
        }

        if (
            ! $attribute['manageable']
            || ! $this->allows($attribute['manage'])
            || ! $this->allows($this->resource['crud']['update'])
        ) {
            return false;
        }

        return $column['editor'];
    }

    /**
     * @param  array<string, mixed>  $column
     * @param  array<string, mixed>|null  $attribute
     */
    private function seeAbility(array $column, ?array $attribute): ?string
    {
        if (array_key_exists('see', $column)) {
            return $column['see'];
        }

        if ($attribute === null) {
            return null;
        }

        return $attribute['see'];
    }

    /**
     * @param  array<string, mixed>  $attribute
     * @return array<string, mixed>|null
     */
    private function filter(string $name, string $label, array $attribute): ?array
    {
        $declared = $this->resource['filters'][$name] ?? [];
        $type = array_key_exists('type', $declared)
            ? $declared['type']
            : ColumnType::{$attribute['type']}->filterType();

        if (! is_string($type)) {
            return null;
        }

        if (array_key_exists('options', $declared)) {
            $options = $declared['options'];
        } elseif ($type === 'relation') {
            $options = [
                'relation' => $attribute['relation'],
                'model' => $attribute['relatedModel'],
            ];
        } else {
            $options = [];
        }

        $filter = [
            'name' => $name,
            'label' => is_string($declared['label'] ?? null) ? $declared['label'] : $label,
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

    private function allows(?string $ability): bool
    {
        if ($ability === null) {
            return true;
        }

        return $this->access->allows($ability);
    }

    private static function dataFromBlueprint(EntityBlueprint $blueprint): Data
    {
        $data = new Data;

        foreach ($blueprint->all() as $attribute) {
            self::copyAttribute($data, $attribute);
        }

        return $data;
    }

    private static function copyAttribute(Data $data, EntityBlueprintAttribute $attribute): void
    {
        $built = match ($attribute->type) {
            ColumnType::Id => $attribute->name === 'id' ? $data->id() : $data->integer($attribute->name),
            ColumnType::String => $data->string($attribute->name, $attribute->length ?? 255),
            ColumnType::Integer => $data->integer($attribute->name),
            ColumnType::Decimal => $data->decimal($attribute->name, $attribute->precision ?? 8, $attribute->scale ?? 2),
            ColumnType::Boolean => $data->boolean($attribute->name),
            ColumnType::Date => $data->date($attribute->name),
            ColumnType::DateTime => $data->dateTime($attribute->name),
            ColumnType::ForeignId => $data->foreignId($attribute->name),
            ColumnType::Json => $data->json($attribute->name),
        };

        $built->nullable = $attribute->nullable;
        $built->hasDefault = $attribute->hasDefault;
        $built->default = $attribute->default;
        $built->listable = $attribute->listable;
        $built->onForm = $attribute->onForm;
        $built->api = $attribute->api;
        $built->manageable = $attribute->manageable;
        $built->explicitCast = $attribute->explicitCast;
        $built->label = $attribute->label;
        $built->relation = $attribute->relation;
        $built->relatedModel = $attribute->relatedModel;
        $built->extraRules = $attribute->extraRules;
    }
}
