<?php

namespace Chikara;

use Chikara\Entities\EntityBlueprintAttribute;
use Chikara\Form\Field;

abstract class EntityShow extends EntityContext
{
    /**
     * @return list<EntityBlueprintAttribute>
     */
    abstract public function scheme(): array;

    /**
     * Gli stessi attributi del form di creazione, in sola lettura.
     *
     * @return list<Field>
     */
    public function fields(): array
    {
        $fields = [];

        foreach ($this->formAttributes($this->scheme()) as $attribute) {
            $fields[] = $this->readOnlyField($attribute);
        }

        return $fields;
    }

    private function readOnlyField(EntityBlueprintAttribute $attribute): Field
    {
        $label = $attribute->field()->caption();
        $type = $attribute->field()->type();

        $field = match ($type) {
            'boolean' => Field::boolean($attribute->name, $label),
            'date' => Field::date($attribute->name, $label),
            'money' => Field::money($attribute->name, $label),
            'select' => Field::select($attribute->name, $label),
            default => new Field($attribute->name, $label, $type),
        };

        $field->hint($attribute->field()->hint);
        $field->disabled();

        return $field;
    }
}
