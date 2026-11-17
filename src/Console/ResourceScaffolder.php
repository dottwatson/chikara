<?php

namespace Chikara\Console;

use RuntimeException;

class ResourceScaffolder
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
use Chikara\\DataTables\\ResourceTable;
use Illuminate\\Database\\Eloquent\\Builder;
use Yajra\\DataTables\\Html\\Column;

class {$this->class}DataTable extends ResourceTable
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
        $imports = ["use {$this->namespace}\\Models\\{$this->class};"];

        if ($this->list) {
            $imports[] = "use {$this->namespace}\\DataTables\\{$this->class}DataTable;";
        }

        if ($this->needsRequest()) {
            $imports[] = "use {$this->namespace}\\Http\\Requests\\{$this->class}Request;";
        }

        if ($this->needsFields() && $this->columns !== []) {
            $imports[] = 'use Chikara\\Form\\Field;';
        }

        $imports[] = 'use Chikara\\Http\\Controllers\\ResourceController;';

        if ($this->needsAfterSaveRedirect()) {
            $imports[] = 'use Illuminate\\Database\\Eloquent\\Model;';
            $imports[] = 'use Illuminate\\Http\\RedirectResponse;';
            $imports[] = 'use Illuminate\\Http\\Request;';
        }

        sort($imports);

        $dataTable = $this->list
            ? "\n        \$this->dataTable = {$this->class}DataTable::class;"
            : '';

        $formRequest = $this->needsRequest() ? <<<PHP

    protected function formRequest(): ?string
    {
        return {$this->class}Request::class;
    }

PHP : '';

        $fields = [];

        if ($this->needsFields()) {
            foreach ($this->columns as $column) {
                $fields[] = '            '.$this->fieldExpression($column).',';
            }
        }

        $fieldBody = implode("\n", $fields);

        return $this->file(<<<PHP
<?php

namespace {$this->namespace}\\Http\\Controllers\\Admin;

{$this->useLines($imports)}

class {$this->class}Controller extends ResourceController
{
    protected function initialize(): void
    {
        \$this->slug = {$this->string($this->slug)};
        \$this->model = {$this->class}::class;{$dataTable}
        \$this->singular = {$this->string($this->singular)};
        \$this->plural = {$this->string($this->plural)};
    }
{$formRequest}{$this->allowsMethod()}{$this->afterSaveMethod()}
    protected function fields(): array
    {
        return [
{$fieldBody}
        ];
    }
}

PHP);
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
        $controller = "{$this->class}Controller";
        $lines = [];

        if ($this->list) {
            $lines[] = "            Route::get('{$this->slug}/data', [{$controller}::class, 'data'])->name('chikara.{$this->slug}.data');";
            $lines[] = "            Route::get('{$this->slug}', [{$controller}::class, 'list'])->name('chikara.{$this->slug}.list');";
        }

        if ($this->has('create')) {
            $lines[] = "            Route::get('{$this->slug}/create', [{$controller}::class, 'create'])->name('chikara.{$this->slug}.create');";
            $lines[] = "            Route::post('{$this->slug}', [{$controller}::class, 'store'])->name('chikara.{$this->slug}.store');";
        }

        if ($this->has('update')) {
            $lines[] = "            Route::get('{$this->slug}/{id}/edit', [{$controller}::class, 'edit'])->name('chikara.{$this->slug}.edit');";
            $lines[] = "            Route::match(['put', 'patch'], '{$this->slug}/{id}', [{$controller}::class, 'update'])->name('chikara.{$this->slug}.update');";
            $lines[] = "            Route::patch('{$this->slug}/{id}/inline', [{$controller}::class, 'inline'])->name('chikara.{$this->slug}.inline');";
        }

        if ($this->has('delete') && $this->softDeletes) {
            $lines[] = "            Route::delete('{$this->slug}/{id}/soft', [{$controller}::class, 'softDelete'])->name('chikara.{$this->slug}.softDelete');";
        }

        if ($this->has('delete')) {
            $lines[] = "            Route::delete('{$this->slug}/{id}', [{$controller}::class, 'delete'])->name('chikara.{$this->slug}.delete');";
        }

        if ($this->has('show')) {
            $lines[] = "            Route::get('{$this->slug}/{id}', [{$controller}::class, 'show'])->name('chikara.{$this->slug}.show');";
        }

        return implode("\n", $lines);
    }

    public function menuBlock(): string
    {
        $children = [];

        if ($this->list) {
            $children[] = "                    MenuItem::make('Elenco', fn () => route('chikara.{$this->slug}.list')),";
        }

        if ($this->has('create')) {
            $children[] = "                    MenuItem::make('Aggiungi', fn () => route('chikara.{$this->slug}.create')),";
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
        $use = "use {$this->namespace}\\Http\\Controllers\\Admin\\{$this->class}Controller;";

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
        return "use {$this->namespace}\\Http\\Controllers\\Admin\\{$this->class}Controller;";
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
