<?php

namespace Chikara\Console;

use Chikara\Entities\EntitiesDescriptor;
use Chikara\Entities\EntityEntry;
use Chikara\Http\Entities\Screen;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Registers the directory routes of one Screen and lists their permission names.
 *
 * permissionNames() lists {slug}_entity_{operation} for routes that exist on the loaded router.
 * permissionNamesFor() lists the same names from a directory entry. register() adds the HTTP
 * routes of every directory entry inside the current route group. discovered() reads the
 * operation classes on disk. problems() compares a directory entry with those classes. A declared
 * operation without its class, its controller, or the edit, inline, or softDelete method is a
 * problem. The route file is not part of that check.
 */
final class EntityRoutes
{
    /**
     * List the permission names of the operations that have a route.
     *
     * index and rows both map to list, so the list name is emitted once. store and update are separate
     * from create and edit because those routes exist. inline is its own name. The default Screen gate
     * still checks create and edit unless the Screen overrides canStore() or canUpdate(). canInline()
     * checks the inline name and does not follow edit.
     *
     * @param  string  $slug  Screen slug.
     * @param  bool  $loadedRoutes  True treats a name registered on the router as present. Defaults to true.
     * @return list<string> Names shaped {slug}_entity_{snake}, with no duplicates.
     */
    public static function permissionNames(string $slug, bool $loadedRoutes = true): array
    {
        $present = [];

        foreach (self::suffixOperations() as $suffix => $operation) {
            $named = 'chikara.'.$slug.'.'.$suffix;

            if ($loadedRoutes && self::routeNamed($named)) {
                $present[$operation] = true;
            }
        }

        $names = [];

        foreach (array_keys($present) as $operation) {
            $names[] = $slug.'_entity_'.Str::snake($operation);
        }

        return $names;
    }

    /**
     * List the permission names of the operations stored in one directory entry.
     *
     * list emits the list name. create also emits store. update also emits edit. inline emits inline.
     * delete emits delete, and softDelete when the entry archives rows. show emits show.
     *
     * @param  string  $slug  Screen slug.
     * @param  list<string>  $operations  Chosen operations: list, show, create, update, inline, delete.
     * @param  bool  $softDeletes  True when delete also archives.
     * @return list<string> Names shaped {slug}_entity_{snake}, with no duplicates.
     */
    public static function permissionNamesFor(string $slug, array $operations, bool $softDeletes): array
    {
        $present = [];

        if (in_array('list', $operations, true)) {
            $present['list'] = true;
        }

        if (in_array('create', $operations, true)) {
            $present['create'] = true;
            $present['store'] = true;
        }

        if (in_array('update', $operations, true)) {
            $present['edit'] = true;
            $present['update'] = true;
        }

        if (in_array('inline', $operations, true)) {
            $present['inline'] = true;
        }

        if (in_array('delete', $operations, true)) {
            $present['delete'] = true;
        }

        if ($softDeletes && in_array('delete', $operations, true)) {
            $present['softDelete'] = true;
        }

        if (in_array('show', $operations, true)) {
            $present['show'] = true;
        }

        $names = [];

        foreach (array_keys($present) as $operation) {
            $names[] = $slug.'_entity_'.Str::snake($operation);
        }

        return $names;
    }

    /**
     * Register one route set for every directory entry.
     *
     * The caller is already inside the authenticated panel group, so these routes take its middleware,
     * prefix, and numeric {id} constraint. Names stay chikara.{slug}.{action}. Each action points at
     * the generated controller. A declared operation whose controller class does not exist stops the boot.
     *
     * @param  EntitiesDescriptor  $entities  Directory. A missing file registers nothing.
     */
    public static function register(EntitiesDescriptor $entities): void
    {
        foreach ($entities->all() as $slug => $entry) {
            self::registerEntry($slug, $entry);
        }
    }

