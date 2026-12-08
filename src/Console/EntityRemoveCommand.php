<?php

namespace Chikara\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use RuntimeException;

/**
 * Artisan command chikara:entity:remove.
 *
 * Removes one entity that chikara:entity generated: the entity class, its entity directory, the
 * operation controllers, the marked route block, and the marked menu block. The Eloquent model is
 * removed only with --model. Permissions and tests are reported and left in place. Without --force
 * the command stops when the route block does not match what chikara:entity would write, and it
 * asks before deleting.
 */
class EntityRemoveCommand extends Command
{
    protected $signature = 'chikara:entity:remove
        {slug : Slug della Screen}
        {--force : Cancella senza chiedere, anche se il blocco rotte è stato modificato}
        {--model : Cancella anche il file del modello Eloquent}';

    protected $description = 'Rimuove una entity generata da chikara:entity, le sue rotte e la voce di menu';

    /**
     * Delete one generated entity after checking its slug and route block.
     *
     * The slug must be a lowercase hyphenated name. routes/chikara.php must exist and contain this
     * slug's marked block, and that block must name an entity controller. The block must match the
     * block EntityRoutes would write, unless --force is set. A RuntimeException from building the
     * expected block is printed and returns FAILURE. Without --force, a non-interactive terminal
     * returns FAILURE, and declining the confirmation deletes nothing. The plan's existing files are
     * unlinked, its existing directories are deleted with their contents, and the controller directory
     * is removed when it is left empty. The model file is unlinked only when --model is set and the
     * file exists. The route block is then removed and the menu block is removed when that file can be
     * rewritten safely.
     *
     * @return int Command::SUCCESS after the removal. Command::FAILURE when the slug, the route file, the block, the controller name, the block comparison, or the confirmation stops the command.
     */
    public function handle(): int
    {
        $slug = (string) $this->argument('slug');

        if (preg_match('/^[a-z][a-z0-9]*(-[a-z0-9]+)*$/', $slug) !== 1) {
            $this->components->error('Lo slug non è valido.');

            return self::FAILURE;
        }

        $routesPath = base_path('routes/chikara.php');

        if (! is_file($routesPath)) {
            $this->components->error('Manca routes/chikara.php.');

            return self::FAILURE;
        }

        $routes = (string) file_get_contents($routesPath);
        $block = $this->block($routes, $slug);

        if ($block === null) {
            $this->components->error('Nessun blocco @chikara per lo slug '.$slug.'.');

            return self::FAILURE;
        }

        $class = $this->className($block);

        if ($class === null) {
            $this->components->error('Il blocco rotte non nomina un controller dell\'entity.');

            return self::FAILURE;
        }

        try {
            $expected = $this->expectedBlock($slug, $class, $block);
        } catch (RuntimeException $exception) {
            $this->components->error($exception->getMessage());

            return self::FAILURE;
        }

        $matches = $this->normalize($block) === $this->normalize($expected);

        if (! $matches && ! $this->option('force')) {
            $this->components->error('Il blocco rotte differisce da quello che chikara:entity scriverebbe.');
            $this->difference($block, $expected);

            return self::FAILURE;
        }

        $plan = $this->plan($class);
        $this->report($slug, $class, $block, $plan);

        if (! $this->option('force')) {
            if (! $this->input->isInteractive()) {
                $this->components->warn('Senza un terminale interattivo non cancello. Ripeti con --force.');

                return self::FAILURE;
            }

            if (! $this->confirm('Cancello questi file?', false)) {
                $this->components->info('Nessun file cancellato.');

                return self::FAILURE;
            }
        }

        foreach ($plan['files'] as $path) {
            if (is_file($path)) {
                unlink($path);
            }
        }

        foreach ($plan['directories'] as $path) {
            if (is_dir($path)) {
                File::deleteDirectory($path);
            }
        }

        foreach ($plan['controllerFiles'] as $path) {
            if (is_file($path)) {
                unlink($path);
            }
        }

        $controllerDirectory = app_path('Http/Controllers/Entities/'.$class);

        if (is_dir($controllerDirectory) && $this->directoryIsEmpty($controllerDirectory)) {
            rmdir($controllerDirectory);
        }

        if ($this->option('model') && is_file($plan['model'])) {
            unlink($plan['model']);
        }

        file_put_contents($routesPath, $this->withoutBlock($routes, $slug, $class));
        $this->removeMenu($class, $slug);

        $this->components->info('Entity '.$slug.' rimossa.');

        return self::SUCCESS;
    }

