<?php

namespace Chikara\Console;

use Chikara\Entities\EntitiesDescriptor;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use InvalidArgumentException;
use RuntimeException;

use function Laravel\Prompts\multiselect;

/**
 * Artisan command chikara:entity.
 *
 * list prints the directory. create asks for a new entity and refuses a slug that is already stored.
 * edit changes the operations of one stored slug and does not ask for the table, the name, or the slug.
 * remove deletes that slug's generated files. None of the operations write route blocks. Existing class
 * files that stay selected are left untouched.
 */
class EntityCommand extends Command
{
    /**
     * @var array<string, string>
     */
    private const OPERATIONS = [
        'show' => 'Show',
        'create' => 'Create',
        'update' => 'Edit',
        'inline' => 'Inline edit',
        'delete' => 'Delete',
    ];

    protected $signature = 'chikara:entity
        {operation : list, create, edit, or remove}
        {slug? : Entity slug, required for edit and remove}';

    protected $description = 'List, create, edit, or remove an entity in the directory';

    /**
     * Dispatch list, create, edit, or remove.
     *
     * @return int Command::SUCCESS when the operation finishes. Command::FAILURE when the operation or the slug is rejected.
     */
    public function handle(): int
    {
        $operation = (string) $this->argument('operation');
        $slug = $this->argument('slug');

        if (! is_string($slug) || $slug === '') {
            $slug = null;
        }

        return match ($operation) {
            'list' => $this->listEntities($slug),
            'create' => $this->createEntity($slug),
            'edit' => $this->editEntity($slug),
            'remove' => $this->removeEntity($slug),
            default => $this->rejectOperation($operation),
        };
    }

    /**
     * Print one directory row per entity.
     *
     * @param  string|null  $slug  Rejected when present. list does not take a slug.
     * @return int Command::SUCCESS after the table. Command::FAILURE when a slug was passed or the directory cannot be read.
     */
    private function listEntities(?string $slug): int
    {
        if ($slug !== null) {
            $this->components->error('list does not take a slug.');

            return self::FAILURE;
        }

        try {
            $entries = app(EntitiesDescriptor::class)->read();
        } catch (InvalidArgumentException $exception) {
            $this->components->error($exception->getMessage());

            return self::FAILURE;
        }

        if ($entries === []) {
            $this->components->info('No entities in the directory.');

            return self::SUCCESS;
        }

        $rows = [];

        foreach ($entries as $entrySlug => $entry) {
            $operations = is_array($entry['operations'] ?? null) ? $entry['operations'] : [];
            $rows[] = [$entrySlug, is_string($entry['model'] ?? null) ? $entry['model'] : '', implode(', ', $operations)];
        }

        $this->table(['Slug', 'Model', 'Operations'], $rows);

        return self::SUCCESS;
    }

    /**
     * Ask for a new entity and write its missing files.
     *
     * A slug argument is refused. After the slug question, a slug already stored in the directory
     * stops the command before any file is written. The questions start with nothing selected.
     *
     * @param  string|null  $slug  Rejected when present.
     * @return int The scaffold result, or Command::FAILURE when the slug is already stored.
     */
    private function createEntity(?string $slug): int
    {
        if ($slug !== null) {
            $this->components->error('create does not take a slug.');

            return self::FAILURE;
        }

        $table = $this->askTable();

        if ($table === null) {
            return self::FAILURE;
        }

        $name = $this->askEntityName();
        $slug = $this->askSlug();

        if (app(EntitiesDescriptor::class)->get($slug) !== null) {
            $this->components->error('The slug '.$slug.' is already in the directory.');

            return self::FAILURE;
        }

        return $this->scaffold($table, $name, $slug, Str::studly($name), [
            'exists' => false,
            'list' => false,
            'operations' => [],
        ]);
    }

