<?php

namespace Chikara\Entities;

use Chikara\Entity;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use InvalidArgumentException;

final class ArrayEntity extends Entity
{
    /**
     * @param  array<string, mixed>  $resource
     */
    public function __construct(private readonly array $resource)
    {
        $this->singular = $resource['singular'];
        $this->plural = $resource['plural'];
    }

    public static function model(): string
    {
        throw new InvalidArgumentException('ArrayEntity legge il modello dall\'array.');
    }

    public function modelClass(): string
    {
        return $this->resource['model'];
    }

    public function data(Data $data): void
    {
        foreach ($this->resource['attributes'] as $attribute) {
            $this->writeAttribute($data, $attribute);
        }
    }

    public function list(Listing $list): void
    {
        $declared = $this->resource['list'];

        if ($declared['order'] !== []) {
            $list->order(...$declared['order']);
        }

        foreach ($declared['columns'] as $name => $column) {
            $existing = $list->column($name);

            if (! $existing instanceof Column) {
                throw new InvalidArgumentException("La colonna [{$name}] non è listable.");
            }

            $this->applyColumn($existing, $column);
        }

        foreach ($declared['custom'] as $column) {
            $custom = Column::custom($column['name']);
            $this->applyColumn($custom, $column);
            $list->addColumn($custom);
        }
    }

    public function listFilters(Filters $filters): void
    {
        foreach ($this->resource['filters'] as $name => $filter) {
            $existing = $filters->filter($name);

            if (! $existing instanceof Filter) {
                throw new InvalidArgumentException("Il filtro [{$name}] non è disponibile.");
            }

            if (array_key_exists('type', $filter)) {
                $existing->type($filter['type']);
            }

            if (array_key_exists('label', $filter)) {
                $existing->label($filter['label']);
            }

            if (array_key_exists('options', $filter)) {
                $existing->options($filter['options']);
            }
        }
    }

    public function form(Form $form): void
    {
        foreach ($this->resource['form'] as $name => $field) {
            $existing = $form->field($name);

            if (! $existing instanceof Field) {
                throw new InvalidArgumentException("Il campo [{$name}] non è nel form.");
            }

            if (array_key_exists('label', $field)) {
                $existing->label($field['label']);
            }

            if (array_key_exists('type', $field)) {
                $existing->type($field['type']);
            }

            if (array_key_exists('options', $field)) {
                $existing->options($field['options']);
            }

            if (array_key_exists('hint', $field)) {
                $existing->hint($field['hint']);
            }
        }
    }

    public function fieldPermissions(FieldPermissions $permissions): void
    {
        foreach ($this->resource['attributes'] as $attribute) {
            if ($attribute['see'] !== null) {
                $permissions->see($attribute['name'], $attribute['see']);
            }

            if ($attribute['manage'] !== null) {
                $permissions->manage($attribute['name'], $attribute['manage']);
            }
        }
    }

    public function relations(Relations $relations): void
    {
        foreach ($this->resource['relations'] as $relation) {
            $relations->hasMany($relation['name'], $relation['model']);
        }
    }

    public function crud(Crud $crud): void
    {
        foreach (['list', 'read', 'create', 'update', 'delete', 'export'] as $operation) {
            if (! array_key_exists($operation, $this->resource['crud'])) {
                continue;
            }

            $ability = $this->resource['crud'][$operation];

            if ($ability !== null) {
                $crud->{$operation}($ability);
            }
        }
    }

    public function listQuery(Builder $query): void
    {
        ($this->resource['listQuery'])($query);
    }

    protected function exportedListQuery(): Closure
    {
        return $this->resource['listQuery'];
    }

    /**
     * @param  array<string, mixed>  $attribute
     */
    private function writeAttribute(Data $data, array $attribute): void
    {
        $built = match ($attribute['type']) {
            'Id' => $data->id(),
            'String' => $data->string($attribute['name'], $attribute['length']),
            'Integer' => $data->integer($attribute['name']),
            'Decimal' => $data->decimal($attribute['name'], $attribute['precision'], $attribute['scale']),
            'Boolean' => $data->boolean($attribute['name']),
            'Date' => $data->date($attribute['name']),
            'DateTime' => $data->dateTime($attribute['name']),
            'ForeignId' => $data->foreignId($attribute['name']),
            'Json' => $data->json($attribute['name']),
            default => throw new InvalidArgumentException("Il tipo [{$attribute['type']}] non è un tipo di colonna."),
        };

        $built->nullable = $attribute['nullable'];
        $built->hasDefault = $attribute['hasDefault'];
        $built->default = $attribute['default'];
        $built->listable = $attribute['listable'];
        $built->onForm = $attribute['form'];
        $built->api = $attribute['api'];
        $built->manageable = $attribute['manageable'];
        $built->explicitCast = $attribute['cast'];
        $built->label = $attribute['label'];
        $built->hint = $attribute['hint'];
        $built->extraRules = $attribute['rules'];

        if (is_string($attribute['relation']) && is_string($attribute['relatedModel'])) {
            $built->belongsTo($attribute['relation'], $attribute['relatedModel']);
        }

        $built->seeAbility = $attribute['see'];
        $built->manageAbility = $attribute['manage'];
    }

    /**
     * @param  array<string, mixed>  $state
     */
    private function applyColumn(Column $column, array $state): void
    {
        if ($state['label'] !== null) {
            $column->label($state['label']);
        }

        if (array_key_exists('see', $state)) {
            $column->see($state['see']);
        }

        if (array_key_exists('render', $state)) {
            $column->render($state['render']);
        }

        if ($state['editor'] !== null) {
            $column->editor($state['editor']);
        }

        $column->searchable($state['searchable']);
        $column->orderable($state['orderable']);
        $column->hidden($state['hidden']);

        if (array_key_exists('exportable', $state)) {
            $column->exportable((bool) $state['exportable']);
        }
    }
}
