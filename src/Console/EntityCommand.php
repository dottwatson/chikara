<?php

namespace Chikara\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use RuntimeException;

use function Laravel\Prompts\multiselect;

/**
 * Artisan command chikara:entity.
 *
 * Asks for a table, an entity name, a slug, whether a list is required, and which CRUD operations
 * to generate. It then writes the scaffold from EntityScaffolder and patches routes/chikara.php
 * and config/menu/top.php. Existing class files are left untouched unless --force is confirmed. Route
 * and menu blocks that already exist for the slug are not rewritten.
 */
class EntityCommand extends Command
{
    /**
     * @var array<string, string>
     */
    private const OPERATIONS = [
        'show' => 'Scheda',
        'create' => 'Crea',
        'update' => 'Modifica',
        'delete' => 'Cancella',
    ];

    protected $signature = 'chikara:entity {--force : Sovrascrive i file dell\'entity già presenti}';

    protected $description = 'Crea modello, lista e CRUD di una entity a partire da una tabella';

    /**
     * Ask for the scaffold inputs, write the missing files, and patch the routes and menu.
     *
     * Returns FAILURE when the database has no tables, when neither a list nor an operation was
     * chosen, when the user declines a --force overwrite, or when patching throws RuntimeException.
     * Choosing any operation turns the list on. A deleted_at column enables soft deletes. The primary
     * column is left out of the fields. When that column is seen, incrementing is taken from its
     * auto_increment flag, and primaryKind is string for varchar, char, text, tinytext, mediumtext,
     * and longtext, otherwise integer. created_at, updated_at, and deleted_at are also left out of the
     * fields. A column that ColumnField::interpret() cannot map is reported and skipped. Only a
     * single-column foreign key is stored on the field. When both created_at and updated_at exist, the
     * model uses timestamps and the separate timestamp-column list is cleared; a single one of those
     * names is passed through instead. Existing targets are listed and kept unless --force is set and
     * the overwrite is confirmed. Routes are rewritten only when the file contains neither the begin
     * marker followed by this slug and a space nor the route-name prefix chikara.{slug}. The menu is
     * rewritten only when its begin marker for the slug is absent. Those markers are left in place
     * even with --force. When the menu marker is absent and config/menu/top.php is missing or empty,
     * patching throws before the menu is changed. Each mapped column is then printed with its Italian
     * kind label.
     *
     * @return int Command::SUCCESS after the writes. Command::FAILURE when there is nothing to create, the overwrite is refused, or a patch throws RuntimeException.
     */
    public function handle(): int
    {
        $table = $this->askTable();

        if ($table === null) {
            return self::FAILURE;
        }

        $name = $this->askEntityName();
        $slug = $this->askSlug();
        $list = $this->confirm('Serve la lista?');
        $operations = $this->askOperations();

        if (! $list && $operations === []) {
            $this->components->error('Niente da creare: servono la lista, oppure scheda, crea, modifica o cancella.');

            return self::FAILURE;
        }

        if ($operations !== [] && ! $list) {
            $this->components->warn('Scheda, form e cancellazione tornano all\'elenco, quindi creo anche la lista.');
            $list = true;
        }

        $class = Str::studly($name);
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
                $this->components->warn('Colonna '.$column['name'].' ignorata.');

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

        $force = (bool) $this->option('force');
        $targets = $scaffolder->files();
        $existing = [];

        foreach (array_keys($targets) as $path) {
            if (is_file($path)) {
                $existing[] = $path;
            }
        }

        if ($existing !== [] && ! $force) {
            foreach ($existing as $path) {
                $this->components->twoColumnDetail('Già presente', $this->relative($path));
            }

            $this->components->info('I file già presenti restano. --force sovrascrive il lavoro fatto.');
        }

        if ($existing !== [] && $force) {
            $this->components->warn('--force sovrascrive tutto il lavoro già fatto su questa entity.');

            foreach ($existing as $path) {
                $this->components->twoColumnDetail('Sovrascrivo', $this->relative($path));
            }

            if (! $this->confirm('Continuo e sovrascrivo questi file?', false)) {
                return self::FAILURE;
            }
        }

        $routesPath = base_path('routes/chikara.php');
        $menuPath = config_path('menu/top.php');
        $routes = (string) file_get_contents($routesPath);
        $menu = is_file($menuPath) ? (string) file_get_contents($menuPath) : '';
        $routesPresent = str_contains($routes, "@chikara:begin {$slug} ") || str_contains($routes, "chikara.{$slug}.");
        $menuPresent = str_contains($menu, "@chikara:menu-begin {$slug}");

        if (! $routesPresent || ! $menuPresent) {
            try {
                if (! $routesPresent) {
                    $routes = $scaffolder->patchRoutes($routes);
                }

                if (! $menuPresent) {
                    if ($menu === '') {
                        throw new RuntimeException('Manca config/menu/top.php.');
                    }

                    $menu = $scaffolder->patchMenu($menu);
                }
            } catch (RuntimeException $exception) {
                $this->components->error($exception->getMessage());

                return self::FAILURE;
            }
        }

        foreach ($targets as $path => $contents) {
            if (is_file($path) && ! $force) {
                continue;
            }

            $directory = dirname($path);

            if (! is_dir($directory)) {
                mkdir($directory, 0755, true);
            }

            file_put_contents($path, $contents);
            $this->components->twoColumnDetail($force && in_array($path, $existing, true) ? 'Sovrascritto' : 'File', $this->relative($path));
        }

        if (! $routesPresent) {
            file_put_contents($routesPath, $routes);
            $this->components->twoColumnDetail('Rotte', 'routes/chikara.php');
        } else {
            $this->components->twoColumnDetail('Rotte', 'già presenti');
        }

        if (! $menuPresent) {
            file_put_contents($menuPath, $menu);
            $this->components->twoColumnDetail('Menu', 'config/menu/top.php');
        } else {
            $this->components->twoColumnDetail('Menu', 'già presente');
        }

        if ($columns === []) {
            $this->components->warn('Nessuna colonna mappabile: il form e la lista non hanno campi.');
        } else {
            foreach ($columns as $column) {
                $this->components->twoColumnDetail($column->name, $this->kindLabel($column->kind));
            }

            $label = ColumnField::labelName($columns);

            if (is_string($label)) {
                $this->components->twoColumnDetail('Etichetta', $label);
            }
        }

        return self::SUCCESS;
    }

