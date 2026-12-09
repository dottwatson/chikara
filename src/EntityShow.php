<?php

namespace Chikara;

use Chikara\Entities\EntityBlueprintAttribute;
use Chikara\Form\Field;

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
     * Build one disabled field from an attribute.
     *
     * @param  EntityBlueprintAttribute  $attribute  Source of the name, caption, type, and hint.
     * @return Field A boolean, date, decimal, money, select, or generic field, marked disabled.
     */
    private function readOnlyField(EntityBlueprintAttribute $attribute): Field
    {
        $label = $attribute->field()->caption();
        $type = $attribute->field()->type();

        $field = match ($type) {
            'boolean' => Field::boolean($attribute->name, $label),
            'date' => Field::date($attribute->name, $label),
            'decimal' => Field::decimal($attribute->name, $label),
            'money' => Field::money($attribute->name, $label),
            'select' => Field::select($attribute->name, $label),
            default => new Field($attribute->name, $label, $type),
        };

        $field->hint($attribute->field()->hint);
        $field->disabled();

        return $field;
    }
}