    /**
     * List the paths this removal considers, without checking that they exist.
     *
     * @param string $class Entity class basename taken from the route block, such as FieldSample.
     *
     * @return array{files: list<string>, directories: list<string>, controllerFiles: list<string>, model: string} The entity class file, the entity directory, the five operation controllers, and the model path.
     */
    private function plan(string $class): array
    {
        $controllers = [];

        foreach (['Index', 'Create', 'Edit', 'Delete', 'Show'] as $name) {
            $controllers[] = app_path('Http/Controllers/Entities/'.$class.'/'.$class.$name.'Controller.php');
        }

        return [
            'files' => [app_path('Entities/'.$class.'Entity.php')],
            'directories' => [app_path('Entities/'.$class)],
            'controllerFiles' => $controllers,
            'model' => app_path('Models/'.$class.'.php'),
        ];
    }

    /**
     * Print the files, routes, model, permissions, and tests this removal affects.
     *
     * The heading is the deletion label when --force is set, and the preview label otherwise. Only
     * files and directories that exist are listed. The model line says whether --model will delete it
     * and says that no table is dropped. Permission names found in the route block are listed with the
     * statement that the package does not delete them. Test files under tests that mention the slug or
     * the entity class are listed as tests to keep.
     *
     * @param string $slug Entity slug from the command argument.
     * @param string $class Entity class basename.
     * @param string $block Marked route block currently in routes/chikara.php.
     * @param array{files: list<string>, directories: list<string>, controllerFiles: list<string>, model: string} $plan Paths from plan().
     *
     * @return void
     */
    private function report(string $slug, string $class, string $block, array $plan): void
    {
        $this->components->info($this->option('force') ? 'Cancellazione' : 'Anteprima');

        foreach ([...$plan['files'], ...$plan['directories'], ...$plan['controllerFiles']] as $path) {
            if (is_file($path) || is_dir($path)) {
                $this->components->twoColumnDetail('File', $this->relative($path));
            }
        }

        $this->components->twoColumnDetail('Rotte', '@chikara '.$slug);
        $this->components->twoColumnDetail(
            'Modello',
            $this->relative($plan['model']).($this->option('model') ? ' (lo cancello)' : ' (resta, nessuna tabella viene eliminata)'),
        );

        $names = EntityRoutes::permissionNames($slug, false, $block);

        if ($names === []) {
            $this->line('Nessun permesso da togliere dal database.');
        } else {
            $this->line('Permessi da togliere dal database, il pacchetto non li cancella:');

            foreach ($names as $name) {
                $this->line('  '.$name);
            }
        }

        foreach ($this->tests($slug, $class) as $test) {
            $this->components->twoColumnDetail('Test da tenere', $this->relative($test));
        }
    }

    /**
     * Rebuild the route block implied by the route names inside the current block.
     *
     * The list is present when the index or rows route name appears. create, update, delete, and show
     * are inferred from the create, edit, delete, and show route names. update or inline also selects
     * update when the edit name did not. Soft deletes are inferred from the soft-delete route name.
     * The result is the block EntityRoutes would write for that combination.
     *
     * @param string $slug Entity slug.
     * @param string $class Controller prefix passed to EntityRoutes::block().
     * @param string $block Current marked route block whose route names are inspected.
     *
     * @return string The expected block, including its markers.
     */
    private function expectedBlock(string $slug, string $class, string $block): string
    {
        $operations = [];
        $list = str_contains($block, "->name('chikara.{$slug}.index')") || str_contains($block, "->name('chikara.{$slug}.rows')");

        foreach (['create' => 'create', 'update' => 'edit', 'delete' => 'delete', 'show' => 'show'] as $operation => $needle) {
            if (str_contains($block, "->name('chikara.{$slug}.{$needle}')")) {
                $operations[] = $operation;
            }
        }

        if (str_contains($block, "->name('chikara.{$slug}.update')") || str_contains($block, "->name('chikara.{$slug}.inline')")) {
            if (! in_array('update', $operations, true)) {
                $operations[] = 'update';
            }
        }

        $softDeletes = str_contains($block, "->name('chikara.{$slug}.soft-delete')");

        return EntityRoutes::block($slug, $class, $list, $operations, $softDeletes);
    }

