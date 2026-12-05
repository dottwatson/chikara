<?php

namespace Chikara\Console;

use Illuminate\Support\Str;
use RuntimeException;

class EntityScaffolder
{
    /**
     * @param  list<ColumnField>  $columns
     * @param  list<string>  $timestampColumns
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
        public bool $timestamps = false,
        public array $timestampColumns = [],
        public string $primaryKind = 'integer',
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

    public function controller(): string
    {
        $uses = [];

        if ($this->needsFields()) {
            $uses[] = 'use Chikara\\Form\\Field;';
        }

        if ($this->list) {
            $uses[] = "use {$this->namespace}\\Entities\\{$this->class}\\Definition;";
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
            'definition' => $this->list ? 'Definition::class' : 'null',
            'permission' => 'null',
            'formRequest' => $this->needsRequest() ? $this->class.'Request::class' : 'null',
            'operations' => $operations,
            'singular' => $this->string($this->singular),
            'plural' => $this->string($this->plural),
            'fields' => implode("\n", $fields),
            'layout' => 'null',
        ]);
    }

    private function dataExpression(ColumnField $column): string
    {
        $name = $this->string($column->name);

        if ($column->json) {
            $expression = "\$data->json({$name})";
        } elseif ($column->foreignTable !== null) {
            $expression = "\$data->foreignId({$name})";
        } else {
            $expression = match ($column->kind) {
                'number' => "\$data->integer({$name})",
                'money' => $this->decimalCall($column, $name),
                'date' => "\$data->date({$name})",
                'datetime' => "\$data->dateTime({$name})",
                'boolean' => "\$data->boolean({$name})",
                default => $column->max === null
                    ? "\$data->string({$name})"
                    : "\$data->string({$name}, {$column->max})",
            };
        }

        if (! $column->required) {
            $expression .= '->nullable()';
        }

        $default = $this->defaultCode($column);

        if ($default !== null) {
            $expression .= "->default({$default})";
        }

        $expression .= '->label('.$this->string($column->label).')';

        if ($column->kind === 'enum' && $column->options !== []) {
            $expression .= '->validate(Rule::in('.$this->list(array_keys($column->options)).'))';
        }

        $related = $this->relatedClass($column);

        if ($related !== null) {
            $relation = Str::camel(Str::singular((string) $column->foreignTable));
            $short = Str::afterLast($related, '\\');
            $expression .= '->belongsTo('.$this->string($relation).', '.$short.'::class)';
        }

        return $expression;
    }

    /**
     * @return list<string>
     */
    private function schemeLines(): array
    {
        $lines = [];
        $primary = $this->schemePrimaryLine();

        if ($primary !== null) {
            $lines[] = $primary;
        }

        foreach ($this->columns as $column) {
            $lines[] = '        '.$this->schemeExpression($column).';';
        }

        foreach ($this->timestampColumns as $name) {
            $lines[] = '        $scheme->dateTime('.$this->string($name).')->nullable()->form(false)->label('.$this->string(Str::headline($name)).');';
        }

        if ($this->timestamps) {
            $lines[] = '        $scheme->timestamps();';
            $lines[] = '        $scheme->attribute(\'created_at\')->listable(false);';
            $lines[] = '        $scheme->attribute(\'updated_at\')->listable(false);';
        }

        if ($this->softDeletes) {
            $lines[] = '        $scheme->softDeletes();';
        }

        return $lines;
    }

    private function schemePrimaryLine(): ?string
    {
        if ($this->primaryKey === null) {
            return null;
        }

        if ($this->primaryKey === 'id') {
            return '        $scheme->id()->form(false)->listable(false);';
        }

        $name = $this->string($this->primaryKey);
        $call = $this->primaryKind === 'string'
            ? "\$scheme->string({$name})"
            : "\$scheme->integer({$name})";

        return '        '.$call.'->form(false)->listable(false);';
    }

    private function schemeExpression(ColumnField $column): string
    {
        return str_replace('$data->', '$scheme->', $this->dataExpression($column));
    }

    /**
     * @return list<string>
     */
    private function attributeLines(): array
    {
        $lines = [];

        foreach ($this->columns as $column) {
            $lines[] = '            $scheme->attribute('.$this->string($column->name).'),';
        }

        return $lines;
    }

