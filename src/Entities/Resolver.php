<?php

namespace Chikara\Entities;

use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

final class Resolver
{
    /**
     * @param  class-string<Model>  $model
     * @param  Closure(Builder): void  $constrain
     */
    public function resolve(
        string $table,
        string $singular,
        string $plural,
        Data $data,
        Listing $listing,
        Filters $filters,
        Form $form,
        Relations $relations,
        Crud $crud,
        AbilityChecker $access,
        string $model,
        Closure $constrain,
    ): Resolved {
        $canList = $this->allows($crud->listAbility, $access);
        $canRead = $this->allows($crud->readAbility, $access);
        $canCreate = $this->allows($crud->createAbility, $access);
        $canUpdate = $this->allows($crud->updateAbility, $access);
        $canDelete = $this->allows($crud->deleteAbility, $access);
        $canExport = $this->allows($crud->exportAbility, $access);

        $rules = [];
        $casts = [];
        $show = [];
        $apiRead = [];
        $apiCreate = [];
        $apiUpdate = [];
        $createForm = [];
        $updateForm = [];
        $belongsTo = [];

        foreach ($data->all() as $attribute) {
            $casts[$attribute->name] = $attribute->castName();

            if ($attribute->manageable) {
                $rules[$attribute->name] = $attribute->rules();
            }

            if ($attribute->relation !== null && $attribute->relatedModel !== null) {
                $belongsTo[] = new RelationLink($attribute->relation, $attribute->relatedModel);
            }

            $see = $this->allows($attribute->seeAbility, $access);
            $manage = $attribute->manageable && $this->allows($attribute->manageAbility, $access);

            if ($see && $canRead) {
                $show[] = $attribute->name;

                if ($attribute->api) {
                    $apiRead[] = $attribute->name;
                }
            }

            if ($manage && $attribute->api && $canCreate) {
                $apiCreate[] = $attribute->name;
            }

            if ($manage && $attribute->api && $canUpdate) {
                $apiUpdate[] = $attribute->name;
            }

            if ($attribute->onForm && $manage && $canCreate) {
                $createForm[] = $this->formField($attribute, $form, true);
            }

            if ($attribute->onForm && $manage && $canUpdate) {
                $updateForm[] = $this->formField($attribute, $form, true);
            } elseif ($attribute->onForm && $see) {
                $updateForm[] = $this->formField($attribute, $form, false);
            }
        }

        $listed = $this->listColumns($listing, $access, $canList, $canUpdate);

        return new Resolved(
            table: $table,
            singular: $singular,
            plural: $plural,
            rules: $rules,
            casts: $casts,
            listColumns: $listed['columns'],
            createForm: $createForm,
            updateForm: $updateForm,
            filters: $this->filters($filters, $access),
            show: $show,
            apiRead: $apiRead,
            apiCreate: $apiCreate,
            apiUpdate: $apiUpdate,
            belongsTo: $belongsTo,
            hasMany: $relations->all(),
            operations: new Operations($canList, $canRead, $canCreate, $canUpdate, $canDelete, $canExport),
            model: $model,
            with: $listed['with'],
            constrain: $constrain,
        );
    }

    /**
     * @return array{columns: list<ListColumn>, with: list<string>}
     */
    private function listColumns(Listing $listing, AbilityChecker $access, bool $canList, bool $canUpdate): array
    {
        if (! $canList) {
            return ['columns' => [], 'with' => []];
        }

        $columns = [];
        $with = [];
        $seen = [];

        foreach ($listing->columns() as $column) {
            if (! $this->allows($column->resolvedSee(), $access)) {
                continue;
            }

            $attribute = $column->attribute();
            $inline = $attribute !== null
                && $attribute->manageable
                && $this->allows($attribute->manageAbility, $access)
                && $canUpdate;

            $columns[] = new ListColumn($column->name, $inline, $column->resolvedLabel());

            $relation = $attribute?->relation;

            if ($relation !== null && ! isset($seen[$relation])) {
                $seen[$relation] = true;
                $with[] = $relation;
            }
        }

        return ['columns' => $columns, 'with' => $with];
    }

    private function formField(Attribute $attribute, Form $form, bool $input): FormField
    {
        $field = $form->field($attribute->name);

        if ($field === null) {
            throw new InvalidArgumentException("Il campo [{$attribute->name}] non è nel form.");
        }

        return new FormField(
            $attribute->name,
            $input,
            $field->resolvedLabel(),
            $field->resolvedHint(),
            $field->resolvedType(),
            $field->resolvedOptions(),
        );
    }

    /**
     * @return list<ResolvedFilter>
     */
    private function filters(Filters $filters, AbilityChecker $access): array
    {
        $resolved = [];

        foreach ($filters->filters() as $filter) {
            $attribute = $filter->attribute();
            $type = $filter->resolvedType();

            if ($type === 'relation' && ($attribute->relation === null || $attribute->relatedModel === null)) {
                throw new InvalidArgumentException("Il foreignId [{$attribute->name}] richiede belongsTo.");
            }

            if (! $this->allows($attribute->seeAbility, $access)) {
                continue;
            }

            $resolved[] = new ResolvedFilter(
                $attribute->name,
                $type,
                $filter->resolvedOptions(),
                $filter->resolvedLabel(),
                $filter->resolvedLogic(),
            );
        }

        return $resolved;
    }

    private function allows(?string $ability, AbilityChecker $access): bool
    {
        if ($ability === null) {
            return true;
        }

        return $access->allows($ability);
    }
}