    /**
     * Extract the marked route block for one slug.
     *
     * The begin marker must contain the slug followed by an em dash, and the end marker must repeat
     * the slug. The match is multiline and spans the lines between the markers.
     *
     * @param string $routes Full contents of routes/chikara.php.
     * @param string $slug Slug whose markers are sought. It is quoted for the regular expression.
     *
     * @return string|null The matched block, including its marker comments, or null when the pair is absent.
     */
    private function block(string $routes, string $slug): ?string
    {
        $pattern = '/^[ \t]*\/\/ @chikara:begin '.preg_quote($slug, '/').' —[^\n]*\n.*?^[ \t]*\/\/ @chikara:end '.preg_quote($slug, '/').'[ \t]*$/ms';

        if (preg_match($pattern, $routes, $matches) !== 1) {
            return null;
        }

        return $matches[0];
    }

    /**
     * Read the entity class prefix from the first operation-controller reference in a block.
     *
     * The reference must look like [NameIndexController::class or the same form for Create, Edit,
     * Delete, or Show. The name must start with an uppercase letter.
     *
     * @param string $block Marked route block.
     *
     * @return string|null The class prefix, or null when no such controller reference exists.
     */
    private function className(string $block): ?string
    {
        if (preg_match('/\[([A-Z][A-Za-z0-9]*)(?:Index|Create|Edit|Delete|Show)Controller::class/', $block, $matches) !== 1) {
            return null;
        }

        return $matches[1];
    }

    /**
     * Remove one slug's route block and the operation-controller imports that become unused.
     *
     * The marked block is replaced once by a newline. For each of Index, Create, Edit, Delete, and
     * Show, the matching use line is removed when the remaining source no longer contains that
     * controller's ::class reference or its short name followed by a dot.
     *
     * @param string $routes Full contents of routes/chikara.php.
     * @param string $slug Slug whose markers identify the block.
     * @param string $class Entity class prefix used to build the controller names.
     *
     * @return string The route file contents after the removal.
     */
    private function withoutBlock(string $routes, string $slug, string $class): string
    {
        $pattern = '/\n?[ \t]*\/\/ @chikara:begin '.preg_quote($slug, '/').' —[^\n]*\n.*?^[ \t]*\/\/ @chikara:end '.preg_quote($slug, '/').'[ \t]*\n?/ms';
        $routes = (string) preg_replace($pattern, "\n", $routes, 1);

        foreach (['Index', 'Create', 'Edit', 'Delete', 'Show'] as $name) {
            $short = $class.$name.'Controller';

            if (str_contains($routes, $short.'::class') || str_contains($routes, $short.'.')) {
                continue;
            }

            $routes = (string) preg_replace('/^use [^;]*\\\\'.$short.';\n/m', '', $routes);
        }

        return $routes;
    }

