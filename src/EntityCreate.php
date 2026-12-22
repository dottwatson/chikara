<?php

namespace Chikara;

use Chikara\Concerns\PersistsModel;
use Chikara\Embed\Fragment;
use Chikara\Entities\EntityBlueprintAttribute;
use Chikara\Entities\Form;
use Chikara\Entities\FormOperation;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Create form and insert of one record.
 *
 * scheme() lists the form attributes from the definition blueprint. buildForm() prepares a Form
 * that posts to chikara.{slug}.store. persist() validates those attributes, writes a new model,
 * and redirects. It does not authorize: the controller calls the create and store checks. A
 * fragment request returns the fragment response instead of a redirect.
 */
abstract class EntityCreate extends EntityContext
{
    use PersistsModel;

    /**
     * List the attributes of the create form.
     *
     * @return list<EntityBlueprintAttribute> Attributes taken from the definition blueprint, in form order.
     */
    abstract public function scheme(): array;

    /**
     * Build the empty create form.
     *
     * @return Form A POST form aimed at the store route, with relation URLs, the layout, and the return URLs.
     */
    public function buildForm(): Form
    {
        return new Form(
            operation: FormOperation::Create,
            action: route($this->routeName('store')),
            method: 'POST',
            attributes: $this->withRelationUrls($this->formAttributes($this->scheme())),
            layout: $this->boundLayout(),
            returns: $this->formReturns(),
            view: $this->formView(),
            attachmentDraft: $this->attachmentDraft('create'),
        );
    }

    /**
     * Validate the request and insert the row.
     *
     * @param  Request  $request  Submitted form. The return URL is checked before validation. A fragment request gets a fragment response instead of a redirect.
     * @return RedirectResponse Redirect after a saved row, with the saved message. Validation and fragment checks throw instead of returning.
     */
    public function persist(Request $request): RedirectResponse
    {
        $this->bindSignWith();
        $this->guardReturn($request);

        try {
            $validated = $this->validateAttributes($request, $this->formAttributes($this->scheme()));
        } catch (ValidationException $exception) {
            if (Fragment::requested($request)) {
                throw new HttpResponseException(Fragment::invalid($request, $this->definition(), 'create', null, $exception));
            }

            throw $exception;
        }

        if (Fragment::checking($request)) {
            throw new HttpResponseException(Fragment::valid());
        }

        $model = $this->newModel();
        $this->writeModel($model, $validated, $request, true);

        if (Fragment::requested($request)) {
            throw new HttpResponseException(Fragment::succeeded($request));
        }

        return $this->redirectTo($request, __('chikara::chikara.saved'), $model);
    }

    /**
     * URLs the form can send the user back to.
     *
     * A key is included only when that route is registered. stay still contains the __ID__ token
     * because the new id is not known yet.
     *
     * @return array<string, string> Present keys among index, stay, and create.
     */
    protected function formReturns(): array
    {
        $returns = [];
        $index = $this->registeredRoute('index');
        $stay = $this->registeredRoute('edit', ['id' => '__ID__']);
        $create = $this->registeredRoute('create');

        if (is_string($index)) {
            $returns['index'] = $index;
        }

        if (is_string($stay)) {
            $returns['stay'] = $stay;
        }

        if (is_string($create)) {
            $returns['create'] = $create;
        }

        return $returns;
    }
}