    /**
     * Ask for a table name or its number in the printed grid.
     *
     * Table names come from the schema without schema qualification and are sorted as strings. An
     * empty database prints an error and returns null. Otherwise the grid is printed and the question
     * repeats until the answer is a table name or a 1-based index in that list.
     *
     * @return string|null The chosen table name, or null when the database has no tables.
     */
    private function askTable(): ?string
    {
        $tables = Schema::getTableListing(schemaQualified: false);
        sort($tables, SORT_STRING);

        if ($tables === []) {
            $this->components->error('Il database non ha tabelle.');

            return null;
        }

        $this->writeTableGrid($tables);

        while (true) {
            $answer = trim((string) $this->ask('Tabella'));

            if (in_array($answer, $tables, true)) {
                return $answer;
            }

            if (preg_match('/^[1-9][0-9]*$/', $answer) === 1) {
                $index = (int) $answer - 1;

                if (isset($tables[$index])) {
                    return $tables[$index];
                }
            }

            $this->components->error('Scegli il numero dell\'elenco o il nome della tabella.');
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
     * Ask which CRUD operations to generate.
     *
     * The choices are show, create, update, and delete, labeled Scheda, Crea, Modifica, and Cancella.
     * The prompt is not required, so an empty selection is returned. The result follows the order of
     * those four keys, not the order of the selection.
     *
     * @return list<string> The selected operation names.
     */
    private function askOperations(): array
    {
        $selected = multiselect(
            label: 'Cosa serve del CRUD?',
            options: self::OPERATIONS,
            required: false,
            hint: 'Spazio seleziona, invio conferma. Senza scelte non creo il CRUD.',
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
            $name = trim((string) $this->ask('Nome dell\'entity'));
            $class = Str::studly($name);

            if ($name !== '' && preg_match('/^[A-Z][A-Za-z0-9]*$/', $class) === 1) {
                return $name;
            }

            $this->components->error('Il nome deve diventare una classe PHP, per esempio Prova campi.');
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
                $this->components->error('Lo slug è minuscolo, con trattini: field-samples.');

                continue;
            }

            if (in_array($slug, ['login', 'password', 'account'], true)) {
                $this->components->error('Lo slug '.$slug.' è riservato.');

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
     * number is numero, decimal is decimale, date is data, datetime is data e ora, time is ora, boolean
     * is sì/no, and enum is scelta. Every other kind is testo.
     *
     * @param  string  $kind  Column kind from ColumnField.
     * @return string The Italian label.
     */
    private function kindLabel(string $kind): string
    {
        return match ($kind) {
            'number' => 'numero',
            'decimal' => 'decimale',
            'date' => 'data',
            'datetime' => 'data e ora',
            'time' => 'ora',
            'boolean' => 'sì/no',
            'enum' => 'scelta',
            default => 'testo',
        };
    }
}
