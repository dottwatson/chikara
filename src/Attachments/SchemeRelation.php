<?php

namespace Chikara\Attachments;

use Chikara\Entities\EntityBlueprintAttribute;
use InvalidArgumentException;

/**
 * belongsTo field while its onDelete rule is still being declared.
 *
 * nullable() is the same flag the entity form already uses. onDelete() accepts only restrict
 * and nullify. A missing rule, and nullify on a required field, are rejected when the scheme
 * is finished, after nullable() has been applied.
 */
final class SchemeRelation
{
    public function __construct(
        private AttachmentScheme $scheme,
        private EntityBlueprintAttribute $attribute,
    ) {}

    /**
     * Mark the relation optional.
     *
     * @param  bool  $value  True, the default, allows an empty value.
     */
    public function nullable(bool $value = true): self
    {
        $this->attribute->nullable($value);

        return $this;
    }

    /**
     * Store how a definitive delete of the related row treats this field.
     *
     * @param  string  $action  restrict or nullify. Any other value throws InvalidArgumentException.
     * @return EntityBlueprintAttribute The field, so the caller can keep configuring it.
     */
    public function onDelete(string $action): EntityBlueprintAttribute
    {
        if (! in_array($action, ['restrict', 'nullify'], true)) {
            throw new InvalidArgumentException("onDelete di [{$this->attribute->name}] non è restrict o nullify.");
        }

        $this->scheme->rememberDelete($this->attribute->name, $action);

        return $this->attribute;
    }
}
