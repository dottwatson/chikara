<?php

namespace Chikara\Entities;

use Illuminate\Database\Eloquent\Model;

/**
 * A rendered entity form: operation, target, fields, and layout.
 *
 * $operation is Create or Update. $action is the form URL and $method is the HTTP verb.
 * $attributes are the fields. $layout is optional; without it the fields are placed in scheme
 * order. $model is the row being edited, or null on create. $returns are extra hidden values.
 * $view defaults to chikara::form.
 */
final class Form
{
    /**
     * Store one form ready to render.
     *
     * @param  FormOperation  $operation  Create or Update.
     * @param  string  $action  Form action URL.
     * @param  string  $method  HTTP verb of the form.
     * @param  list<EntityBlueprintAttribute>  $attributes  Fields, in scheme order.
     * @param  FormLayout|null  $layout  Explicit layout. Null builds a layout from the attribute names.
     * @param  Model|null  $model  Row being edited. Null on create.
     * @param  array<string, string>  $returns  Extra values posted back with the form.
     * @param  string  $view  Blade view that renders the form. Defaults to chikara::form.
     * @return void
     */
    public function __construct(
        public FormOperation $operation,
        public string $action,
        public string $method,
        public array $attributes,
        public ?FormLayout $layout = null,
        public ?Model $model = null,
        public array $returns = [],
        public string $view = 'chikara::form',
        public ?string $attachmentDraft = null,
    ) {}

    /**
     * Choose the form encoding from the fields.
     *
     * @return string|null "multipart/form-data" when any field is a file, otherwise null.
     */
    public function enctype(): ?string
    {
        foreach ($this->attributes as $attribute) {
            if ($attribute->field()->type() === 'file') {
                return 'multipart/form-data';
            }
        }

        return null;
    }

    /**
     * Return the Blade view that renders one field.
     *
     * @param  EntityBlueprintAttribute  $attribute  The field whose view is needed.
     * @return string The view name from the attribute field.
     */
    public function fieldView(EntityBlueprintAttribute $attribute): string
    {
        return $attribute->field()->view();
    }

    /**
     * Resolve the layout and place every attribute on it.
     *
     * @return FormLayout The given layout, or one built from the attribute names, after placed() has received the attributes.
     */
    public function tree(): FormLayout
    {
        $layout = $this->layout ?? FormLayout::build(...array_map(
            fn (EntityBlueprintAttribute $attribute): string => $attribute->name,
            array_values($this->attributes),
        ));

        return $layout->placed($this->attributes);
    }
}
