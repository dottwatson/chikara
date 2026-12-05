<?php

namespace Chikara\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use RuntimeException;

use function Laravel\Prompts\multiselect;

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
        $providerPath = app_path('Providers/AppServiceProvider.php');
        $routes = (string) file_get_contents($routesPath);
        $provider = (string) file_get_contents($providerPath);
        $routesPresent = str_contains($routes, "chikara.{$slug}.");
        $menuPresent = str_contains($provider, "chikara.{$slug}.index") || str_contains($provider, "chikara.{$slug}.create");

        if (! $routesPresent || ! $menuPresent) {
            try {
                if (! $routesPresent) {
                    $routes = $scaffolder->patchRoutes($routes);
                }

                if (! $menuPresent) {
                    $provider = $scaffolder->patchProvider($provider);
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
            file_put_contents($providerPath, $provider);
            $this->components->twoColumnDetail('Menu', 'app/Providers/AppServiceProvider.php');
        } else {
            $this->components->twoColumnDetail('Menu', 'già presente');
        }

        if ($columns === []) {
            $this->components->warn('Nessuna colonna mappabile: il form e la lista non hanno campi.');
        } else {
            foreach ($columns as $column) {
                $this->components->twoColumnDetail($column->name, $this->kindLabel($column->kind));
            }
        }

        return self::SUCCESS;
    }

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
     * @param  list<string>  $tables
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
     * @return list<string>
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

    private function primaryColumn(string $table): ?string
    {
        foreach (Schema::getIndexes($table) as $index) {
            if ($index['primary'] && count($index['columns']) === 1) {
                return $index['columns'][0];
            }
        }

        return null;
    }

    private function relative(string $path): string
    {
        return ltrim(str_replace(base_path(), '', $path), '/');
    }

    private function kindLabel(string $kind): string
    {
        return match ($kind) {
            'number' => 'numero',
            'money' => 'importo',
            'date' => 'data',
            'datetime' => 'data e ora',
            'time' => 'ora',
            'boolean' => 'sì/no',
            'enum' => 'scelta',
            default => 'testo',
        };
    }
}