    /**
     * Change the operations of one stored entity.
     *
     * The table, the class, and the singular label come from the directory entry. The command asks
     * only whether to keep the list and which operations stay. It does not rewrite files that already
     * exist.
     *
     * @param  string|null  $slug  Entity slug. Null or an unknown slug stops the command.
     * @return int The scaffold result, or Command::FAILURE when the slug or its classes are missing.
     */
    private function editEntity(?string $slug): int
    {
        if ($slug === null) {
            $this->components->error('edit requires the slug.');

            return self::FAILURE;
        }

        if (preg_match('/^[a-z][a-z0-9]*(-[a-z0-9]+)*$/', $slug) !== 1) {
            $this->components->error('The slug is not valid.');

            return self::FAILURE;
        }

        $recorded = app(EntitiesDescriptor::class)->get($slug);

        if (! is_array($recorded)) {
            $this->components->error('The slug '.$slug.' is not in the directory.');

            return self::FAILURE;
        }

        $class = $this->classFromScreen($recorded['screen'] ?? null);
        $model = $recorded['model'] ?? null;
        $screen = $recorded['screen'] ?? null;

        if ($class === null || ! is_string($model) || ! is_string($screen) || ! class_exists($model) || ! class_exists($screen)) {
            $this->components->error('The directory entry has no usable Screen and model.');

            return self::FAILURE;
        }

        $instance = new $model;

        if (! $instance instanceof Model) {
            $this->components->error('The directory entry has no usable Screen and model.');

            return self::FAILURE;
        }

        $this->components->info('Entity '.$slug.' is already present. The active operations start selected.');

        return $this->scaffold($instance->getTable(), app($screen)->singular(), $slug, $class, [
            'exists' => true,
            'list' => is_array($recorded['operations']) && in_array('list', $recorded['operations'], true),
            'operations' => $this->orderedOperations($recorded['operations']),
        ]);
    }

    /**
     * Report an unknown operation name.
     *
     * @param  string  $operation  The operation argument.
     * @return int Command::FAILURE.
     */
    private function rejectOperation(string $operation): int
    {
        $this->components->error('Unknown operation: '.$operation.'. Use list, create, edit, or remove.');

        return self::FAILURE;
    }

