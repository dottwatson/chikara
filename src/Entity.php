<?php

namespace Chikara;

use Chikara\Actions\ActionGroup;
use Chikara\Entities\Column;
use Chikara\Entities\Crud;
use Chikara\Entities\Data;
use Chikara\Entities\Definition;
use Chikara\Entities\Filter;
use Chikara\Entities\Filters;
use Chikara\Entities\Form;
use Chikara\Entities\FormOperation;
use Chikara\Entities\Listing;
use Chikara\Entities\Relations;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

abstract class Entity
{
    protected string $singular;

    protected string $plural;

    /**
     * @return class-string<Model>
     */
    abstract public static function model(): string;

    abstract public function data(Data $data): void;

    public function table(): string
    {
        $model = $this->modelClass();

        if (! is_a($model, Model::class, true)) {
            throw new InvalidArgumentException('model() deve restituire una classe Eloquent.');
        }

        return (new $model)->getTable();
    }

    public function list(Listing $list): void {}

    public function order(Listing $list): void {}

    public function listFilters(Filters $filters): void {}

    public function form(Form $form): void {}

    public function relations(Relations $relations): void {}

    public function crud(Crud $crud): void {}

    public function actionGroup(): ActionGroup
    {
        return new ActionGroup;
    }

    public function actions(ActionGroup $actions): void {}

    public function listQuery(Builder $query): void {}

    public function definition(): Definition
    {
        if ($this->singular === '' || $this->plural === '') {
            throw new InvalidArgumentException('Il nome singolare e plurale dell\'entity non possono essere vuoti.');
        }

        $data = new Data;
        $this->data($data);

        $form = new Form(
            operation: FormOperation::Create,
            action: '/',
            method: 'POST',
            attributes: [],
        );
        $this->form($form);

        $listing = new Listing($data);
        $this->list($listing);
        $this->order($listing);

        $filters = new Filters($data);
        $this->listFilters($filters);

        $relations = new Relations($data);
        $this->relations($relations);

        $crud = new Crud;
        $this->crud($crud);

        return new Definition($data, $listing, $filters, $form, $relations, $crud);
    }

    /**
     * Dichiarazione grezza, non la vista di un utente. render, logic e listQuery restano Closure.
     *
     * @return array{
     *     model: class-string<Model>,
     *     singular: string,
     *     plural: string,
     *     attributes: list<array<string, mixed>>,
     *     list: array{order: list<string>, columns: array<string, array<string, mixed>>, custom: list<array<string, mixed>>},
     *     filters: array<string, array<string, mixed>>,
     *     form: array<string, array<string, mixed>>,
     *     relations: list<array{name: string, model: string}>,
     *     crud: array{list: ?string, read: ?string, create: ?string, update: ?string, delete: ?string, export: ?string},
     *     listQuery: Closure(Builder): void
     * }
     */
    public function toArray(): array
    {
        $definition = $this->definition();

        return [
            'model' => $this->modelClass(),
            'singular' => $this->singular,
            'plural' => $this->plural,
            'attributes' => $this->attributeArrays($definition->data),
            'list' => $this->listArray($definition),
            'filters' => $this->filterArrays($definition->filters),
            'form' => [],
            'relations' => [],
            'crud' => [
                'list' => $definition->crud->listAbility,
                'read' => $definition->crud->readAbility,
                'create' => $definition->crud->createAbility,
                'update' => $definition->crud->updateAbility,
                'delete' => $definition->crud->deleteAbility,
                'export' => $definition->crud->exportAbility,
            ],
            'listQuery' => $this->exportedListQuery(),
        ];
    }

    /**
     * @return class-string<Model>
     */
    public function modelClass(): string
    {
        return static::model();
    }

    /**
     * @return Closure(Builder): void
     */
    protected function exportedListQuery(): Closure
    {
        return function (Builder $query): void {
            $this->listQuery($query);
        };
    }

    /**
     * @return list<array<string, mixed>>
     */
    protected function attributeArrays(Data $data): array
    {
        $attributes = [];

        foreach ($data->all() as $attribute) {
            $attributes[] = [
                'name' => $attribute->name,
                'type' => $attribute->type->name,
                'length' => $attribute->length,
                'precision' => $attribute->precision,
                'scale' => $attribute->scale,
                'nullable' => $attribute->nullable,
                'hasDefault' => $attribute->hasDefault,
                'default' => $attribute->default,
                'listable' => $attribute->listable,
                'form' => $attribute->onForm,
                'api' => $attribute->api,
                'manageable' => $attribute->manageable,
                'cast' => $attribute->explicitCast,
                'label' => $attribute->label,
                'hint' => $attribute->hint,
                'rules' => $attribute->extraRules,
                'relation' => $attribute->relation,
                'relatedModel' => $attribute->relatedModel,
                'see' => $attribute->seeAbility,
                'manage' => $attribute->manageAbility,
            ];
        }

        return $attributes;
    }

    /**
     * @return array{order: list<string>, columns: array<string, array<string, mixed>>, custom: list<array<string, mixed>>}
     */
    protected function listArray(Definition $definition): array
    {
        $columns = [];

        foreach ($definition->data->all() as $attribute) {
            if (! $attribute->listable) {
                continue;
            }

            $column = $definition->listing->column($attribute->name);

            if ($column === null) {
                continue;
            }

            $columns[$attribute->name] = $this->columnArray($column);
        }

        $custom = [];

        foreach ($definition->listing->columns() as $column) {
            if ($column->attribute() !== null) {
                continue;
            }

            $custom[] = ['name' => $column->name] + $this->columnArray($column);
        }

        return [
            'order' => $definition->listing->orderNames(),
            'columns' => $columns,
            'custom' => $custom,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function columnArray(Column $column): array
    {
        $exported = [
            'label' => $column->label,
        ];

        if ($column->seeSpecified()) {
            $exported['see'] = $column->seeAbility;
        }

        $render = $column->resolvedRender();

        if ($render instanceof Closure) {
            $exported['render'] = $render;
        }

        $exported['editor'] = $column->resolvedEditor();
        $exported['searchable'] = $column->searchable;
        $exported['orderable'] = $column->orderable;
        $exported['hidden'] = $column->hidden;
        $exported['exportable'] = $column->exportable;
        $exported['align'] = $column->align;

        $orderLogic = $column->resolvedOrderLogic();

        if ($orderLogic instanceof Closure) {
            $exported['orderLogic'] = $orderLogic;
        }

        return $exported;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    protected function filterArrays(Filters $filters): array
    {
        $exported = [];

        foreach ($filters->filters() as $filter) {
            $entry = $this->filterArray($filter);

            if ($entry === []) {
                continue;
            }

            $exported[$filter->attribute()->name] = $entry;
        }

        return $exported;
    }

    /**
     * @return array<string, mixed>
     */
    private function filterArray(Filter $filter): array
    {
        $entry = [];

        if ($filter->type !== null) {
            $entry['type'] = $filter->type;
        }

        if ($filter->label !== null) {
            $entry['label'] = $filter->label;
        }

        if ($filter->options !== null) {
            $entry['options'] = $filter->options;
        }

        return $entry;
    }
}
