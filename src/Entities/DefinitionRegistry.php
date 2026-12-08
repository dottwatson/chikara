<?php

namespace Chikara\Entities;

use Chikara\EntityDefinition;
use Chikara\Http\Entities\Screen;
use Chikara\Http\Entities\Screens;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

/**
 * Bind one Eloquent model to one EntityDefinition.
 *
 * It discovers nothing by itself. ingest() receives the Screen map and keeps one definition per
 * model. Two Screens of the same model with two different definitions throw. find() returns an
 * instance of the definition. If the registry has not been filled yet, find() first triggers
 * Screens::map(), which calls ingest().
 */
final class DefinitionRegistry
{
    /** @var array<class-string<Model>, class-string<EntityDefinition>> */
    private array $byModel = [];

    private bool $synced = false;

    /**
     * Drop the model map so the next find() discovers it again.
     */
    public function flush(): void
    {
        $this->byModel = [];
        $this->synced = false;
    }

    /**
     * Instantiate the definition bound to this model.
     *
     * @param  string  $model  Model class name.
     * @return EntityDefinition|null The definition instance, or null when this model has no definition or the bound class is not an EntityDefinition.
     */
    public function find(string $model): ?EntityDefinition
    {
        if (! $this->synced) {
            app(Screens::class)->map();
        }

        $class = $this->byModel[$model] ?? null;

        if (! is_string($class) || ! is_a($class, EntityDefinition::class, true)) {
            return null;
        }

        $definition = app()->make($class);

        return $definition instanceof EntityDefinition ? $definition : null;
    }

    /**
     * Store one definition per model from the Screen map.
     *
     * @param  array<string, class-string<Screen>>  $screens  Screen classes keyed by slug. A screen with no definition, or with a model that is not an Eloquent model, is skipped.
     * @return void Throws InvalidArgumentException when one model is already bound to a different definition.
     */
    public function ingest(array $screens): void
    {
        foreach ($screens as $screen) {
            $definition = $screen::definition();
            $model = $screen::model();

            if (! is_string($definition) || ! is_a($definition, EntityDefinition::class, true)) {
                continue;
            }

            if (! is_string($model) || ! is_a($model, Model::class, true)) {
                continue;
            }

            $registered = $this->byModel[$model] ?? null;

            if (is_string($registered) && $registered !== $definition) {
                throw new InvalidArgumentException("Il modello [{$model}] è legato a [{$registered}] e a [{$definition}].");
            }

            $this->byModel[$model] = $definition;
        }

        $this->synced = true;
    }
}