    /**
     * Ask for the operations, write the missing files, and patch the menu.
     *
     * @param  string  $table  Table the new operation classes are read from.
     * @param  string  $name  Singular label stored in the generated classes.
     * @param  string  $slug  Screen slug.
     * @param  string  $class  Entity class basename.
     * @param  array{exists: bool, list: bool, operations: list<string>}  $installed  Selection already stored, empty for create.
     * @return int Command::SUCCESS after the writes. Command::FAILURE when nothing was chosen, a removal is declined, or a patch throws RuntimeException.
     */
    private function scaffold(string $table, string $name, string $slug, string $class, array $installed): int
    {
        $menuPath = config_path('menu/top.php');
        $menu = is_file($menuPath) ? (string) file_get_contents($menuPath) : '';
        $list = $this->confirm($installed['exists'] ? 'Keep the list?' : 'Include the list?', $installed['list']);
        $operations = $this->askOperations($installed['operations']);

        if (! $installed['exists'] && ! $list && $operations === []) {
            $this->components->error('Nothing to create: include the list, or show, create, edit, inline edit, or delete.');

            return self::FAILURE;
        }

        if (! $installed['exists'] && $operations !== [] && ! $list) {
            $this->components->warn('Show, forms, inline edit, and delete return to the index, so the list is included too.');
            $list = true;
        }
        $namespace = $this->appNamespace();
        $primary = $this->primaryColumn($table);
        $softDeletes = false;
        $incrementing = true;
        $primaryKind = 'integer';
        $present = [];
        $columns = [];
        $foreignTables = [];

        foreach (Schema::getForeignKeys($table) as $foreign) {
            if (count($foreign['columns']) === 1) {
                $foreignTables[$foreign['columns'][0]] = $foreign['foreign_table'];
            }
        }

        foreach (Schema::getColumns($table) as $column) {
            $present[$column['name']] = true;

            if ($column['name'] === 'deleted_at') {
                $softDeletes = true;
            }

            if ($column['name'] === $primary || in_array($column['name'], ['created_at', 'updated_at', 'deleted_at'], true)) {
                if ($column['name'] === $primary) {
                    $incrementing = (bool) $column['auto_increment'];
                    $typeName = strtolower($column['type_name']);
                    $primaryKind = in_array($typeName, ['varchar', 'char', 'text', 'tinytext', 'mediumtext', 'longtext'], true)
                        ? 'string'
                        : 'integer';
                }

                continue;
            }

            $mapped = ColumnField::interpret($column);

            if ($mapped === null) {
                $this->components->warn('Column '.$column['name'].' ignored.');

                continue;
            }

            $mapped->foreignTable = $foreignTables[$column['name']] ?? null;
            $columns[] = $mapped;
        }

        $timestampColumns = array_values(array_filter(
            ['created_at', 'updated_at'],
            fn (string $name): bool => isset($present[$name]),
        ));
        $timestamps = count($timestampColumns) === 2;

        if ($timestamps) {
            $timestampColumns = [];
        }

        $relationLabels = [];

        foreach ($columns as $column) {
            if ($column->foreignTable === null) {
                continue;
            }

            $label = $this->foreignLabel($column->foreignTable);

            if (is_string($label)) {
                $relationLabels[$column->name] = $label;
            }
        }

        $scaffolder = new EntityScaffolder(
            $namespace,
            $table,
            $class,
            trim($name),
            Str::headline(str_replace('-', ' ', $slug)),
            $slug,
            $list,
            $operations,
            $softDeletes,
            $primary,
            $incrementing,
            $columns,
            $timestamps,
            $timestampColumns,
            $primaryKind,
            $relationLabels,
        );

        $targets = $scaffolder->files();
        $existing = [];
        $missing = false;

        foreach (array_keys($targets) as $path) {
            if (is_file($path)) {
                $existing[] = $path;
            } else {
                $missing = true;
            }
        }

        $discard = array_values(array_filter(
            $scaffolder->operationPaths(),
            fn (string $path): bool => ! isset($targets[$path]) && is_file($path),
        ));
        $adding = array_values(array_diff($operations, $installed['operations']));
        $removing = array_values(array_diff($installed['operations'], $operations));

        if ($installed['exists']) {
            $this->reportDiff($list, $installed['list'], $operations, $installed['operations'], $adding, $removing, $discard);
        }

        if (($removing !== [] || ($installed['list'] && ! $list) || $discard !== []) && ! $this->confirm('Confirm these removals?', false)) {
            return self::FAILURE;
        }

        if ($installed['exists'] && $adding === [] && $removing === [] && $list === $installed['list'] && ! $missing && $discard === []) {
            $this->record($namespace, $class, $slug, $list, $operations, $softDeletes);
            $this->components->info('No changes.');

            return self::SUCCESS;
        }

        if ($existing !== [] && ! $installed['exists']) {
            foreach ($existing as $path) {
                $this->components->twoColumnDetail('Already present', $this->relative($path));
            }

            $this->components->info('Existing files are left as they are.');
        }

        $menuPresent = str_contains($menu, "@chikara:menu-begin {$slug}");
        $menuChanged = false;

        try {
            $syncedMenu = $scaffolder->syncMenu($menu);
            $menuChanged = $syncedMenu !== $menu;
            $menu = $syncedMenu;
        } catch (RuntimeException $exception) {
            $this->components->error($exception->getMessage());

            return self::FAILURE;
        }

        foreach ($targets as $path => $contents) {
            if (is_file($path)) {
                continue;
            }

            $directory = dirname($path);

            if (! is_dir($directory)) {
                mkdir($directory, 0755, true);
            }

            file_put_contents($path, $contents);
            $this->components->twoColumnDetail('File', $this->relative($path));
        }

        foreach ($discard as $path) {
            unlink($path);
            $this->components->twoColumnDetail('Removed', $this->relative($path));
            $directory = dirname($path);
            $left = array_diff(scandir($directory) ?: [], ['.', '..']);

            if ($left === []) {
                rmdir($directory);
            }
        }

        if ($menuChanged) {
            file_put_contents($menuPath, $menu);
            $this->components->twoColumnDetail('Menu', $menuPresent ? 'updated' : 'config/menu/top.php');
        } else {
            $this->components->twoColumnDetail('Menu', 'already present');
        }

        if ($columns === []) {
            $this->components->warn('No mappable columns: the form and the list have no fields.');
        } else {
            foreach ($columns as $column) {
                $this->components->twoColumnDetail($column->name, $this->kindLabel($column->kind));
            }

            $label = ColumnField::labelName($columns);

            if (is_string($label)) {
                $this->components->twoColumnDetail('Label', $label);
            }
        }

        $this->record($namespace, $class, $slug, $list, $operations, $softDeletes);

        return self::SUCCESS;
    }

