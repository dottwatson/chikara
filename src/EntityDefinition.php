<?php

namespace Chikara;

use Chikara\Entities\DefinitionRegistry;
use Chikara\Entities\EntityBlueprint;
use Chikara\Http\Entities\Screens;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use InvalidArgumentException;

/**
 * An entity's data: the model, the blueprint, and the link to its operation classes.
 *
 * There are no permissions and no titles here. scheme() describes the attributes. $model is the
 * Eloquent class. $label is the column used as the text of relation fields. scopeRecords() narrows
 * which records are reachable, in the list and by id. slug() asks the Screen that exposes this
 * class. A definition with no Screen, such as an embedded list, overrides slug(). isSoftDelete()
 * is true only when the model uses the SoftDeletes trait. The deleted_at column alone is not
 * enough. get*Definition() instantiates Index, Create, Edit, Delete, or Show in the same namespace
 * and passes this definition in.
 */
abstract class EntityDefinition
{
    public static ?string $model = null;

    /**
     * Model column used as the text of relation fields.
     */
    public static ?string $label = null;

    /**
     * Describe the attributes of this entity.
     *
     * @return EntityBlueprint The blueprint built by the concrete definition.
     */
    abstract public function scheme(): EntityBlueprint;

    /**
     * Narrow the records reachable in the list and by id. The default does nothing.
     *
     * @param  Builder  $query  Query of this entity's model. The method adds constraints to it.
     */
    public function scopeRecords(Builder $query): void {}

    /**
     * Return the registered definition of a model, when this class is that definition.
     *
     * @param  string  $model  Eloquent model class name.
     * @return static|null The definition instance, or null when the model has none or it is a different definition class.
     */
    public static function findForModel(string $model): ?static
    {
        $definition = app(DefinitionRegistry::class)->find($model);

        if (! $definition instanceof static) {
            return null;
        }

        return $definition;
    }

    /**
     * Return the registered definition of a model.
     *
     * @param  string  $model  Eloquent model class name.
     * @return static The definition instance. Throws InvalidArgumentException when the model has no registered definition of this class.
     */
    public static function forModel(string $model): static
    {
        return self::findForModel($model)
            ?? throw new InvalidArgumentException($model.' non ha una definizione registrata.');
    }

    /**
     * Return the relation label column.
     *
     * @return string The $label column name. Throws InvalidArgumentException when it is missing or empty.
     */
    public function labelColumn(): string
    {
        $label = static::$label;

        if (! is_string($label) || $label === '') {
            throw new InvalidArgumentException(static::class.' non indica la colonna etichetta.');
        }

        return $label;
    }

    /**
     * Return the slug of the chikara.{slug}.* routes.
     *
     * The slug comes from the Screen that exposes this definition. A definition with no Screen
     * declares the slug by overriding this method.
     *
     * @return string The screen slug. Throws InvalidArgumentException when no Screen exposes this class and the method was not overridden.
     */
    public function slug(): string
    {
        $screen = Screens::forDefinition(static::class);

        if ($screen === null) {
            throw new InvalidArgumentException(static::class.' non ha una Screen: dichiara slug().');
        }

        return $screen::slug();
    }

    /**
     * Return the database table of the model.
     *
     * @return string The Eloquent table name.
     */
    public function table(): string
    {
        $model = $this->getModel();

        return (new $model)->getTable();
    }

    /**
     * Return the Eloquent class stored in $model.
     *
     * @return class-string<Model> The model class. Throws InvalidArgumentException when $model is missing or is not an Eloquent model.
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
     * Attachment slots declared by this entity.
     *
     * The default is none, so an existing definition does not open a draft. A subclass returns
     * the class names. attachmentTypes() checks that each class belongs to this model.
     *
     * @return list<class-string<EntityAttachment>>
     */
    public function attachments(): array
    {
        return [];
    }

