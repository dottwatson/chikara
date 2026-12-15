<?php

namespace Chikara\Attachments;

use Chikara\Entities\ColumnType;
use Chikara\Entities\EntityBlueprintAttribute;
use InvalidArgumentException;

/**
 * Extra metadata of one attachment slot.
 *
 * The fields are the entity-form kinds string, boolean, select (through field()), and belongsTo.
 * Date, number, file, decimal, and json are rejected when the scheme is finished.
 */
final class AttachmentScheme
{
    /** @var array<string, EntityBlueprintAttribute> */
    private array $attributes = [];

    /** @var array<string, string> */
    private array $deletes = [];

    /**
     * Add a string field.
     *
     * @param  string  $name  Meta key.
     * @param  int|null  $length  Maximum length. Null becomes 255. A value below 1 throws.
     */
    public function string(string $name, ?int $length = null): EntityBlueprintAttribute
    {
        $length ??= 255;

        if ($length < 1) {
            throw new InvalidArgumentException("La lunghezza di [{$name}] deve essere positiva.");
        }

        return $this->add(new EntityBlueprintAttribute($name, ColumnType::String, length: $length));
    }

    /**
     * Add a boolean field.
     *
     * @param  string  $name  Meta key.
     */
    public function boolean(string $name): EntityBlueprintAttribute
    {
        return $this->add(new EntityBlueprintAttribute($name, ColumnType::Boolean));
    }

    /**
     * Add a belongsTo field. onDelete() is required before the scheme is finished.
     *
     * @param  string  $name  Meta key.
     * @param  string  $related  Related model class. An empty name throws.
     */
    public function belongsTo(string $name, string $related): SchemeRelation
    {
        if ($name === '' || $related === '') {
            throw new InvalidArgumentException("La relazione belongsTo di [{$name}] è incompleta.");
        }

        $attribute = $this->add(new EntityBlueprintAttribute($name, ColumnType::ForeignId));
        $attribute->belongsTo($name, $related);

        return new SchemeRelation($this, $attribute);
    }

    /**
     * Remember a valid onDelete rule. Called by SchemeRelation.
     *
     * @param  string  $name  Meta key.
     * @param  string  $action  restrict or nullify.
     */
    public function rememberDelete(string $name, string $action): void
    {
        $this->deletes[$name] = $action;
    }

    /**
     * Return the declared fields in order.
     *
     * @return array<string, EntityBlueprintAttribute>
     */
    public function attributes(): array
    {
        return $this->attributes;
    }

    /**
     * Return the onDelete rule of a belongsTo field.
     *
     * @param  string  $name  Meta key.
     * @return string|null restrict, nullify, or null when the field has no rule.
     */
    public function onDelete(string $name): ?string
    {
        return $this->deletes[$name] ?? null;
    }

    /**
     * Reject a scheme that is not one of the allowed kinds, or a belongsTo rule that is incomplete.
     *
     * nullify on a field that does not allow an empty value throws. restrict on a nullable field
     * does not. A select without choices throws through the field.
     */
    public function finish(): void
    {
        foreach ($this->attributes as $name => $attribute) {
            $type = $attribute->field()->type();

            if ($attribute->type === ColumnType::ForeignId) {
                $action = $this->deletes[$name] ?? null;

                if ($action === null) {
                    throw new InvalidArgumentException("onDelete di [{$name}] è obbligatorio.");
                }

                if (! in_array($type, ['relation_select', 'relation_search'], true)) {
                    throw new InvalidArgumentException("Il tipo [{$type}] non è ammesso nello scheme di un allegato.");
                }

                if ($action === 'nullify' && ! $attribute->field()->allowsEmpty()) {
                    throw new InvalidArgumentException("nullify non è ammesso sul campo obbligatorio [{$name}].");
                }

                continue;
            }

            if ($attribute->type === ColumnType::String && $type === 'select') {
                $attribute->field()->choices();

                continue;
            }

            if ($attribute->type === ColumnType::String && $type === 'text') {
                continue;
            }

            if ($attribute->type === ColumnType::Boolean && $type === 'boolean') {
                continue;
            }

            throw new InvalidArgumentException("Il tipo [{$type}] non è ammesso nello scheme di un allegato.");
        }
    }

    /**
     * Store one field under its name.
     *
     * @param  EntityBlueprintAttribute  $attribute  Field to store. An empty or repeated name throws.
     */
    private function add(EntityBlueprintAttribute $attribute): EntityBlueprintAttribute
    {
        if ($attribute->name === '') {
            throw new InvalidArgumentException('Il nome del metadato è vuoto.');
        }

        if (isset($this->attributes[$attribute->name])) {
            throw new InvalidArgumentException("Il metadato [{$attribute->name}] è già definito.");
        }

        $this->attributes[$attribute->name] = $attribute;

        return $attribute;
    }
}