    /**
     * Store the chosen list and operations in the entity directory.
     *
     * @param  string  $namespace  Application root namespace.
     * @param  string  $class  Entity class basename.
     * @param  string  $slug  Screen slug.
     * @param  bool  $list  True when the list was kept.
     * @param  list<string>  $operations  Chosen operations, without list. List is added from $list.
     * @param  bool  $softDeletes  True when the table has deleted_at.
     */
    private function record(string $namespace, string $class, string $slug, bool $list, array $operations, bool $softDeletes): void
    {
        app(EntitiesDescriptor::class)->put($slug, [
            'screen' => $namespace.'\\Entities\\'.$class.'Entity',
            'model' => $namespace.'\\Models\\'.$class,
            'definition' => $namespace.'\\Entities\\'.$class.'\\Definition',
            'listing' => null,
            'operations' => $this->storedOperations($list, $operations),
            'soft_deletes' => $softDeletes,
        ]);
    }

    /**
     * Keep the operation order used by the prompt.
     *
     * @param  mixed  $operations  Values stored in the directory or chosen by the prompt.
     * @return list<string> The known operations that appear in $operations, in prompt order.
     */
    private function orderedOperations(mixed $operations): array
    {
        if (! is_array($operations)) {
            return [];
        }

        $ordered = [];

        foreach (array_keys(self::OPERATIONS) as $operation) {
            if (in_array($operation, $operations, true)) {
                $ordered[] = $operation;
            }
        }

        return $ordered;
    }

    /**
     * Build the operations stored in the directory.
     *
     * @param  bool  $list  True when the list was kept.
     * @param  list<string>  $operations  Prompt operations, without list.
     * @return list<string> list first, then the prompt operations in their order.
     */
    private function storedOperations(bool $list, array $operations): array
    {
        $stored = $list ? ['list'] : [];

        return array_merge($stored, $this->orderedOperations($operations));
    }

    /**
     * Ask for a table name or its number in the printed grid.
     *
     * Table names come from the current connection schema, without schema qualification, and are
     * sorted as strings. An empty database prints an error and returns null. Otherwise the grid is
     * printed and the question repeats until the answer is a table name or a 1-based index in that list.
     *
     * @return string|null The chosen table name, or null when the database has no tables.
     */
    private function askTable(): ?string
    {
        $tables = Schema::getTableListing(
            Schema::getCurrentSchemaListing(),
            schemaQualified: false,
        );
        sort($tables, SORT_STRING);

        if ($tables === []) {
            $this->components->error('The database has no tables.');

            return null;
        }

        $this->writeTableGrid($tables);

        while (true) {
            $answer = trim((string) $this->ask('Table'));

            if (in_array($answer, $tables, true)) {
                return $answer;
            }

            if (preg_match('/^[1-9][0-9]*$/', $answer) === 1) {
                $index = (int) $answer - 1;

                if (isset($tables[$index])) {
                    return $tables[$index];
                }
            }

            $this->components->error('Choose a number from the list or the table name.');
        }
    }

