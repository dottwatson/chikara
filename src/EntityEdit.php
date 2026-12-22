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
 * Edit form and update of an existing record.
 *
 * scheme() lists the editable attributes. buildForm() posts to chikara.{slug}.update with PUT and
 * loads the row. persist() validates and updates that row. A single list cell is saved through
 * writeAttribute() on the same attributes. This class does not authorize: the controller separates
 * edit, which opens the form, from update, which saves.
 */
abstract class EntityEdit extends EntityContext
{
    use PersistsModel;

    /**
     * List the attributes of the edit form.
     *
     * @return list<EntityBlueprintAttribute> Editable attributes, in form order.
     */
    abstract public function scheme(): array;

    /**
     * Build the edit form for one row.
     *
     * @param  string  $id  Primary key of the row. It is loaded with find() and placed on the form.
     * @return Form A PUT form aimed at the update route.
     */
    public function buildForm(string $id): Form
    {
        $model = $this->find($id);

        return new Form(
            operation: FormOperation::Update,
            action: route($this->routeName('update'), ['id' => $id]),
            method: 'PUT',
            attributes: $this->withRelationUrls($this->formAttributes($this->scheme())),
            layout: $this->boundLayout(),
            model: $model,
            returns: $this->formReturns($id),
            view: $this->formView(),
            attachmentDraft: $this->attachmentDraft('edit', $model),
        );
    }

    /**
     * Validate the request and update the row.
     *
     * @param  Request  $request  Submitted form. The return URL is checked before validation.
     * @param  string  $id  Primary key of the row to update.
     * @return RedirectResponse Redirect after a saved row, with the saved message. Validation and fragment checks throw instead of returning.
     */
    public function persist(Request $request, string $id): RedirectResponse
    {
        $this->bindSignWith();
        $this->guardReturn($request);

        $model = $this->find($id);

        try {
            $validated = $this->validateAttributes($request, $this->formAttributes($this->scheme()), $model);
        } catch (ValidationException $exception) {
            if (Fragment::requested($request)) {
                throw new HttpResponseException(Fragment::invalid($request, $this->definition(), 'update', $id, $exception));
            }

            throw $exception;
        }

        if (Fragment::checking($request)) {
            throw new HttpResponseException(Fragment::valid());
        }

        $this->writeModel($model, $validated, $request, true);

        if (Fragment::requested($request)) {
            throw new HttpResponseException(Fragment::succeeded($request));
        }

        return $this->redirectTo($request, __('chikara::chikara.saved'), $model);
    }

    /**
     * URLs the form can send the user back to.
     *
     * A key is included only when that route is registered.
     *
     * @param  string  $id  Primary key used in the stay URL.
     * @return array<string, string> Present keys among index, stay, and create.
     */
    protected function formReturns(string $id): array
    {
        $returns = [];
        $index = $this->registeredRoute('index');
        $stay = $this->registeredRoute('edit', ['id' => $id]);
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
