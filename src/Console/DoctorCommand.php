<?php

namespace Chikara\Console;

use Chikara\Chikara;
use Chikara\EntityDefinition;
use Chikara\Http\Entities\Screen;
use Chikara\Http\Entities\Screens;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Route;
use Throwable;

/**
 * Artisan command chikara:doctor.
 *
 * Reports four problems: a package route from Chikara::packageRouteNames() that is missing or
 * registered more than once, an entity route that EntityRoutes::problems() rejects, a model that
 * has a deleted_at column without the SoftDeletes trait, and a Screen whose model() differs from
 * its definition $model. The command returns success only when all four lists are empty. A schema
 * lookup that throws is treated as a model without deleted_at.
 */
class DoctorCommand extends Command
{
    protected $signature = 'chikara:doctor';

    protected $description = 'Elenca i modelli con deleted_at senza SoftDeletes, le Screen con modello diverso dalla Definition, le rotte del pacchetto mancanti o duplicate e le rotte di entità non allineate alle classi';

    /**
     * Run the four checks and print every problem.
     *
     * @param  Screens  $screens  Screen map that supplies the models and the entity route checks.
     * @return int Command::SUCCESS when nothing is wrong, otherwise Command::FAILURE.
     */
    public function handle(Screens $screens): int
    {
        $broken = [];
        $mismatched = [];

        foreach ($screens->map() as $screen) {
            $definition = $screen::definition();

            if (is_string($definition) && is_a($definition, EntityDefinition::class, true) && $definition::$model !== $screen::model()) {
                $mismatched[] = $screen.': model() '.$screen::model().' ≠ '.$definition.'::$model '.(string) $definition::$model;
            }

            $model = $this->model($screen);

            if ($model === null) {
                continue;
            }

            if ($this->hasDeletedAt($model) && ! $this->usesSoftDeletes($model)) {
                $broken[] = $model::class;
            }
        }

        $screenRoutes = [];

        foreach ($screens->map() as $screen) {
            $screenRoutes = array_merge($screenRoutes, EntityRoutes::problems($screen));
        }

        $routes = $this->routeProblems();

        if ($routes !== []) {
            $this->components->error('Rotte del pacchetto mancanti o duplicate:');

            foreach ($routes as $route) {
                $this->line('  '.$route);
            }
        }

        if ($screenRoutes !== []) {
            $this->components->error('Rotte di entità non allineate alle classi:');

            foreach ($screenRoutes as $route) {
                $this->line('  '.$route);
            }
        }

        if ($broken !== []) {
            $this->components->error('Modelli con la colonna deleted_at senza il trait SoftDeletes:');

            foreach ($broken as $model) {
                $this->line('  '.$model);
            }
        }

        if ($mismatched !== []) {
            $this->components->error('Screen e Definition con modelli diversi:');

            foreach ($mismatched as $line) {
                $this->line('  '.$line);
            }
        }

        return $routes === [] && $screenRoutes === [] && $broken === [] && $mismatched === [] ? self::SUCCESS : self::FAILURE;
    }

    /**
     * Find package routes that are missing or registered more than once.
     *
     * @return list<string> One message per problem. Empty when every package route exists once.
     */
    private function routeProblems(): array
    {
        $counts = [];

        foreach (Route::getRoutes() as $route) {
            $name = $route->getName();

            if (! is_string($name)) {
                continue;
            }

            $counts[$name] = ($counts[$name] ?? 0) + 1;
        }

        $problems = [];

        foreach (Chikara::packageRouteNames() as $name) {
            $count = $counts[$name] ?? 0;

            if ($count === 0) {
                $problems[] = $name.' manca';
            } elseif ($count > 1) {
                $problems[] = $name.' è duplicata ('.$count.')';
            }
        }

        return $problems;
    }

    /**
     * Instantiate the Screen model when it is an Eloquent model.
     *
     * @param  class-string<Screen>  $screen  Screen class.
     * @return Model|null A new model, or null when Screen::model() is not an Eloquent class.
     */
    private function model(string $screen): ?Model
    {
        $class = $screen::model();

        if (! is_a($class, Model::class, true)) {
            return null;
        }

        return new $class;
    }

    /**
     * Look for a deleted_at column on the model table.
     *
     * @param  Model  $model  Model whose table is listed.
     * @return bool True when the column exists. False when the schema lookup throws.
     */
    private function hasDeletedAt(Model $model): bool
    {
        try {
            $columns = $model->getConnection()->getSchemaBuilder()->getColumnListing($model->getTable());
        } catch (Throwable) {
            return false;
        }

        return in_array('deleted_at', $columns, true);
    }

    /**
     * Report whether the model uses the SoftDeletes trait.
     *
     * @param  Model  $model  Model to inspect.
     * @return bool True when the trait is used by the model or a parent.
     */
    private function usesSoftDeletes(Model $model): bool
    {
        return in_array(SoftDeletes::class, class_uses_recursive($model), true);
    }
}