    /**
     * Print the tables in rows of three numbered choices.
     *
     * Numbers are 1-based across the whole list. Each number is padded to the width of the table
     * count, and each name is padded to the longest name. The rows are separated from the surrounding
     * output by a blank line.
     *
     * @param  list<string>  $tables  Table names in the order their numbers are assigned. The caller passes a non-empty list.
     */
    private function writeTableGrid(array $tables): void
    {
        $countWidth = strlen((string) count($tables));
        $nameWidth = max(array_map(strlen(...), $tables));

        $this->newLine();

        foreach (array_chunk($tables, 3) as $rowIndex => $row) {
            $cells = [];

            foreach ($row as $column => $name) {
                $number = ($rowIndex * 3) + $column + 1;
                $cells[] = str_pad((string) $number, $countWidth, ' ', STR_PAD_LEFT).'. '.str_pad($name, $nameWidth);
            }

            $this->line('  '.implode('   ', $cells));
        }

        $this->newLine();
    }

    /**
     * Tell the user which operations stay, which are added, and which are removed.
     *
     * @param  bool  $list  True when the user kept the list.
     * @param  bool  $hadList  True when the entity already had a list.
     * @param  list<string>  $operations  Operations the user selected.
     * @param  list<string>  $installed  Operations the entity already had.
     * @param  list<string>  $adding  Selected operations that were not installed.
     * @param  list<string>  $removing  Installed operations that were not selected.
     * @param  list<string>  $discard  Absolute paths of operation files that will be deleted.
     */
    private function reportDiff(bool $list, bool $hadList, array $operations, array $installed, array $adding, array $removing, array $discard): void
    {
        if ($list && $hadList) {
            $this->components->twoColumnDetail('Kept', 'List');
        } elseif ($list) {
            $this->components->twoColumnDetail('Adding', 'List');
        } elseif ($hadList) {
            $this->components->twoColumnDetail('Removing', 'List');
        }

        foreach (self::OPERATIONS as $operation => $label) {
            if (in_array($operation, $operations, true) && in_array($operation, $installed, true)) {
                $this->components->twoColumnDetail('Kept', $label);
            } elseif (in_array($operation, $adding, true)) {
                $this->components->twoColumnDetail('Adding', $label);
            } elseif (in_array($operation, $removing, true)) {
                $this->components->twoColumnDetail('Removing', $label);
            }
        }

        foreach ($discard as $path) {
            $this->components->twoColumnDetail('Removing', $this->relative($path));
        }
    }

    /**
     * Read the generated class prefix from a Screen class name.
     *
     * @param  mixed  $screen  Screen class stored in the directory, such as App\Entities\NoteEntity.
     * @return string|null The prefix before Entity, or null when the value is not that kind of name.
     */
    private function classFromScreen(mixed $screen): ?string
    {
        if (! is_string($screen) || ! str_contains($screen, '\\')) {
            return null;
        }

        $base = substr($screen, (int) strrpos($screen, '\\') + 1);

        if (! str_ends_with($base, 'Entity')) {
            return null;
        }

        $class = substr($base, 0, -strlen('Entity'));

        return $class !== '' ? $class : null;
    }

