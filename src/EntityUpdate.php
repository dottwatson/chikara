<?php

namespace Chikara;

use Chikara\Entities\EntityBlueprintAttribute;
use Chikara\Entities\Form;
use Chikara\Entities\FormOperation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

abstract class EntityUpdate extends EntityContext
{
    /**
     * @return list<EntityBlueprintAttribute>
     */
    abstract public function scheme(): array;

    public function buildForm(string $id): Form
    {
        return new Form(
            operation: FormOperation::Update,
            action: route($this->routeName('update'), ['id' => $id]),
            method: 'PUT',
            attributes: $this->withRelationUrls($this->formAttributes($this->scheme())),
            layout: $this->layout(),
            model: $this->find($id),
            returns: $this->formReturns($id),
            view: $this->formView(),
        );
    }

    public function persist(Request $request, string $id): RedirectResponse
    {
        $this->guardReturn($request);

        $model = $this->find($id);
        $model->fill($this->validateAttributes($request, $this->formAttributes($this->scheme())));
        $model->save();

        return $this->redirectTo($request, __('chikara::chikara.saved'), $model);
    }

    /**
     * @return array<string, string>
     */
    protected function formReturns(string $id): array
    {
        return [
            'index' => route($this->routeName('index')),
            'stay' => route($this->routeName('edit'), ['id' => $id]),
            'create' => route($this->routeName('create')),
        ];
    }
}
