<?php

namespace Chikara\Console;

use RuntimeException;

class EntityScaffolder
{
    /**
     * @param  list<ColumnField>  $columns
     */
    public function __construct(
        public string $namespace,
        public string $table,
        public string $class,
        public string $singular,
        public string $plural,
        public string $slug,
        public bool $list,
        /** @var list<'show'|'create'|'update'|'delete'> */
        public array $operations,
        public bool $softDeletes,
        public ?string $primaryKey,
        public bool $incrementing,
        public array $columns,
    ) {}

    public function model(): string
    {
        $traits = $this->softDeletes ? 'use SoftDeletes;' : '';
        $imports = $this->softDeletes
            ? "use Illuminate\\Database\\Eloquent\\Model;\nuse Illuminate\\Database\\Eloquent\\SoftDeletes;"
            : 'use Illuminate\\Database\\Eloquent\\Model;';

        $primary = $this->primaryKey !== null && $this->primaryKey !== 'id'
            ? "\n    protected \$primaryKey = ".$this->string($this->primaryKey).";\n"
            : '';

        $incrementing = $this->incrementing ? '' : "\n    public \$incrementing = false;\n";

        $fillable = $this->columns === [] ? '' : implode(",\n", array_map(
            fn (ColumnField $column) => '        '.$this->string($column->name),
            $this->columns,
        )).",\n";

        $casts = '';
        $castLines = [];

        foreach ($this->columns as $column) {
            if ($column->cast !== null) {
                $castLines[] = '        '.$this->string($column->name).' => '.$this->string($column->cast);
            }
        }

        if ($castLines !== []) {
            $casts = "\n    protected \$casts = [\n".implode(",\n", $castLines).",\n    ];\n";
        }

        $traitLine = $traits === '' ? '' : "\n    {$traits}\n";

        return $this->file(<<<PHP
<?php

namespace {$this->namespace}\\Models;

{$imports}

class {$this->class} extends Model
{{$traitLine}{$primary}{$incrementing}
    protected \$table = {$this->string($this->table)};

    protected \$fillable = [
{$fillable}    ];
{$casts}}
PHP);
    }

    private function file(string $source): string
    {
        return rtrim($source)."\n";
    }

    public function dataTable(): string
    {
        $lines = [];

        foreach ($this->columns as $column) {
            $name = $this->string($column->name);
            $label = $this->string($column->label);

            if ($column->filter === null) {
                $lines[] = "            \$this->column({$name}, {$label}),";

                continue;
            }

            $filter = ["                    'type' => ".$this->string($column->filter).','];

            if ($column->filter === 'list') {
                $filter[] = "                    'options' => ".$this->shortArray($column->options).',';
            } else {
                $filter[] = "                    'placeholder' => {$label},";
            }

            $filterBody = implode("\n", $filter);
            $lines[] = <<<PHP
            \$this->column({$name}, [
                'label' => {$label},
                'filter' => [
{$filterBody}
                ],
            ]),
PHP;
        }

        $body = implode("\n", $lines);

        return $this->file(<<<PHP
<?php

namespace {$this->namespace}\\DataTables;

use {$this->namespace}\\Models\\{$this->class};
use Chikara\\DataTables\\DatatablesAdapter;
use Illuminate\\Database\\Eloquent\\Builder;
use Yajra\\DataTables\\Html\\Column;

class {$this->class}DataTable extends DatatablesAdapter
{
    /**
     * @return list<Column>
     */
    public function columns(): array
    {
        return [
{$body}
        ];
    }

    public function query(): Builder
    {
        return {$this->class}::query();
    }
}

PHP);
    }

    public function controller(): string
    {
        $uses = [];

        if ($this->needsFields()) {
            $uses[] = 'use Chikara\\Form\\Field;';
        }

        if ($this->list) {
            $uses[] = "use {$this->namespace}\\DataTables\\{$this->class}DataTable;";
        }

        if ($this->needsRequest()) {
            $uses[] = "use {$this->namespace}\\Http\\Requests\\{$this->class}Request;";
        }

        sort($uses);

        $fields = [];

        if ($this->needsFields()) {
            foreach ($this->columns as $column) {
                $fields[] = '            '.$this->fieldExpression($column).',';
            }
        }

        $operations = $this->hasEveryOperation()
            ? 'null'
            : $this->list($this->allowedOperations());

        return $this->stub('entities/entity.stub', [
            'namespace' => $this->namespace,
            'modelNamespace' => $this->namespace.'\\Models',
            'model' => $this->class,
            'uses' => implode("\n", $uses),
            'entity' => $this->class,
            'slug' => $this->string($this->slug),
            'listing' => $this->class.'DataTable',
            'permission' => 'null',
            'formRequest' => $this->needsRequest() ? $this->class.'Request::class' : 'null',
            'operations' => $operations,
            'singular' => $this->string($this->singular),
            'plural' => $this->string($this->plural),
            'fields' => implode("\n", $fields),
            'layout' => 'null',
        ]);
    }