    /**
     * Ask which CRUD operations to generate.
     *
     * The choices are show, create, update, and delete, labeled Scheda, Crea, Modifica, and Cancella.
     * Values in $preselected start checked. The prompt is not required, so an empty selection is
     * returned. The result follows the order of those four keys, not the order of the selection.
     *
     * @param  list<string>  $preselected  Operation names to check before the user answers.
     * @return list<string> The selected operation names.
     */
    private function askOperations(array $preselected = []): array
    {
        $selected = multiselect(
            label: 'Which CRUD operations?',
            options: self::OPERATIONS,
            default: array_values(array_intersect($preselected, array_keys(self::OPERATIONS))),
            required: false,
            hint: $preselected === []
                ? 'Space selects, enter confirms. With no choices the CRUD is not created.'
                : 'The checked entries are already present. Uncheck one to remove it.',
        );

        $operations = [];

        foreach (array_keys(self::OPERATIONS) as $operation) {
            if (in_array($operation, $selected, true)) {
                $operations[] = $operation;
            }
        }

        return $operations;
    }

    /**
     * Ask for the entity name until it forms a PHP class name.
     *
     * The stored name is the trimmed answer. It is accepted when it is not empty and its studly form
     * matches an uppercase letter followed by letters and digits only.
     *
     * @return string The accepted entity name, before it is turned into a class name.
     */
    private function askEntityName(): string
    {
        while (true) {
            $name = trim((string) $this->ask('Entity name'));
            $class = Str::studly($name);

            if ($name !== '' && preg_match('/^[A-Z][A-Za-z0-9]*$/', $class) === 1) {
                return $name;
            }

            $this->components->error('The name must become a PHP class, for example Field samples.');
        }
    }

    /**
     * Ask for the route slug until it is a lowercase hyphenated name and not reserved.
     *
     * The accepted form is a lowercase letter, then lowercase letters or digits, with further words
     * separated by single hyphens. login, password, and account are rejected.
     *
     * @return string The accepted slug.
     */
    private function askSlug(): string
    {
        while (true) {
            $slug = trim((string) $this->ask('Slug'));

            if (preg_match('/^[a-z][a-z0-9]*(-[a-z0-9]+)*$/', $slug) !== 1) {
                $this->components->error('The slug is lowercase, with hyphens: field-samples.');

                continue;
            }

            if (in_array($slug, ['login', 'password', 'account'], true)) {
                $this->components->error('The slug '.$slug.' is reserved.');

                continue;
            }

            return $slug;
        }
    }

    /**
     * Read the application namespace from the PSR-4 autoload entry for app.
     *
     * composer.json is decoded and the first psr-4 namespace whose path is app or app/ is returned
     * without a trailing backslash. A missing or unusable autoload map returns App.
     *
     * @return string Namespace such as App.
     */
    private function appNamespace(): string
    {
        $composer = json_decode((string) file_get_contents(base_path('composer.json')), true);
        $autoload = is_array($composer) ? ($composer['autoload']['psr-4'] ?? []) : [];

        foreach ($autoload as $namespace => $path) {
            if ($path === 'app/' || $path === 'app') {
                return rtrim((string) $namespace, '\\');
            }
        }

        return 'App';
    }

    /**
     * Choose the label column of a related table.
     *
     * The primary key is left out. The remaining columns go through ColumnField::interpret() and
     * ColumnField::labelName(). A table with no text column returns null.
     *
     * @param  string  $table  Related table name.
     * @return string|null The label column, or null when none qualifies.
     */
    private function foreignLabel(string $table): ?string
    {
        $primary = $this->primaryColumn($table);
        $fields = [];

        foreach (Schema::getColumns($table) as $column) {
            if ($column['name'] === $primary) {
                continue;
            }

            $mapped = ColumnField::interpret($column);

            if ($mapped instanceof ColumnField) {
                $fields[] = $mapped;
            }
        }

        return ColumnField::labelName($fields);
    }

    /**
     * Return the only column of the first single-column primary index.
     *
     * @param  string  $table  Table passed to the schema index lookup.
     * @return string|null That column name, or null when no primary index has exactly one column.
     */
    private function primaryColumn(string $table): ?string
    {
        foreach (Schema::getIndexes($table) as $index) {
            if ($index['primary'] && count($index['columns']) === 1) {
                return $index['columns'][0];
            }
        }

        return null;
    }