    /**
     * @return list<string>
     */
    private function indexColumnLines(): array
    {
        $lines = [];

        foreach ($this->columns as $column) {
            $lines[] = '        $list->column('.$this->string($column->name).')->label('.$this->string($column->label).')->editor(false);';
        }

        return $lines;
    }

    /**
     * @return list<string>
     */
    private function filterLines(): array
    {
        $lines = [];

        foreach ($this->columns as $column) {
            $name = $this->string($column->name);

            if (in_array($column->kind, ['boolean', 'enum'], true) && $column->options !== []) {
                $options = [];

                foreach ($column->options as $value => $label) {
                    $options[] = $this->string((string) $value).' => '.$this->string((string) $label);
                }

                $lines[] = '        $filters->filter('.$name.')->type(\'select\')->options([\'options\' => ['.implode(', ', $options).']]);';

                continue;
            }

            $lines[] = '        $filters->filter('.$name.')->options([\'placeholder\' => '.$this->string($column->label).']);';
        }

        return $lines;
    }

    private function decimalCall(ColumnField $column, string $name): string
    {
        $precision = $column->precision ?? 8;
        $scale = $column->scale ?? 2;

        return "\$data->decimal({$name}, {$precision}, {$scale})";
    }

    private function defaultCode(ColumnField $column): ?string
    {
        if (! $column->hasDefault) {
            return null;
        }

        $value = $column->default;

        if ($column->kind === 'boolean') {
            return in_array($value, [1, '1', true], true) ? 'true' : 'false';
        }

        if (is_int($value) || is_float($value)) {
            return (string) $value;
        }

        if (! is_string($value)) {
            return null;
        }

        if (is_numeric($value) && in_array($column->kind, ['number', 'money'], true)) {
            return $value;
        }

        return $this->string($value);
    }

    private function relatedClass(ColumnField $column): ?string
    {
        if ($column->foreignTable === null || $column->foreignTable === '') {
            return null;
        }

        $class = $this->namespace.'\\Models\\'.Str::studly(Str::singular($column->foreignTable));

        return class_exists($class) ? $class : null;
    }

    public function definition(): string
    {
        $uses = [];
        $usesRule = false;

        foreach ($this->columns as $column) {
            if ($column->kind === 'enum') {
                $usesRule = true;
            }

            $model = $this->relatedClass($column);

            if ($model !== null && $model !== $this->namespace.'\\Models\\'.$this->class) {
                $uses[$model] = 'use '.$model.';';
            }
        }

        if ($usesRule) {
            $uses[] = 'use Illuminate\\Validation\\Rule;';
        }

        sort($uses);
        $imports = $uses === [] ? '' : implode("\n", $uses)."\n";

        return $this->stub('entities/definition.stub', [
            'namespace' => $this->namespace,
            'modelNamespace' => $this->namespace.'\\Models',
            'model' => $this->class,
            'entity' => $this->class,
            'uses' => $imports,
            'singular' => $this->string($this->singular),
            'plural' => $this->string($this->plural),
            'route' => $this->string($this->slug),
            'scheme' => implode("\n", $this->schemeLines()),
        ]);
    }

    public function indexClass(): string
    {
        return $this->stub('entities/index.stub', [
            'namespace' => $this->namespace,
            'entity' => $this->class,
            'columns' => implode("\n", $this->indexColumnLines()),
            'order' => implode(', ', array_map(
                fn (ColumnField $column): string => $this->string($column->name),
                $this->columns,
            )),
            'filters' => implode("\n", $this->filterLines()),
        ]);
    }

    public function formClass(string $name, string $parent): string
    {
        return $this->stub('entities/create.stub', [
            'namespace' => $this->namespace,
            'entity' => $this->class,
            'parent' => $parent,
            'name' => $name,
            'attributes' => implode("\n", $this->attributeLines()),
        ]);
    }

    public function showClass(): string
    {
        return $this->stub('entities/show.stub', [
            'namespace' => $this->namespace,
            'entity' => $this->class,
        ]);
    }

    public function deleteClass(): string
    {
        return $this->stub('entities/delete.stub', [
            'namespace' => $this->namespace,
            'entity' => $this->class,
        ]);
    }

