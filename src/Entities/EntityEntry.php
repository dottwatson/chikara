<?php

namespace Chikara\Entities;

/**
 * One entity as stored in the directory.
 *
 * installed() answers whether an operation was chosen. list, show, create, update, inline, and
 * delete are the stored operations. store follows create, edit follows update, and softDelete
 * follows delete when the entry archives rows. inline does not follow update.
 */
final class EntityEntry
{
    /**
     * @param  class-string  $screen  Screen class stored for this slug.
     * @param  class-string  $model  Eloquent class stored for this slug.
     * @param  class-string|null  $definition  EntityDefinition class, or null.
     * @param  class-string|null  $listing  Hand-written list engine, or null.
     * @param  list<string>  $operations  Chosen operations: list, show, create, update, inline, delete.
     */
    public function __construct(
        public readonly string $slug,
        public readonly string $screen,
        public readonly string $model,
        public readonly ?string $definition,
        public readonly ?string $listing,
        public readonly array $operations,
        public readonly bool $softDeletes,
    ) {}

    /**
     * Report whether this entry includes the operation.
     *
     * @param  string  $operation  Gate name, for example "list", "update", or "softDelete".
     * @return bool True when the stored choice includes that operation.
     */
    public function installed(string $operation): bool
    {
        return match ($operation) {
            'list', 'show', 'create', 'update', 'inline', 'delete' => in_array($operation, $this->operations, true),
            'store' => in_array('create', $this->operations, true),
            'edit' => in_array('update', $this->operations, true),
            'softDelete' => $this->softDeletes && in_array('delete', $this->operations, true),
            default => false,
        };
    }

    /**
     * Return the chosen operations.
     *
     * @return list<string> list, show, create, update, inline, and delete, in the stored order. softDelete is not included.
     */
    public function operations(): array
    {
        return $this->operations;
    }
}