    /**
     * Show a path relative to the application base path.
     *
     * @param  string  $path  Absolute path, usually a file this command wrote or found.
     * @return string The path after the application base path is removed and one leading slash is stripped.
     */
    private function relative(string $path): string
    {
        return ltrim(str_replace(base_path(), '', $path), '/');
    }

    /**
     * Return the Italian label printed beside a mapped column.
     *
     * number is number, decimal is decimal, date is date, datetime is date and time, time is time,
     * boolean is yes/no, and enum is choice. Every other kind is text.
     *
     * @param  string  $kind  Column kind from ColumnField.
     * @return string The Italian label.
     */
    private function kindLabel(string $kind): string
    {
        return match ($kind) {
            'number' => 'number',
            'decimal' => 'decimal',
            'date' => 'date',
            'datetime' => 'date and time',
            'time' => 'time',
            'boolean' => 'yes/no',
            'enum' => 'choice',
            default => 'text',
        };
    }

    /**
     * Delete one stored entity and the files the entity command generated.
     *
     * The model file is included. The database table is not dropped. A missing slug stops the command
     * before anything is deleted. Without a terminal the command stops after the preview.
     *
     * @param  string|null  $slug  Entity slug.
     * @return int Command::SUCCESS after the removal. Command::FAILURE when the slug, the entry, or the confirmation stops the command.
     */
    private function removeEntity(?string $slug): int
    {
        if ($slug === null) {
            $this->components->error('remove requires the slug.');

            return self::FAILURE;
        }

        if (preg_match('/^[a-z][a-z0-9]*(-[a-z0-9]+)*$/', $slug) !== 1) {
            $this->components->error('The slug is not valid.');

            return self::FAILURE;
        }

        $recorded = app(EntitiesDescriptor::class)->get($slug);

        if (! is_array($recorded)) {
            $this->components->error('The slug '.$slug.' is not in the directory.');

            return self::FAILURE;
        }

        $class = $this->classFromScreen($recorded['screen'] ?? null);

        if ($class === null) {
            $this->components->error('The directory entry does not name a Screen.');

            return self::FAILURE;
        }

        $plan = $this->removalPlan($class, $slug);
        $this->reportRemoval($slug, $class, $recorded, $plan);

        if (! $this->input->isInteractive()) {
            $this->components->warn('Without an interactive terminal nothing is deleted.');

            return self::FAILURE;
        }

        if (! $this->confirm('Delete these files?', false)) {
            $this->components->info('No files deleted.');

            return self::FAILURE;
        }

        app(EntitiesDescriptor::class)->forget($slug);

        foreach ([...$plan['files'], $plan['model'], ...$plan['controllerFiles'], ...$plan['views']] as $path) {
            if (is_file($path)) {
                unlink($path);
            }
        }

        foreach ($plan['directories'] as $path) {
            if (is_dir($path)) {
                File::deleteDirectory($path);
            }
        }

        $viewDirectory = resource_path('views/'.$slug);

        if (is_dir($viewDirectory) && $this->directoryIsEmpty($viewDirectory)) {
            rmdir($viewDirectory);
        }

        $controllerDirectory = app_path('Http/Controllers/Entities/'.$class);

        if (is_dir($controllerDirectory) && $this->directoryIsEmpty($controllerDirectory)) {
            rmdir($controllerDirectory);
        }

        $this->removeMenu($class, $slug);
        $this->components->info('Entity '.$slug.' removed.');

        return self::SUCCESS;
    }