    /**
     * @return array<string, string>
     */
    public function endpoints(): array
    {
        $files = [];

        foreach ($this->endpointMap() as $name => $parent) {
            $view = str_starts_with($parent, 'View');
            $files[$this->endpointPath($name, $view)] = $this->stub('entities/operation.controller.stub', [
                'namespace' => $this->namespace,
                'entity' => $this->class,
                'directory' => $view ? '\\View' : '',
                'entityNamespace' => $this->namespace.'\\Entities',
                'parentNamespace' => $view ? 'Chikara\\Http\\Entities\\View' : 'Chikara\\Http\\Entities',
                'parent' => $parent,
                'name' => $name,
            ]);
        }

        return $files;
    }

    public function has(string $operation): bool
    {
        return in_array($operation, $this->operations, true);
    }

    public function needsRequest(): bool
    {
        return $this->has('create') || $this->has('update');
    }

    public function needsFields(): bool
    {
        return $this->needsRequest() || $this->has('show');
    }

    public function request(): string
    {
        $usesRule = false;
        $rules = [];

        foreach ($this->columns as $column) {
            $rule = $this->ruleExpression($column, $usesRule);
            $rules[] = '            '.$this->string($column->name).' => '.$rule.',';
        }

        $import = $usesRule ? "\nuse Illuminate\\Validation\\Rule;" : '';
        $body = implode("\n", $rules);

        return $this->file(<<<PHP
<?php

namespace {$this->namespace}\\Http\\Requests;

use Illuminate\\Foundation\\Http\\FormRequest;{$import}

class {$this->class}Request extends FormRequest
{
    public function authorize(): bool
    {
        return \$this->user() !== null;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
{$body}
        ];
    }
}

PHP);
    }

    public function routeBlock(): string
    {
        $verb = $this->class;
        $lines = [];

        if ($this->list) {
            $lines[] = "            Route::get('{$this->slug}/list', [{$verb}ListController::class, '__invoke'])->name('chikara.{$this->slug}.list');";
            $lines[] = "            Route::get('{$this->slug}/view/list', [{$verb}ViewListController::class, '__invoke'])->name('chikara.{$this->slug}.view.list');";
        }

        if ($this->has('create')) {
            $lines[] = "            Route::get('{$this->slug}/create', [{$verb}CreateController::class, '__invoke'])->name('chikara.{$this->slug}.create');";
            $lines[] = "            Route::get('{$this->slug}/view/create', [{$verb}ViewCreateController::class, '__invoke'])->name('chikara.{$this->slug}.view.create');";
            $lines[] = "            Route::post('{$this->slug}/store', [{$verb}StoreController::class, '__invoke'])->name('chikara.{$this->slug}.store');";
        }

        if ($this->has('update')) {
            $lines[] = "            Route::get('{$this->slug}/edit/{id}', [{$verb}EditController::class, '__invoke'])->name('chikara.{$this->slug}.edit');";
            $lines[] = "            Route::get('{$this->slug}/view/edit/{id}', [{$verb}ViewEditController::class, '__invoke'])->name('chikara.{$this->slug}.view.edit');";
            $lines[] = "            Route::match(['put', 'patch'], '{$this->slug}/update/{id}', [{$verb}UpdateController::class, '__invoke'])->name('chikara.{$this->slug}.update');";
            $lines[] = "            Route::patch('{$this->slug}/inline/{id}', [{$verb}UpdateController::class, 'inline'])->name('chikara.{$this->slug}.inline');";
        }

        if ($this->has('delete') && $this->softDeletes) {
            $lines[] = "            Route::delete('{$this->slug}/soft-delete/{id}', [{$verb}SoftDeleteController::class, '__invoke'])->name('chikara.{$this->slug}.soft-delete');";
        }

        if ($this->has('delete')) {
            $lines[] = "            Route::delete('{$this->slug}/delete/{id}', [{$verb}DeleteController::class, '__invoke'])->name('chikara.{$this->slug}.delete');";
        }

        if ($this->has('show')) {
            $lines[] = "            Route::get('{$this->slug}/show/{id}', [{$verb}ShowController::class, '__invoke'])->name('chikara.{$this->slug}.show');";
            $lines[] = "            Route::get('{$this->slug}/view/show/{id}', [{$verb}ViewShowController::class, '__invoke'])->name('chikara.{$this->slug}.view.show');";
        }

        return implode("\n", $lines);
    }

    /**
     * @return array<string, string>
     */
    private function endpointMap(): array
    {
        $map = [];

        if ($this->list) {
            $map['List'] = 'ListController';
            $map['ViewList'] = 'ViewListController';
        }

        if ($this->has('show')) {
            $map['Show'] = 'ShowController';
            $map['ViewShow'] = 'ViewShowController';
        }

        if ($this->has('create')) {
            $map['Create'] = 'CreateController';
            $map['Store'] = 'StoreController';
            $map['ViewCreate'] = 'ViewCreateController';
        }

        if ($this->has('update')) {
            $map['Edit'] = 'EditController';
            $map['Update'] = 'UpdateController';
            $map['ViewEdit'] = 'ViewEditController';
        }

        if ($this->has('delete')) {
            $map['Delete'] = 'DeleteController';
        }

        if ($this->has('delete') && $this->softDeletes) {
            $map['SoftDelete'] = 'SoftDeleteController';
        }

        return $map;
    }

    private function endpointPath(string $name, bool $view): string
    {
        $folder = 'Http/Entities/'.$this->class.($view ? '/View' : '');

        return app_path($folder.'/'.$this->class.$name.'Controller.php');
    }

    /**
     * @param  array<string, string>  $replace
     */
    private function stub(string $name, array $replace): string
    {
        $source = (string) file_get_contents(dirname(__DIR__, 2).'/stubs/'.$name);

        foreach ($replace as $key => $value) {
            $source = str_replace('{{ '.$key.' }}', $value, $source);
        }

        return $this->file($source);
    }

    public function menuBlock(): string
    {
        $children = [];

        if ($this->list) {
            $children[] = "                    MenuItem::make('Elenco', fn () => route('chikara.{$this->slug}.view.list')),";
        }

        if ($this->has('create')) {
            $children[] = "                    MenuItem::make('Aggiungi', fn () => route('chikara.{$this->slug}.view.create')),";
        }

        $body = implode("\n", $children);

        return <<<PHP
        Chikara::menu(
            MenuItem::make({$this->string($this->plural)})
                ->children(
{$body}
                ),
        );
PHP;
    }

    public function patchRoutes(string $source): string
    {
        foreach ($this->endpointMap() as $name => $parent) {
            $view = str_starts_with($parent, 'View');
            $use = 'use '.$this->namespace.'\\Http\\Entities\\'.$this->class.($view ? '\\View\\' : '\\').$this->class.$name.'Controller;';

            if (! str_contains($source, $use)) {
                $source = $this->insertUse($source, $use);
            }
        }

        $use = "use {$this->namespace}\\Http\\Entities\\{$this->class}\\{$this->class}ListController;";

        if (! str_contains($source, $use)) {
            $last = strrpos($source, "\nuse ");

            if ($last === false) {
                throw new RuntimeException('routes/chikara.php non ha istruzioni use.');
            }

            $end = strpos($source, "\n", $last + 1);

            if ($end === false) {
                throw new RuntimeException('routes/chikara.php non ha istruzioni use.');
            }

            $source = substr($source, 0, $end + 1).$use."\n".substr($source, $end + 1);
        }

        $marker = "\n        });\n    });";
        $position = strrpos($source, $marker);

        if ($position === false) {
            throw new RuntimeException('routes/chikara.php non ha la chiusura attesa del gruppo autenticato.');
        }

        return substr($source, 0, $position)."\n".$this->routeBlock().$marker.substr($source, $position + strlen($marker));
    }

    public function patchProvider(string $source): string
    {
        if (! str_contains($source, 'use Chikara\\Chikara;')) {
            $source = $this->insertUse($source, 'use Chikara\\Chikara;');
        }

        if (! str_contains($source, 'use Chikara\\Menu\\MenuItem;')) {
            $source = $this->insertUse($source, 'use Chikara\\Menu\\MenuItem;');
        }

        $close = $this->bootClosingBrace($source);
        $lineStart = strrpos(substr($source, 0, $close), "\n");

        if ($lineStart === false) {
            throw new RuntimeException('boot() non è chiuso.');
        }

        return substr($source, 0, $lineStart + 1).$this->menuBlock()."\n".substr($source, $lineStart + 1);
    }

    public function controllerUse(): string
    {
        return "use {$this->namespace}\\Http\\Entities\\{$this->class}\\{$this->class}ListController;";
    }

    /**
     * @param  list<string>  $imports
     */
    private function useLines(array $imports): string
    {
        return implode("\n", $imports);
    }

    private function allowsMethod(): string
    {
        if ($this->hasEveryOperation()) {
            return '';
        }

        $allowed = $this->list($this->allowedOperations());

        return <<<PHP

    protected function allows(string \$operation): bool
    {
        if (! in_array(\$operation, {$allowed}, true)) {
            return false;
        }

        return parent::allows(\$operation);
    }

PHP;
    }

    private function afterSaveMethod(): string
    {
        if (! $this->needsAfterSaveRedirect()) {
            return '';
        }

        return <<<'PHP'

    protected function afterSave(Request $request, Model $model, string $status): RedirectResponse
    {
        if ($request->input('after') === 'stay' && ! $this->allows('update')) {
            $request->merge(['after' => 'index']);
        }

        if ($request->input('after') === 'create' && ! $this->allows('create')) {
            $request->merge(['after' => 'index']);
        }

        return parent::afterSave($request, $model, $status);
    }

PHP;
    }

    private function needsAfterSaveRedirect(): bool
    {
        return $this->has('create') xor $this->has('update');
    }

    private function hasEveryOperation(): bool
    {
        foreach (['show', 'create', 'update', 'delete'] as $operation) {
            if (! $this->has($operation)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @return list<string>
     */
    private function allowedOperations(): array
    {
        $allowed = $this->list ? ['list'] : [];

        foreach (['show', 'create', 'update', 'delete'] as $operation) {
            if ($this->has($operation)) {
                $allowed[] = $operation;
            }
        }

        if ($this->has('delete') && $this->softDeletes) {
            $allowed[] = 'softDelete';
        }

        return $allowed;
    }

    private function fieldExpression(ColumnField $column): string
    {
        $name = $this->string($column->name);
        $label = $this->string($column->label);

        $expression = match ($column->kind) {
            'money' => "Field::money({$name}, {$label})",
            'date' => "Field::date({$name}, {$label})",
            'boolean' => "Field::boolean({$name}, {$label})",
            'enum' => "Field::select({$name}, {$label}, ".$this->shortArray($column->options).')',
            'number' => "new Field({$name}, {$label}, 'number')",
            'datetime' => "new Field({$name}, {$label}, 'datetime-local')",
            'time' => "new Field({$name}, {$label}, 'time')",
            default => "Field::text({$name}, {$label})",
        };

        if ($column->required) {
            $expression .= '->required()';
        }

        return $expression;
    }

    private function ruleExpression(ColumnField $column, bool &$usesRule): string
    {
        $rules = [$column->required ? "'required'" : "'nullable'"];

        $rules = array_merge($rules, match ($column->kind) {
            'number' => ["'integer'"],
            'money' => ["'numeric'"],
            'date', 'datetime' => ["'date'"],
            'time' => ["'date_format:H:i'"],
            'boolean' => ["'boolean'"],
            'enum' => $this->enumRule($column, $usesRule),
            default => $column->max === null ? ["'string'"] : ["'string'", "'max:{$column->max}'"],
        });

        return '['.implode(', ', $rules).']';
    }

    /**
     * @return list<string>
     */
    private function enumRule(ColumnField $column, bool &$usesRule): array
    {
        $usesRule = true;

        return ['Rule::in('.$this->list(array_keys($column->options)).')'];
    }

    /**
     * @param  array<int|string, string>  $pairs
     */
    private function shortArray(array $pairs): string
    {
        $parts = [];

        foreach ($pairs as $key => $value) {
            $parts[] = $this->string((string) $key).' => '.$this->string((string) $value);
        }

        return '['.implode(', ', $parts).']';
    }

    /**
     * @param  list<int|string>  $values
     */
    private function list(array $values): string
    {
        return '['.implode(', ', array_map(fn (int|string $value) => $this->string((string) $value), $values)).']';
    }

    private function string(string $value): string
    {
        return "'".str_replace(['\\', "'"], ['\\\\', "\\'"], $value)."'";
    }

    private function insertUse(string $source, string $use): string
    {
        $namespace = strpos($source, 'namespace ');
        $end = strpos($source, "\n", $namespace === false ? 0 : $namespace);

        if ($end === false) {
            throw new RuntimeException('AppServiceProvider non ha un namespace.');
        }

        return substr($source, 0, $end + 1).$use."\n".substr($source, $end + 1);
    }

    private function bootClosingBrace(string $source): int
    {
        $start = strpos($source, 'function boot');

        if ($start === false) {
            throw new RuntimeException('AppServiceProvider non ha boot().');
        }

        $open = strpos($source, '{', $start);

        if ($open === false) {
            throw new RuntimeException('boot() non è chiuso.');
        }

        $depth = 0;
        $length = strlen($source);

        for ($i = $open; $i < $length; $i++) {
            if ($source[$i] === '{') {
                $depth++;
            } elseif ($source[$i] === '}') {
                $depth--;

                if ($depth === 0) {
                    return $i;
                }
            }
        }

        throw new RuntimeException('boot() non è chiuso.');
    }
}
