<?php

namespace Chikara\Resource;

use InvalidArgumentException;

final class Resolver
{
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
    ): Resolved {
        $canList = $this->allows($crud->listAbility, $access);
        $canRead = $this->allows($crud->readAbility, $access);
        $canCreate = $this->allows($crud->createAbility, $access);
        $canUpdate = $this->allows($crud->updateAbility, $access);
        $canDelete = $this->allows($crud->deleteAbility, $access);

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

        return new Resolved(
            table: $table,
            singular: $singular,
            plural: $plural,
            rules: $rules,
            casts: $casts,
            listColumns: $this->listColumns($data, $listing, $access, $canList, $canUpdate),
            createForm: $createForm,
            updateForm: $updateForm,
            filters: $this->filters($data, $filters, $access),
            show: $show,
            apiRead: $apiRead,
            apiCreate: $apiCreate,
            apiUpdate: $apiUpdate,
            belongsTo: $belongsTo,
            hasMany: $relations->all(),
            operations: new Operations($canList, $canRead, $canCreate, $canUpdate, $canDelete),
        );
    }

    /**
     * @return list<ListColumn>
     */
    private function listColumns(Data $data, Listing $listing, AbilityChecker $access, bool $canList, bool $canUpdate): array
    {
        if (! $canList) {
            return [];
        }

        $pending = [];

        foreach ($data->all() as $attribute) {
            if (! $attribute->listable || ! $this->allows($attribute->seeAbility, $access)) {
                continue;
            }

            $pending[$attribute->name] = $attribute;
        }

        $ordered = [];

        foreach ($listing->orderNames() as $name) {
            if (! isset($pending[$name])) {
                continue;
            }

            $ordered[] = $pending[$name];
            unset($pending[$name]);
        }

        foreach ($pending as $attribute) {
            $ordered[] = $attribute;
        }

        $columns = [];

        foreach ($ordered as $attribute) {
            $manage = $attribute->manageable && $this->allows($attribute->manageAbility, $access);
            $override = $listing->overrideFor($attribute->name);
            $columns[] = new ListColumn(
                $attribute->name,
                $manage && $canUpdate,
                $override?->label ?? $attribute->resolvedLabel(),
            );
        }

        foreach ($listing->columns() as $column) {
            if (! $this->allows($column->seeAbility, $access)) {
                continue;
            }

            $columns[] = new ListColumn($column->name, false, $column->label ?? $column->name);
        }

        return $columns;
    }

    private function formField(Attribute $attribute, Form $form, bool $input): FormField
    {
        $override = $form->overrideFor($attribute->name);

        return new FormField(
            $attribute->name,
            $input,
            $override?->label ?? $attribute->resolvedLabel(),
            $override !== null && $override->hintOverridden ? $override->hint : $attribute->hint,
        );
    }

    /**
     * @return list<ResolvedFilter>
     */
    private function filters(Data $data, Filters $filters, AbilityChecker $access): array
    {
        $resolved = [];

        foreach ($data->all() as $attribute) {
            $override = $filters->overrideFor($attribute->name);
            $type = $override['type'] ?? ($attribute->listable ? $attribute->type->filterType() : null);

            if ($type === 'relation' && ($attribute->relation === null || $attribute->relatedModel === null)) {
                throw new InvalidArgumentException("Il foreignId [{$attribute->name}] richiede belongsTo.");
            }

            if ($type === null || ! $this->allows($attribute->seeAbility, $access)) {
                continue;
            }

            $options = $override['options'] ?? [];

            if ($options === [] && $type === 'relation') {
                $options = [
                    'relation' => $attribute->relation,
                    'model' => $attribute->relatedModel,
                ];
            }

            $label = $attribute->resolvedLabel();
            $optionLabel = $options['label'] ?? null;

            if (is_string($optionLabel) && $optionLabel !== '') {
                $label = $optionLabel;
            }

            $resolved[] = new ResolvedFilter($attribute->name, $type, $override !== null, $options, $label);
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