    /**
     * @return array<string, string>
     */
    public function files(): array
    {
        $files = [
            app_path('Models/'.$this->class.'.php') => $this->model(),
            app_path('Entities/'.$this->class.'Entity.php') => $this->controller(),
            app_path('Entities/'.$this->class.'/Definition.php') => $this->definition(),
        ];

        if ($this->list) {
            $files[app_path('Entities/'.$this->class.'/Index.php')] = $this->indexClass();
        }

        if ($this->has('create') || $this->has('show')) {
            $files[app_path('Entities/'.$this->class.'/Create.php')] = $this->formClass('Create', 'EntityCreate');
        }

        if ($this->has('update')) {
            $files[app_path('Entities/'.$this->class.'/Update.php')] = $this->formClass('Update', 'EntityUpdate');
        }

        if ($this->has('delete')) {
            $files[app_path('Entities/'.$this->class.'/Delete.php')] = $this->deleteClass();
        }

        if ($this->has('show')) {
            $files[app_path('Entities/'.$this->class.'/Show.php')] = $this->showClass();
        }

        $files = array_merge($files, $this->endpoints());

        if ($this->needsRequest()) {
            $files[app_path('Http/Requests/'.$this->class.'Request.php')] = $this->request();
        }

        return $files;
    }

    /**
     * @return array<string, string>
     */
    public function endpoints(): array
    {
        $files = [];

        foreach (array_keys($this->endpointMap()) as $name) {
            $uses = in_array($name, ['Create', 'Update', 'Delete', 'Show'], true)
                ? "use {$this->namespace}\\Entities\\{$this->class}\\Definition;\n"
                : '';
            $files[$this->endpointPath($name, false)] = $this->stub('entities/operation.controller.stub', [
                'namespace' => $this->namespace,
                'entity' => $this->class,
                'directory' => '',
                'entityNamespace' => $this->namespace.'\\Entities',
                'uses' => $uses,
                'parentNamespace' => 'Chikara\\Http\\Controllers',
                'parent' => 'EntityController',
                'name' => $name,
                'invoke' => $this->endpointInvoke($name),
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
            $lines[] = "            Route::match(['get', 'post'], '{$this->slug}/rows', [{$verb}IndexController::class, 'rows'])->name('chikara.{$this->slug}.rows');";
            $lines[] = "            Route::get('{$this->slug}', [{$verb}IndexController::class, 'index'])->name('chikara.{$this->slug}.index');";
        }

        if ($this->has('create') || $this->has('update')) {
            $controller = $this->has('create') ? $verb.'CreateController' : $verb.'UpdateController';
            $lines[] = "            Route::get('{$this->slug}/relations/{column}', [{$controller}::class, 'relations'])->name('chikara.{$this->slug}.relations');";
        }

        if ($this->has('create')) {
            $lines[] = "            Route::get('{$this->slug}/create', [{$verb}CreateController::class, 'create'])->name('chikara.{$this->slug}.create');";
            $lines[] = "            Route::post('{$this->slug}/store', [{$verb}CreateController::class, 'store'])->name('chikara.{$this->slug}.store');";
        }

        if ($this->has('update')) {
            $lines[] = "            Route::get('{$this->slug}/edit/{id}', [{$verb}UpdateController::class, 'edit'])->name('chikara.{$this->slug}.edit');";
            $lines[] = "            Route::match(['put', 'patch'], '{$this->slug}/update/{id}', [{$verb}UpdateController::class, 'update'])->name('chikara.{$this->slug}.update');";
            $lines[] = "            Route::patch('{$this->slug}/inline/{id}', [{$verb}UpdateController::class, 'inline'])->name('chikara.{$this->slug}.inline');";
        }

        if ($this->has('delete') && $this->softDeletes) {
            $lines[] = "            Route::delete('{$this->slug}/soft-delete/{id}', [{$verb}DeleteController::class, 'softDelete'])->name('chikara.{$this->slug}.soft-delete');";
        }

        if ($this->has('delete')) {
            $lines[] = "            Route::delete('{$this->slug}/delete/{id}', [{$verb}DeleteController::class, 'delete'])->name('chikara.{$this->slug}.delete');";
        }

        if ($this->has('show')) {
            $lines[] = "            Route::get('{$this->slug}/show/{id}', [{$verb}ShowController::class, 'show'])->name('chikara.{$this->slug}.show');";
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
            $map['Index'] = 'Operation';
        }

        if ($this->has('show')) {
            $map['Show'] = 'Operation';
        }

        if ($this->has('create')) {
            $map['Create'] = 'Operation';
        }

        if ($this->has('update')) {
            $map['Update'] = 'Operation';
        }

        if ($this->has('delete')) {
            $map['Delete'] = 'Operation';
        }

        return $map;
    }

    private function endpointInvoke(string $name): string
    {
        $softDelete = $this->softDeletes
            ? "\n\n    public function softDelete(Definition \$definition, \\Illuminate\\Http\\Request \$request, string \$id): \\Illuminate\\Http\\RedirectResponse\n    {\n        \$this->authorizeOperation('softDelete');\n\n        return \$definition->getDeleteDefinition()->archive(\$request, \$id);\n    }"
            : '';

        return match ($name) {
            'Index' => '',
            'Create' => <<<'PHP'
    public function create(Definition $definition): \Illuminate\View\View
    {
        $this->authorizeOperation('create');

        return view('chikara::entity.page', [
            'title' => __('chikara::chikara.create').' '.$definition::$singular,
            'cancelUrl' => route('chikara.'.$definition::$route.'.index'),
            'form' => $definition->getCreateDefinition()->buildForm(),
        ]);
    }

    public function store(Definition $definition, \Illuminate\Http\Request $request): \Illuminate\Http\RedirectResponse
    {
        $this->authorizeOperation('create');

        return $definition->getCreateDefinition()->persist($request);
    }

PHP,
            'Update' => <<<'PHP'
    public function edit(Definition $definition, string $id): \Illuminate\View\View
    {
        $this->authorizeOperation('update');

        return view('chikara::entity.page', [
            'title' => __('chikara::chikara.edit').' '.$definition::$singular,
            'cancelUrl' => route('chikara.'.$definition::$route.'.index'),
            'form' => $definition->getEditDefinition()->buildForm($id),
        ]);
    }

    public function update(Definition $definition, \Illuminate\Http\Request $request, string $id): \Illuminate\Http\RedirectResponse
    {
        $this->authorizeOperation('update');

        return $definition->getEditDefinition()->persist($request, $id);
    }

    public function inline(\Illuminate\Http\Request $request, string $id): \Illuminate\Contracts\Support\Responsable
    {
        return $this->inlineRecord($request, $id);
    }

PHP,
            'Delete' => <<<PHP
    public function delete(Definition \$definition, \\Illuminate\\Http\\Request \$request, string \$id): \\Illuminate\\Http\\RedirectResponse
    {
        \$this->authorizeOperation('delete');

        return \$definition->getDeleteDefinition()->remove(\$request, \$id);
    }{$softDelete}

PHP,
            'Show' => <<<'PHP'
    public function show(Definition $definition, string $id): \Illuminate\View\View
    {
        $this->authorizeOperation('show');

        return view('chikara::entity.show', [
            'title' => $this->screen()->singular(),
            'model' => $this->find($id),
            'fields' => $definition->getShowDefinition()->fields(),
            'editUrl' => $this->permitted('update') ? route($this->routeName('edit'), ['id' => $id]) : null,
            'backUrl' => (string) $this->screenUrl('index'),
        ]);
    }

PHP,
            default => "    public function handle(): void\n    {\n    }\n",
        };
    }

    private function endpointPath(string $name, bool $view): string
    {
        $folder = 'Http/Controllers/Entities/'.$this->class.($view ? '/View' : '');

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
            $children[] = "                    MenuItem::make('Elenco', fn () => route('chikara.{$this->slug}.index')),";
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
        foreach ($this->endpointMap() as $name => $parent) {
            $view = str_starts_with($parent, 'View');
            $use = 'use '.$this->namespace.'\\Http\\Controllers\\Entities\\'.$this->class.($view ? '\\View\\' : '\\').$this->class.$name.'Controller;';

            if (! str_contains($source, $use)) {
                $source = $this->insertUse($source, $use);
            }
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
        return "use {$this->namespace}\\Http\\Controllers\\Entities\\{$this->class}\\{$this->class}ListController;";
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
