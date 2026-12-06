<?php

namespace Chikara;

use Chikara\Entities\EntityBlueprint;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;

abstract class EntityDefinition
{
    public static ?string $model = null;

    public static ?string $singular = null;

    public static ?string $plural = null;

    public static ?string $route = null;

    /**
     * Colonna del modello usata come testo nei campi relazione.
     */
    public static ?string $label = null;

    /** @var array<class-string<Model>, class-string<static>> */
    private static array $byModel = [];

    abstract public function scheme(): EntityBlueprint;

    public static function registerModel(): void
    {
        $model = static::$model;

        if (is_string($model) && is_a($model, Model::class, true)) {
            self::$byModel[$model] = static::class;
        }
    }

    public static function findForModel(string $model): ?static
    {
        $class = self::$byModel[$model] ?? null;

        if (! is_string($class) || ! is_a($class, self::class, true)) {
            return null;
        }

        return new $class;
    }

    public static function forModel(string $model): static
    {
        return self::findForModel($model)
            ?? throw new InvalidArgumentException($model.' non ha una definizione registrata.');
    }

    public function labelColumn(): string
    {
        $label = static::$label;

        if (! is_string($label) || $label === '') {
            throw new InvalidArgumentException(static::class.' non indica la colonna etichetta.');
        }

        return $label;
    }

    public function table(): string
    {
        $model = $this->getModel();

        return (new $model)->getTable();
    }

    /**
     * @return class-string<Model>
     */
    public function getModel(): string
    {
        $model = static::$model;

        if (! is_string($model) || ! is_a($model, Model::class, true)) {
            throw new InvalidArgumentException('model deve essere una classe Eloquent.');
        }

        return $model;
    }

    /**
     * Senza override, il soft delete c'è se la tabella del modello ha deleted_at.
     */
    public function isSoftDelete(): bool
    {
        $class = $this->getModel();
        $model = new $class;

        return Schema::hasColumn($model->getTable(), 'deleted_at');
    }

    public function getIndexDefinition(): EntityContext
    {
        return $this->context('Index', EntityContext::class);
    }

    public function getCreateDefinition(): EntityCreate
    {
        $context = $this->context('Create', EntityCreate::class);

        if (! $context instanceof EntityCreate) {
            throw new InvalidArgumentException($context::class.' deve estendere '.EntityCreate::class.'.');
        }

        return $context;
    }

    public function getEditDefinition(): EntityUpdate
    {
        $context = $this->context('Update', EntityUpdate::class);

        if (! $context instanceof EntityUpdate) {
            throw new InvalidArgumentException($context::class.' deve estendere '.EntityUpdate::class.'.');
        }

        return $context;
    }

    public function getDeleteDefinition(): EntityDelete
    {
        $context = $this->context('Delete', EntityDelete::class);

        if (! $context instanceof EntityDelete) {
            throw new InvalidArgumentException($context::class.' deve estendere '.EntityDelete::class.'.');
        }

        return $context;
    }

    public function getShowDefinition(): EntityShow
    {
        $context = $this->context('Show', EntityShow::class);

        if (! $context instanceof EntityShow) {
            throw new InvalidArgumentException($context::class.' deve estendere '.EntityShow::class.'.');
        }

        return $context;
    }

    private function context(string $name, string $expected): EntityContext
    {
        $separator = strrpos(static::class, '\\');

        if ($separator === false) {
            throw new InvalidArgumentException(static::class.' non ha un namespace.');
        }

        $class = substr(static::class, 0, $separator).'\\'.$name;

        if (! class_exists($class)) {
            throw new InvalidArgumentException($class.' non esiste.');
        }

        if (! is_subclass_of($class, $expected)) {
            throw new InvalidArgumentException($class.' deve estendere '.$expected.'.');
        }

        $context = new $class($this);

        if (! $context instanceof EntityContext) {
            throw new InvalidArgumentException($class.' deve estendere '.EntityContext::class.'.');
        }

        return $context;
    }
}