    /**
     * Remove the marked menu block for this slug when the entity is not mentioned outside it.
     *
     * A missing routes/menu.php returns without an error. Lines outside the marked block that mention
     * the entity class, other than its use import, produce a warning and the file is left unchanged.
     * When there is no marked block, the file is also left unchanged. Otherwise the marked block and
     * one use import of the entity class are removed.
     *
     * @param string $class Entity class prefix. The screen name checked in the menu is this name plus Entity.
     * @param string $slug Slug whose menu-begin and menu-end markers are removed.
     *
     * @return void
     */
    private function removeMenu(string $class, string $slug): void
    {
        $path = base_path('routes/menu.php');

        if (! is_file($path)) {
            return;
        }

        $menu = (string) file_get_contents($path);
        $screen = $class.'Entity';
        $pattern = '/^[ \t]*\/\/ @chikara:menu-begin '.preg_quote($slug, '/').'[ \t]*\n.*?^[ \t]*\/\/ @chikara:menu-end '.preg_quote($slug, '/').'[ \t]*\n?/ms';
        $marked = preg_match($pattern, $menu, $matches) === 1;
        $outside = $menu;

        if ($marked) {
            $outside = str_replace($matches[0], '', $menu);
        }

        $use = '/^[ \t]*use [^;]*\\\\'.$screen.';[ \t]*\n/m';
        $mentions = [];

        foreach (preg_split("/\r\n|\n|\r/", $outside) ?: [] as $line) {
            if (! str_contains($line, $screen) || preg_match('/^[ \t]*use [^;]*\\\\'.$screen.';[ \t]*$/', $line) === 1) {
                continue;
            }

            $mentions[] = trim($line);
        }

        if ($mentions !== []) {
            $this->components->warn('routes/menu.php cita '.$screen.' fuori dai marcatori. Non riscrivo il file. Riga da togliere:');

            foreach ($mentions as $line) {
                $this->line('  '.$line);
            }

            return;
        }

        if (! $marked) {
            return;
        }

        file_put_contents($path, (string) preg_replace($use, '', (string) preg_replace($pattern, '', $menu, 1), 1));
    }

    /**
     * Find test files that mention this slug or entity class.
     *
     * The tests directory is walked recursively. A file is included when its contents contain the slug
     * or the entity class name followed by Entity. The paths are sorted as strings. A missing tests
     * directory returns an empty list.
     *
     * @param string $slug Slug searched as plain text.
     * @param string $class Entity class prefix. The needle is the prefix plus Entity.
     *
     * @return list<string> Absolute paths of matching test files.
     */
    private function tests(string $slug, string $class): array
    {
        $directory = base_path('tests');

        if (! is_dir($directory)) {
            return [];
        }

        $found = [];

        foreach (File::allFiles($directory) as $file) {
            $contents = (string) file_get_contents($file->getPathname());

            if (str_contains($contents, $slug) || str_contains($contents, $class.'Entity')) {
                $found[] = $file->getPathname();
            }
        }

        sort($found, SORT_STRING);

        return $found;
    }

    /**
     * Print a positional line comparison of the current block and the expected block.
     *
     * Both sides are normalized first. Lines are compared by index, not as a minimal edit script. A
     * differing current line is printed with a minus prefix, and a differing expected line with a plus
     * prefix. Equal lines are skipped. A side that has no line at that index contributes nothing.
     *
     * @param string $actual Current route block.
     * @param string $expected Block from expectedBlock().
     *
     * @return void
     */
    private function difference(string $actual, string $expected): void
    {
        $left = explode("\n", $this->normalize($actual));
        $right = explode("\n", $this->normalize($expected));
        $length = max(count($left), count($right));

        for ($index = 0; $index < $length; $index++) {
            $from = $left[$index] ?? '';
            $to = $right[$index] ?? '';

            if ($from === $to) {
                continue;
            }

            if ($from !== '') {
                $this->line('  - '.$from);
            }

            if ($to !== '') {
                $this->line('  + '.$to);
            }
        }
    }

    /**
     * Trim a block and drop its blank lines.
     *
     * @param string $block Route block or expected block.
     *
     * @return string The remaining lines, trimmed, joined by newlines.
     */
    private function normalize(string $block): string
    {
        $lines = array_map(trim(...), preg_split("/\r\n|\n|\r/", trim($block)) ?: []);

        return implode("\n", array_values(array_filter($lines, fn (string $line): bool => $line !== '')));
    }

    /**
     * Report whether a directory contains only the dot and dot-dot entries.
     *
     * @param string $path Directory to scan.
     *
     * @return bool True when scandir() fails or returns exactly two entries.
     */
    private function directoryIsEmpty(string $path): bool
    {
        $files = scandir($path);

        return $files === false || count($files) === 2;
    }

    /**
     * Show a path relative to the application base path.
     *
     * @param string $path Absolute path printed in the removal report.
     *
     * @return string The path after the application base path is removed and one leading slash is stripped.
     */
    private function relative(string $path): string
    {
        return ltrim(str_replace(base_path(), '', $path), '/');
    }
}
