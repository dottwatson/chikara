<?php

namespace Chikara;

use Chikara\Entities\EntityBlueprintAttribute;
use Chikara\Entities\Form;
use Chikara\Entities\FormOperation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

abstract class EntityCreate extends EntityContext
{
    /**
     * @return list<EntityBlueprintAttribute>
     */
    abstract public function scheme(): array;

    public function buildForm(): Form
    {
        return new Form(
            operation: FormOperation::Create,
            action: route($this->routeName('store')),
            method: 'POST',
            attributes: $this->withRelationUrls($this->formAttributes($this->scheme())),
            layout: $this->layout(),
            returns: $this->formReturns(),
            view: $this->formView(),
        );
    }

    public function persist(Request $request): RedirectResponse
    {
        $this->guardReturn($request);

        $model = $this->newModel();
        $model->fill($this->validateAttributes($request, $this->formAttributes($this->scheme())));
        $model->save();

        return $this->redirectTo($request, __('chikara::chikara.saved'), $model);
    }

    /**
     * @return array<string, string>
     */
    protected function formReturns(): array
    {
        return [
            'index' => route($this->routeName('index')),
            'stay' => route($this->routeName('edit'), ['id' => '__ID__']),
            'create' => route($this->routeName('create')),
        ];
    }
}