    /**
     * Resolve the declared slots and reject a class that does not belong to this model.
     *
     * @return list<class-string<EntityAttachment>> The same classes attachments() returned. A class that is not an attachment, or whose entity() is not this model, throws InvalidArgumentException.
     */
    public function attachmentTypes(): array
    {
        $classes = $this->attachments();

        if (! is_array($classes) || ! array_is_list($classes)) {
            throw new InvalidArgumentException(static::class.' non dichiara un elenco di allegati.');
        }

        $resolved = [];

        foreach ($classes as $class) {
            if (! is_string($class) || ! is_a($class, EntityAttachment::class, true)) {
                throw new InvalidArgumentException(static::class.' dichiara un allegato che non è una classe.');
            }

            $attachment = new $class;

            if ($attachment->entity() !== $this->getModel()) {
                throw new InvalidArgumentException($class.' non appartiene a '.$this->getModel().'.');
            }

            $attachment->assertDeclared();
            $resolved[] = $class;
        }

        return $resolved;
    }

    /**
     * Report whether the model uses the SoftDeletes trait.
     *
     * @return bool True only when the trait is used. A deleted_at column without the trait is false.
     */
    public function isSoftDelete(): bool
    {
        return in_array(SoftDeletes::class, class_uses_recursive($this->getModel()), true);
    }

    /**
     * Instantiate the Index class in this definition's namespace.
     *
     * @return EntityIndex The index context. Throws when the class is missing or does not extend EntityIndex.
     */
    public function getIndexDefinition(): EntityIndex
    {
        $context = $this->context('Index', EntityIndex::class);

        if (! $context instanceof EntityIndex) {
            throw new InvalidArgumentException($context::class.' deve estendere '.EntityIndex::class.'.');
        }

        return $context;
    }

    /**
     * Instantiate the Create class in this definition's namespace.
     *
     * @return EntityCreate The create context. Throws when the class is missing or does not extend EntityCreate.
     */
    public function getCreateDefinition(): EntityCreate
    {
        $context = $this->context('Create', EntityCreate::class);

        if (! $context instanceof EntityCreate) {
            throw new InvalidArgumentException($context::class.' deve estendere '.EntityCreate::class.'.');
        }

        return $context;
    }

    /**
     * Instantiate the Edit class in this definition's namespace.
     *
     * @return EntityEdit The edit context. Throws when the class is missing or does not extend EntityEdit.
     */
    public function getEditDefinition(): EntityEdit
    {
        $context = $this->context('Edit', EntityEdit::class);

        if (! $context instanceof EntityEdit) {
            throw new InvalidArgumentException($context::class.' deve estendere '.EntityEdit::class.'.');
        }

        return $context;
    }

    /**
     * Instantiate the Delete class in this definition's namespace.
     *
     * @return EntityDelete The delete context. Throws when the class is missing or does not extend EntityDelete.
     */
    public function getDeleteDefinition(): EntityDelete
    {
        $context = $this->context('Delete', EntityDelete::class);

        if (! $context instanceof EntityDelete) {
            throw new InvalidArgumentException($context::class.' deve estendere '.EntityDelete::class.'.');
        }

        return $context;
    }

    /**
     * Instantiate the Show class in this definition's namespace.
     *
     * @return EntityShow The show context. Throws when the class is missing or does not extend EntityShow.
     */
    public function getShowDefinition(): EntityShow
    {
        $context = $this->context('Show', EntityShow::class);

        if (! $context instanceof EntityShow) {
            throw new InvalidArgumentException($context::class.' deve estendere '.EntityShow::class.'.');
        }

        return $context;
    }

    /**
     * Instantiate one operation class next to this definition.
     *
     * @param  string  $name  Class short name: Index, Create, Edit, Delete, or Show.
     * @param  string  $expected  Class the operation must extend.
     * @return EntityContext The operation instance, constructed with this definition. Throws when the class is missing, has the wrong parent, or is not an EntityContext.
     */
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

        $context = app()->make($class, ['definition' => $this]);

        if (! $context instanceof EntityContext) {
            throw new InvalidArgumentException($class.' deve estendere '.EntityContext::class.'.');
        }

        return $context;
    }
}