    /**
     * Read the operations implied by the classes next to one Screen.
     *
     * list needs Index and IndexController. create needs CreateController. show needs Show and
     * ShowController. update needs Edit, EditController, and edit(). inline needs Edit, EditController,
     * and inline(). delete needs Delete and DeleteController. soft_deletes is true when DeleteController
     * has softDelete(). Create.php alone does not select create.
     *
     * @param  class-string<Screen>  $screen  Screen class. A value that is not a Screen returns no operations.
     * @return array{operations: list<string>, soft_deletes: bool} Operations in the order list, show, create, update, inline, delete.
     */
    public static function discovered(string $screen): array
    {
        if (! is_a($screen, Screen::class, true)) {
            return ['operations' => [], 'soft_deletes' => false];
        }

        $located = self::locate($screen);
        $operations = [];
        $edit = self::controllerName($located, 'EditController');
        $delete = self::controllerName($located, 'DeleteController');
        $create = self::controllerName($located, 'CreateController');

        if (self::pair($located, 'Index', 'IndexController')) {
            $operations[] = 'list';
        }

        if (self::pair($located, 'Show', 'ShowController')) {
            $operations[] = 'show';
        }

        if (is_string($create) && class_exists($create)) {
            $operations[] = 'create';
        }

        if (self::pair($located, 'Edit', 'EditController') && is_string($edit) && method_exists($edit, 'edit')) {
            $operations[] = 'update';
        }

        if (self::pair($located, 'Edit', 'EditController') && is_string($edit) && method_exists($edit, 'inline')) {
            $operations[] = 'inline';
        }

        if (self::pair($located, 'Delete', 'DeleteController')) {
            $operations[] = 'delete';
        }

        return [
            'operations' => $operations,
            'soft_deletes' => is_string($delete) && class_exists($delete) && method_exists($delete, 'softDelete'),
        ];
    }

    /**
     * Compare one Screen with the classes required by its directory entry.
     *
     * A Screen that is not in the directory, or whose entry names another class, returns an empty
     * list. Declared operations are checked against the classes refresh would require. Routes are
     * not compared.
     *
     * @param  class-string<Screen>  $screen  Screen class. A value that is not a Screen returns an empty list.
     * @return list<string> Problem messages. Empty when every declared operation has its class, controller, and method.
     */
    public static function problems(string $screen): array
    {
        if (! is_a($screen, Screen::class, true)) {
            return [];
        }

        $entry = app(EntitiesDescriptor::class)->describe($screen::slug());

        if (! $entry instanceof EntityEntry || $entry->screen !== $screen) {
            return [];
        }

        $located = self::locate($screen);
        $problems = [];

        foreach (self::requirements($entry) as $requirement) {
            $problems = array_merge($problems, self::requirementProblems($entry->slug, $located, $requirement));
        }

        return $problems;
    }

    /**
     * Map each route suffix to the operation used in the permission name.
     *
     * @return array<string, string> Suffix to operation. inline maps to inline and soft-delete maps to softDelete.
     */
    private static function suffixOperations(): array
    {
        return [
            'index' => 'list',
            'rows' => 'list',
            'create' => 'create',
            'store' => 'store',
            'edit' => 'edit',
            'update' => 'update',
            'inline' => 'inline',
            'delete' => 'delete',
            'soft-delete' => 'softDelete',
            'show' => 'show',
        ];
    }

    /**
     * Find the namespace, folder, and application root of a Screen.
     *
     * @param  class-string<Screen>  $screen  Screen class. The definition namespace supplies the folder. The root is the part before \Entities\.
     * @return array{folder: ?string, root: ?string, namespace: ?string} Nulls when the definition or the Entities segment is missing.
     */
    private static function locate(string $screen): array
    {
        $definition = $screen::definition();
        $namespace = null;
        $folder = null;

        if (is_string($definition) && str_contains($definition, '\\')) {
            $namespace = substr($definition, 0, (int) strrpos($definition, '\\'));
            $folder = substr($namespace, (int) strrpos($namespace, '\\') + 1);
        }

        $root = null;

        if (str_contains($screen, '\\Entities\\')) {
            $root = substr($screen, 0, (int) strpos($screen, '\\Entities\\'));
        }

        return ['folder' => $folder, 'root' => $root, 'namespace' => $namespace];
    }