    /**
     * List the paths a removal considers.
     *
     * @param  string  $class  Entity class basename.
     * @return array{files: list<string>, directories: list<string>, controllerFiles: list<string>, views: list<string>, model: string}
     */
    private function removalPlan(string $class, string $slug): array
    {
        $controllers = [];
        $views = [];

        foreach (['Index', 'Create', 'Edit', 'Delete', 'Show'] as $name) {
            $controllers[] = app_path('Http/Controllers/Entities/'.$class.'/'.$class.$name.'Controller.php');
        }

        foreach (['index', 'create', 'edit', 'show'] as $operation) {
            $views[] = resource_path('views/'.$slug.'/'.$operation.'.blade.php');
        }

        return [
            'files' => [app_path('Entities/'.$class.'Entity.php')],
            'directories' => [app_path('Entities/'.$class)],
            'controllerFiles' => $controllers,
            'views' => $views,
            'model' => app_path('Models/'.$class.'.php'),
        ];
    }

    /**
     * Print the files, the directory entry, the permissions, and the tests a removal affects.
     *
     * @param  string  $slug  Entity slug.
     * @param  string  $class  Entity class basename.
     * @param  array<string, mixed>  $recorded  Directory entry.
     * @param  array{files: list<string>, directories: list<string>, controllerFiles: list<string>, views: list<string>, model: string}  $plan  Paths from removalPlan().
     */
    private function reportRemoval(string $slug, string $class, array $recorded, array $plan): void
    {
        $this->components->info('Preview');

        foreach ([...$plan['files'], ...$plan['directories'], ...$plan['controllerFiles'], ...$plan['views'], $plan['model']] as $path) {
            if (is_file($path) || is_dir($path)) {
                $this->components->twoColumnDetail('File', $this->relative($path));
            }
        }

        $this->components->twoColumnDetail('Directory', $slug);
        $this->components->twoColumnDetail('Model', $this->relative($plan['model']).' (deleted; the database table is kept)');

        $operations = is_array($recorded['operations'] ?? null) ? $recorded['operations'] : [];
        $names = EntityRoutes::permissionNamesFor($slug, $operations, ($recorded['soft_deletes'] ?? false) === true);

        if ($names === []) {
            $this->line('No permissions to remove from the database.');
        } else {
            $this->line('Permissions to remove from the database; the package does not delete them:');

            foreach ($names as $name) {
                $this->line('  '.$name);
            }
        }

        foreach ($this->removalTests($slug, $class) as $test) {
            $this->components->twoColumnDetail('Test to keep', $this->relative($test));
        }
    }

    /**
     * Remove the marked menu block for this slug when the entity is not mentioned outside it.
     *
     * @param  string  $class  Entity class prefix.
     * @param  string  $slug  Slug whose menu markers are removed.
     */
    private function removeMenu(string $class, string $slug): void
    {
        $path = config_path('menu/top.php');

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

        $mentions = [];

        foreach (preg_split("/\r\n|\n|\r/", $outside) ?: [] as $line) {
            if (! str_contains($line, $screen) || preg_match('/^[ \t]*use [^;]*\\\\'.$screen.';[ \t]*$/', $line) === 1) {
                continue;
            }

            $mentions[] = trim($line);
        }

        if ($mentions !== []) {
            $this->components->warn('config/menu/top.php mentions '.$screen.' outside the markers. The file is not rewritten. Line to remove:');

            foreach ($mentions as $line) {
                $this->line('  '.$line);
            }

            return;
        }

        if (! $marked) {
            return;
        }

        $use = '/^[ \t]*use [^;]*\\\\'.$screen.';[ \t]*\n/m';
        file_put_contents($path, (string) preg_replace($use, '', (string) preg_replace($pattern, '', $menu, 1), 1));
    }

    /**
     * Find test files that mention this slug or entity class.
     *
     * @param  string  $slug  Slug searched as plain text.
     * @param  string  $class  Entity class prefix.
     * @return list<string> Absolute paths of matching test files.
     */
    private function removalTests(string $slug, string $class): array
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
     * Report whether a directory contains only the dot entries.
     *
     * @param  string  $path  Directory to scan.
     * @return bool True when scandir() fails or returns exactly two entries.
     */
    private function directoryIsEmpty(string $path): bool
    {
        $files = scandir($path);

        return $files === false || count($files) === 2;
    }
}
