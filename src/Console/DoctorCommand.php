<?php

namespace Chikara\Console;

use Chikara\Chikara;
use Chikara\Entities\EntitiesDescriptor;
use Chikara\Entities\EntityEntry;
use Chikara\EntityDefinition;
use Chikara\Http\Entities\Screen;
use Chikara\Http\Entities\Screens;
use Chikara\Support\SuperadminProbe;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Route;
use InvalidArgumentException;
use Throwable;

/**
 * Artisan command chikara:doctor.
 *
 * Reports five problems: a package route from Chikara::packageRouteNames() that is missing or
 * registered more than once, a directory operation that EntityRoutes::problems() rejects, a model
 * that has a deleted_at column without the SoftDeletes trait, a Screen whose model(), definition(),
 * or listing() differs from its directory entry, and an ACL adapter whose superadmin() accepts
 * ten random users. The command returns success only when every list is empty. A schema lookup
 * that throws is treated as a model without deleted_at. An invalid adapter or a superadmin()
 * failure is reported as an ACL problem.
 */
class DoctorCommand extends Command
{
    protected $signature = 'chikara:doctor';

    protected $description = 'Lists models with deleted_at and no SoftDeletes, Screens that differ from the directory, missing or duplicate package routes, directory operations that do not match the classes, and an ACL adapter whose superadmin check is always open';

    /**
     * Run the checks and print every problem.
     *
     * @param  Screens  $screens  Screen map that supplies the models and the entity route checks.
     * @param  EntitiesDescriptor  $entities  Directory entries compared with each Screen class.
     * @param  SuperadminProbe  $superadmin  Samples the configured adapter superadmin() answer.
     * @return int Command::SUCCESS when nothing is wrong, otherwise Command::FAILURE.
     */
    public function handle(Screens $screens, EntitiesDescriptor $entities, SuperadminProbe $superadmin): int
    {
        $broken = [];
        $mismatched = [];

        foreach ($screens->map() as $slug => $screen) {
            $entry = $entities->describe($slug);

            if ($entry instanceof EntityEntry && ! $this->entryMatches($entry, $screen)) {
                $mismatched[] = $slug.': the directory entry does not match '.$screen;
            }
        }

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

        $acl = $this->aclProblems($superadmin);
        $routes = $this->routeProblems();

        if ($routes !== []) {
            $this->components->error('Missing or duplicate package routes:');

            foreach ($routes as $route) {
                $this->line('  '.$route);
            }
        }

        if ($screenRoutes !== []) {
            $this->components->error('Directory operations that do not match the classes:');

            foreach ($screenRoutes as $route) {
                $this->line('  '.$route);
            }
        }

        if ($broken !== []) {
            $this->components->error('Models with a deleted_at column and no SoftDeletes trait:');

            foreach ($broken as $model) {
                $this->line('  '.$model);
            }
        }

        if ($mismatched !== []) {
            $this->components->error('Screens and Definitions with different models:');

            foreach ($mismatched as $line) {
                $this->line('  '.$line);
            }
        }

        if ($acl !== []) {
            $this->components->error('ACL adapter problems:');

            foreach ($acl as $line) {
                $this->line('  '.$line);
            }
        }

        return $routes === [] && $screenRoutes === [] && $broken === [] && $mismatched === [] && $acl === [] ? self::SUCCESS : self::FAILURE;
    }

    /**
     * Sample the configured adapter and report an always-open or broken superadmin check.
     *
     * @param  SuperadminProbe  $superadmin  Runs the ten random superadmin() samples.
     * @return list<string> One message per problem. Empty when the adapter is usable and not always open.
     */
    private function aclProblems(SuperadminProbe $superadmin): array
    {
        try {
            if ($superadmin->alwaysAccepts()) {
                return ['superadmin() accepted '.SuperadminProbe::SAMPLES.' random users. Restrict the ACL adapter before production.'];
            }
        } catch (InvalidArgumentException $exception) {
            return [$exception->getMessage()];
        } catch (Throwable $exception) {
            return ['superadmin() failed: '.$exception->getMessage()];
        }

        return [];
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
                $problems[] = $name.' is missing';
            } elseif ($count > 1) {
                $problems[] = $name.' is duplicated ('.$count.')';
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

    /**
     * Report whether the directory entry and the Screen class name the same pieces.
     *
     * @param  EntityEntry  $entry  Entry stored for the slug.
     * @param  class-string<Screen>  $screen  Screen class from the same entry.
     * @return bool True when slug, model, definition, and listing agree.
     */
    private function entryMatches(EntityEntry $entry, string $screen): bool
    {
        return $screen::slug() === $entry->slug
            && $screen::model() === $entry->model
            && $screen::definition() === $entry->definition
            && $screen::listing() === $entry->listing;
    }
}