    /**
     * Register the routes of one directory entry.
     *
     * @param  string  $slug  URL segment and route-name middle.
     * @param  array<string, mixed>  $entry  Directory entry. screen, operations, and soft_deletes are read.
     */
    private static function registerEntry(string $slug, array $entry): void
    {
        $screen = $entry['screen'] ?? null;
        $operations = $entry['operations'] ?? null;
        $softDeletes = ($entry['soft_deletes'] ?? false) === true;

        if (! is_string($screen) || ! is_array($operations)) {
            throw new InvalidArgumentException("The entry [{$slug}] is incomplete.");
        }

        if (in_array('list', $operations, true)) {
            $controller = self::requireController($slug, $screen, 'IndexController');
            Route::match(['get', 'post'], $slug.'/rows', [$controller, 'rows'])->name('chikara.'.$slug.'.rows');
            Route::get($slug, [$controller, 'index'])->name('chikara.'.$slug.'.index');
        }

        if (in_array('create', $operations, true)) {
            $controller = self::requireController($slug, $screen, 'CreateController');
            Route::get($slug.'/create', [$controller, 'create'])->name('chikara.'.$slug.'.create');
            Route::post($slug.'/store', [$controller, 'store'])->name('chikara.'.$slug.'.store');
        }

        if (in_array('update', $operations, true)) {
            $controller = self::requireController($slug, $screen, 'EditController');
            Route::get($slug.'/edit/{id}', [$controller, 'edit'])->name('chikara.'.$slug.'.edit');
            Route::match(['put', 'patch'], $slug.'/update/{id}', [$controller, 'update'])->name('chikara.'.$slug.'.update');
        }

        if (in_array('inline', $operations, true)) {
            $controller = self::requireController($slug, $screen, 'EditController');
            Route::patch($slug.'/inline/{id}', [$controller, 'inline'])->name('chikara.'.$slug.'.inline');
        }

        if (in_array('delete', $operations, true) && $softDeletes) {
            $controller = self::requireController($slug, $screen, 'DeleteController');
            Route::delete($slug.'/soft-delete/{id}', [$controller, 'softDelete'])->name('chikara.'.$slug.'.soft-delete');
        }

        if (in_array('delete', $operations, true)) {
            $controller = self::requireController($slug, $screen, 'DeleteController');
            Route::delete($slug.'/delete/{id}', [$controller, 'delete'])->name('chikara.'.$slug.'.delete');
        }

        if (in_array('show', $operations, true)) {
            $controller = self::requireController($slug, $screen, 'ShowController');
            Route::get($slug.'/show/{id}', [$controller, 'show'])->name('chikara.'.$slug.'.show');
        }
    }

    /**
     * Resolve one controller and stop when it is not a class.
     *
     * @param  string  $slug  Entity slug, used in the exception.
     * @param  string  $screen  Screen class whose definition locates the controller.
     * @param  string  $suffix  Controller suffix, such as IndexController.
     * @return string The controller class name.
     */
    private static function requireController(string $slug, string $screen, string $suffix): string
    {
        $controller = self::controllerName(self::locate($screen), $suffix);

        if (! is_string($controller) || ! class_exists($controller)) {
            throw new InvalidArgumentException('The controller ['.($controller ?? $suffix)."] of [{$slug}] does not exist.");
        }

        return $controller;
    }

    /**
     * Report whether the operation class and its controller both exist.
     *
     * @param  array{folder: ?string, root: ?string, namespace: ?string}  $located  Location from locate().
     * @param  string  $class  Short operation class name, such as Index.
     * @param  string  $controller  Controller suffix, such as IndexController.
     * @return bool True when both classes can be loaded.
     */
    private static function pair(array $located, string $class, string $controller): bool
    {
        $className = self::className($located, $class);
        $controllerName = self::controllerName($located, $controller);

        return is_string($className) && class_exists($className)
            && is_string($controllerName) && class_exists($controllerName);
    }

