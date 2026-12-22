<?php

namespace Chikara\Concerns;

use Chikara\Attachments\AttachmentPromoter;
use Chikara\Entities\EntityBlueprintAttribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\InputBag;

/**
 * Shared write used by create and update.
 *
 * writeModel() runs beforeSave(), fills the model, saves it, then runs afterSave(), all inside one
 * database transaction. beforeSave() and afterSave() do nothing until a form class overrides them.
 * writeAttribute() writes a single field by validating that one attribute and then calling
 * writeModel(). An empty string is stored as null.
 */
trait PersistsModel
{
    /**
     * Save the validated attributes inside a transaction.
     *
     * @param  Model  $model  The row to fill and save. On create it is a new model.
     * @param  array<string, mixed>  $attributes  Validated values, keyed by attribute name.
     * @param  Request  $request  The original request, passed through to the save hooks.
     * @param  bool  $promoteAttachments  True only when EntityCreate::persist or EntityEdit::persist is saving the form. Inline editing leaves this false and does not promote a draft.
     */
    protected function writeModel(Model $model, array $attributes, Request $request, bool $promoteAttachments = false): void
    {
        DB::transaction(function () use ($model, $attributes, $request, $promoteAttachments): void {
            $attributes = $this->beforeSave($model, $attributes, $request);

            $this->fillValidated($model, $attributes);
            $model->save();

            $this->afterSave($model, $attributes, $request);

            if ($promoteAttachments) {
                app(AttachmentPromoter::class)->promote($this->definition(), $model, $request);
            }
        });
    }

    /**
     * Validate and save one attribute.
     *
     * @param  Request  $request  The original request. A copy is validated with this attribute set to $value. On a JSON request the JSON payload is replaced too, because all() reads that payload instead of the parameter bag.
     * @param  Model  $model  The row to update.
     * @param  EntityBlueprintAttribute  $attribute  The only attribute validated and written.
     * @param  mixed  $value  Submitted value. An empty string becomes null.
     */
    public function writeAttribute(Request $request, Model $model, EntityBlueprintAttribute $attribute, mixed $value): void
    {
        $this->bindListingWith();

        if ($value === '') {
            $value = null;
        }

        $payload = array_merge($request->all(), [
            $attribute->name => $value,
        ]);
        $cell = $request->duplicate(null, $payload);

        if ($cell->isJson()) {
            $cell->setJson(new InputBag($payload));
        }

        $this->writeModel(
            $model,
            $this->validateAttributes($cell, [$attribute], $model),
            $request,
        );
    }

    /**
     * Change the attributes before the model is filled. The default returns them unchanged.
     *
     * @param  Model  $model  The row about to be saved.
     * @param  array<string, mixed>  $attributes  Validated values.
     * @param  Request  $request  The original request.
     * @return array<string, mixed> The attributes writeModel() will fill.
     */
    protected function beforeSave(Model $model, array $attributes, Request $request): array
    {
        return $attributes;
    }

    /**
     * Run after the model has been saved. The default does nothing.
     *
     * @param  Model  $model  The saved row.
     * @param  array<string, mixed>  $attributes  The attributes that were filled, after beforeSave().
     * @param  Request  $request  The original request.
     */
    protected function afterSave(Model $model, array $attributes, Request $request): void {}
}
