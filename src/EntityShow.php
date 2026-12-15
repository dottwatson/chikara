<?php

namespace Chikara;

use Chikara\Attachments\AttachmentBoard;
use Chikara\Entities\EntityBlueprintAttribute;
use Chikara\Entities\FormLayout;
use Chikara\Form\Field;
use Illuminate\Database\Eloquent\Model;

/**
 * Read-only detail of one record.
 *
 * scheme() lists the attributes to show. fields() turns them into disabled Fields. The view prints
 * the display value, not an editable control. This class does not authorize.
 */
abstract class EntityShow extends EntityContext
{
    /**
     * List the attributes shown on the detail page.
     *
     * @return list<EntityBlueprintAttribute> Attributes in display order.
     */
    abstract public function scheme(): array;

    /**
     * Turn the scheme into disabled fields.
     *
     * @return list<Field> One disabled field per scheme attribute, using the attribute field type and hint.
     */
    public function fields(): array
    {
        $fields = [];

        foreach ($this->formAttributes($this->scheme()) as $attribute) {
            $fields[] = $this->readOnlyField($attribute);
        }

        return $fields;
    }

    /**
     * Read-only boards for the detail page.
     *
     * A layout contributes its attachment nodes. With no layout, every declared slot is shown.
     * No draft is opened and no folder is created.
     *
     * @param  Model  $model  Row being shown.
     * @return list<array<string, mixed>> Board payloads. Each one has the four flags set to false.
     */
    public function boards(Model $model): array
    {
        $layout = $this->layout();
        $classes = [];

        if ($layout instanceof FormLayout) {
            $layout->bind($this->definition());
            $classes = $layout->attachmentClasses();
        }

        if ($classes === [] && ! $layout instanceof FormLayout) {
            $classes = $this->definition()->attachmentTypes();
        }

        $boards = [];

        foreach ($classes as $class) {
            $boards[] = AttachmentBoard::forShow(new $class, $model);
        }

        return $boards;
    }

    /**
     * Build one disabled field from an attribute.
     *
     * @param  EntityBlueprintAttribute  $attribute  Source of the name, caption, type, and hint.
     * @return Field A boolean, date, decimal, select, or generic field, marked disabled.
     */
    private function readOnlyField(EntityBlueprintAttribute $attribute): Field
    {
        $label = $attribute->field()->caption();
        $type = $attribute->field()->type();

        $field = match ($type) {
            'boolean' => Field::boolean($attribute->name, $label),
            'date' => Field::date($attribute->name, $label),
            'decimal' => Field::decimal($attribute->name, $label),
            'select' => Field::select($attribute->name, $label),
            default => new Field($attribute->name, $label, $type),
        };

        $field->hint($attribute->field()->hint);
        $field->disabled();

        return $field;
    }
}