    /**
     * List the class, controller, and method each declared operation requires.
     *
     * create requires only CreateController. softDelete requires DeleteController::softDelete().
     * The other operations require the operation class and its controller. update and inline also
     * require edit() and inline() on EditController.
     *
     * @param  EntityEntry  $entry  Directory entry.
     * @return list<array{operation: string, class: string|null, controller: string|null, method: string|null}> Requirements in directory order, then softDelete.
     */
    private static function requirements(EntityEntry $entry): array
    {
        $requirements = [];

        if ($entry->installed('list')) {
            $requirements[] = ['operation' => 'list', 'class' => 'Index', 'controller' => 'IndexController', 'method' => null];
        }

        if ($entry->installed('show')) {
            $requirements[] = ['operation' => 'show', 'class' => 'Show', 'controller' => 'ShowController', 'method' => null];
        }

        if ($entry->installed('create')) {
            $requirements[] = ['operation' => 'create', 'class' => null, 'controller' => 'CreateController', 'method' => null];
        }

        if ($entry->installed('update')) {
            $requirements[] = ['operation' => 'update', 'class' => 'Edit', 'controller' => 'EditController', 'method' => 'edit'];
        }

        if ($entry->installed('inline')) {
            $requirements[] = ['operation' => 'inline', 'class' => 'Edit', 'controller' => 'EditController', 'method' => 'inline'];
        }

        if ($entry->installed('delete')) {
            $requirements[] = ['operation' => 'delete', 'class' => 'Delete', 'controller' => 'DeleteController', 'method' => null];
        }

        if ($entry->softDeletes) {
            $requirements[] = ['operation' => 'softDelete', 'class' => null, 'controller' => 'DeleteController', 'method' => 'softDelete'];
        }

        return $requirements;
    }

    /**
     * Report one declared operation whose class, controller, or method is missing.
     *
     * @param  string  $slug  Screen slug used in the messages.
     * @param  array{folder: ?string, root: ?string, namespace: ?string}  $located  Location from locate().
     * @param  array{operation: string, class: string|null, controller: string|null, method: string|null}  $requirement  One row from requirements().
     * @return list<string> Problem messages. Empty when the requirement is satisfied.
     */
    private static function requirementProblems(string $slug, array $located, array $requirement): array
    {
        $problems = [];
        $class = is_string($requirement['class']) ? self::className($located, $requirement['class']) : null;
        $controller = is_string($requirement['controller']) ? self::controllerName($located, $requirement['controller']) : null;
        $controllerReady = is_string($controller) && class_exists($controller);

        if (is_string($requirement['class']) && (! is_string($class) || ! class_exists($class))) {
            $problems[] = $slug.': operation '.$requirement['operation'].' without the class '.($class ?? $requirement['class']);
        }

        if (is_string($requirement['controller']) && ! $controllerReady) {
            $problems[] = $slug.': operation '.$requirement['operation'].' without the controller '.($controller ?? $requirement['controller']);
        }

        if (is_string($requirement['method']) && $controllerReady && ! method_exists($controller, $requirement['method'])) {
            $problems[] = $slug.': operation '.$requirement['operation'].' without the method '.$requirement['method'];
        }

        return $problems;
    }

    /**
     * Build the operation class name next to the definition.
     *
     * @param  array{folder: ?string, root: ?string, namespace: ?string}  $located  Location from locate().
     * @param  string  $name  Short class name, such as "Index" or "Delete".
     * @return string|null The qualified name, or null when the namespace is unknown.
     */
    private static function className(array $located, string $name): ?string
    {
        if ($located['namespace'] === null) {
            return null;
        }

        return $located['namespace'].'\\'.$name;
    }

    /**
     * Build the controller class name under Http\Controllers\Entities.
     *
     * @param  array{folder: ?string, root: ?string, namespace: ?string}  $located  Location from locate().
     * @param  string  $suffix  Controller suffix, such as "IndexController".
     * @return string|null {root}\Http\Controllers\Entities\{folder}\{folder}{suffix}, or null when the root or folder is unknown.
     */
    private static function controllerName(array $located, string $suffix): ?string
    {
        if ($located['root'] === null || $located['folder'] === null) {
            return null;
        }

        return $located['root'].'\\Http\\Controllers\\Entities\\'.$located['folder'].'\\'.$located['folder'].$suffix;
    }

    /**
     * Report whether the router has this route name.
     *
     * @param  string  $name  Full route name.
     * @return bool True when some registered route uses that name.
     */
    private static function routeNamed(string $name): bool
    {
        foreach (Route::getRoutes() as $route) {
            if ($route->getName() === $name) {
                return true;
            }
        }

        return false;
    }
}
