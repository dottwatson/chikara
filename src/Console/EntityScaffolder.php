<?php

namespace Chikara\Console;

use Illuminate\Support\Str;
use RuntimeException;

/**
 * Builds the PHP source for one generated entity and the text patched into its routes and menu.
 *
 * The constructor stores the table, class name, slug, operations, and column descriptions. The
 * public generators return model, definition, index, form, show, delete, and controller source.
 * files() maps each of those to an application path. patchRoutes() and patchMenu() return edited
 * copies of the route and menu files and do not write them.
 */
class EntityScaffolder
{
    /**
     * Store the table, naming, operations, and columns the generators read.
     *
     * @param string $namespace Namespace written into the generated classes, without a trailing backslash.
     * @param string $table Table name assigned to the model.
     * @param string $class Short class name shared by the model, the entity, and the controllers.
     * @param string $singular Singular label passed through to the entity controller stub.
     * @param string $plural Plural label quoted into the generated menu group.
     * @param string $slug Route slug, and the name used in the route and menu markers.
     * @param bool $list True includes the index class, the index controller, and the list routes.
     * @param list<'show'|'create'|'update'|'delete'> $operations Selected operations. show adds the detail, create adds the create form, update adds the edit form, and delete adds deletion.
     * @param bool $softDeletes True adds SoftDeletes on the model, softDeletes() on the scheme, and an archive method in the delete controller source.
     * @param string|null $primaryKey Single primary-key column, or null when there is none. The value id is not repeated as a model property.
     * @param bool $incrementing False writes public $incrementing = false on the model. True writes no incrementing property.
     * @param list<ColumnField> $columns Columns written into fillable, casts, the scheme, the form, the index, and the filters.
     * @param bool $timestamps True adds timestamps() to the scheme and marks created_at and updated_at as not listable. Defaults to false.
     * @param list<string> $timestampColumns Date-time column names emitted individually on the scheme. Defaults to an empty list.
     * @param string $primaryKind string renders a non-id primary key with scheme string(). Every other value, including the default integer, renders it with scheme integer().
     *
     * @return void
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

    /**
     * Build the Eloquent model source for this entity.
     *
     * Soft deletes add the SoftDeletes import and trait. A primary key other than null or id sets
     * $primaryKey. A non-incrementing model sets $incrementing to false. $fillable lists every column
     * name. $casts lists columns whose cast is not null, and is omitted when none have a cast. The
     * table property is always set. The source is returned with one trailing newline.
     *
     * @return string Model class source.
     */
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

    /**
     * Trim trailing whitespace from generated source and end it with one newline.
     *
     * @param string $source Class or snippet source, including a heredoc body.
     *
     * @return string The same source without trailing whitespace, plus a final newline.
     */
    private function file(string $source): string
    {
        return rtrim($source)."\n";
    }

    /**
     * Fill the entity controller stub.
     *
     * When the list is enabled, the stub also imports the entity Definition class and the definition
     * replacement is Definition::class. Otherwise that import is empty and the replacement is the text
     * null. The slug, singular label, and plural label are written as quoted PHP strings.
     *
     * @return string Contents of entities/entity.stub after replacement.
     */
    public function controller(): string
    {
        $uses = [];

        if ($this->list) {
            $uses[] = "use {$this->namespace}\\Entities\\{$this->class}\\Definition;";
        }

        return $this->stub('entities/entity.stub', [
            'namespace' => $this->namespace,
            'modelNamespace' => $this->namespace.'\\Models',
            'model' => $this->class,
            'uses' => $uses === [] ? '' : implode("\n", $uses)."\n",
            'entity' => $this->class,
            'slug' => $this->string($this->slug),
            'definition' => $this->list ? 'Definition::class' : 'null',
            'singular' => $this->string($this->singular),
            'plural' => $this->string($this->plural),
        ]);
    }

    /**
     * Build the $data field chain for one column.
     *
     * A json column calls json(). Otherwise a column with a foreign table calls foreignId(). Otherwise
     * the kind selects integer(), decimal(), date(), dateTime(), boolean(), or string(). string()
     * receives the max length when max is not null. A column that is not required appends nullable().
     * A non-null defaultCode() result appends default(). label() is always appended. An enum with at
     * least one option appends validate(Rule::in()) of the option keys. When relatedClass() returns a
     * model, belongsTo() is appended with the camel singular of the foreign table and the model's
     * short class name.
     *
     * @param ColumnField $column Column whose name, kind, json flag, foreign table, required flag, default, label, max, and options are read.
     *
     * @return string PHP expression beginning with $data-> and containing no trailing semicolon.
     */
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
     * Build the body lines of the generated scheme method.
     *
     * The primary-key line is included when schemePrimaryLine() returns one. Each column then
     * contributes its scheme expression. Each name in timestampColumns becomes a nullable dateTime
     * that is hidden on the form, labeled with its headline text. When timestamps is true,
     * timestamps() is added and created_at and updated_at are marked not listable. When soft deletes
     * are enabled, softDeletes() is added. Those branches are independent, so timestamp columns and
     * timestamps() can both appear.
     *
     * @return list<string> Indented PHP statements, each ending with a semicolon.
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

    /**
     * Build the scheme line for the primary key, or return null when there is none.
     *
     * A primary key named id uses id(). Any other primary key uses string() when primaryKind is
     * string, and integer() otherwise. The line is hidden on the form and on the list.
     *
     * @return string|null One indented statement, or null when primaryKey is null.
     */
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

    /**
     * Turn the $data field chain for one column into a $scheme chain.
     *
     * @param ColumnField $column Column passed to dataExpression().
     *
     * @return string The data expression with each $data-> prefix replaced by $scheme->.
     */
    private function schemeExpression(ColumnField $column): string
    {
        return str_replace('$data->', '$scheme->', $this->dataExpression($column));
    }

    /**
     * Build the form attribute lines, one per column.
     *
     * @return list<string> Lines of the form $scheme->attribute('name'), including the trailing comma.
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
     * Build the index column lines, one per column.
     *
     * Every line sets the column label and disables the inline editor.
     *
     * @return list<string> Lines of the form $list->column('name')->label('label')->editor(false);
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
     * Build one index filter line per column.
     *
     * A boolean column becomes a select of 0 and 1, labeled with the chikara no and yes translations.
     * An enum that has options becomes a select of those quoted values and labels. Every other column,
     * including an enum with no options, becomes a filter whose placeholder is the column label.
     *
     * @return list<string> Indented $filters->filter() statements.
     */
    private function filterLines(): array
    {
        $lines = [];

        foreach ($this->columns as $column) {
            $name = $this->string($column->name);

            if ($column->kind === 'boolean') {
                $lines[] = '        $filters->filter('.$name.')->type(\'select\')->options([\'options\' => [\'0\' => __(\'chikara::chikara.no\'), \'1\' => __(\'chikara::chikara.yes\')]]);';

                continue;
            }

            if ($column->kind === 'enum' && $column->options !== []) {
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

    /**
     * Build the decimal() call for a money column.
     *
     * @param ColumnField $column Column whose precision and scale are read. A null precision becomes 8 and a null scale becomes 2.
     * @param string $name Column name already wrapped as a quoted PHP string.
     *
     * @return string A $data->decimal() call with the name, precision, and scale.
     */
    private function decimalCall(ColumnField $column, string $name): string
    {
        $precision = $column->precision ?? 8;
        $scale = $column->scale ?? 2;

        return "\$data->decimal({$name}, {$precision}, {$scale})";
    }

    /**
     * Build the PHP literal for a column default, or null when the column should not emit one.
     *
     * A column without hasDefault returns null. A boolean becomes true only for 1, the string 1, or
     * true, and false for every other stored default. An int or float is written unquoted. A non-
     * string other than those returns null, so no default is emitted. A numeric string whose kind is
     * number or money is written unquoted. Any other string is quoted.
     *
     * @param ColumnField $column Column whose hasDefault, default, and kind are read.
     *
     * @return string|null PHP literal such as true, 10, or 'open', or null when the chain should omit default().
     */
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

    /**
     * Resolve the model class named by a column's foreign table.
     *
     * An empty or null foreign table returns null. Otherwise the class is this namespace plus Models
     * plus the studly singular of the foreign table. The class name is returned only when
     * class_exists() reports it.
     *
     * @param ColumnField $column Column whose foreignTable is read.
     *
     * @return string|null Fully qualified model class, or null when there is no foreign table or class_exists() does not find the class.
     */
    private function relatedClass(ColumnField $column): ?string
    {
        if ($column->foreignTable === null || $column->foreignTable === '') {
            return null;
        }

        $class = $this->namespace.'\\Models\\'.Str::studly(Str::singular($column->foreignTable));

        return class_exists($class) ? $class : null;
    }

    /**
     * Fill the definition stub, including related-model imports and the scheme body.
     *
     * Every enum column causes a Rule import, whether or not it has options. Each related model
     * returned by relatedClass() is imported, except this entity's own model. The imports are sorted.
     * The scheme replacement is the scheme lines joined by newlines.
     *
     * @return string Contents of entities/definition.stub after replacement.
     */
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
            'scheme' => implode("\n", $this->schemeLines()),
        ]);
    }

    /**
     * Fill the index stub with the column lines, the default order, and the filters.
     *
     * The order is the quoted column names, separated by commas, in column order. An entity with no
     * columns leaves the order and both line lists empty.
     *
     * @return string Contents of entities/index.stub after replacement.
     */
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

    /**
     * Fill the create-form stub for either the create or the edit class.
     *
     * @param string $name Generated class name, Create or Edit.
     * @param string $parent Parent class short name written into the stub, EntityCreate or EntityEdit.
     *
     * @return string Contents of entities/create.stub after replacement. The attributes replacement is the attribute lines joined by newlines.
     */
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

    /**
     * Fill the show stub with this entity's namespace and class name.
     *
     * @return string Contents of entities/show.stub after replacement.
     */
    public function showClass(): string
    {
        return $this->stub('entities/show.stub', [
            'namespace' => $this->namespace,
            'entity' => $this->class,
        ]);
    }

    /**
     * Fill the delete stub with this entity's namespace and class name.
     *
     * @return string Contents of entities/delete.stub after replacement.
     */
    public function deleteClass(): string
    {
        return $this->stub('entities/delete.stub', [
            'namespace' => $this->namespace,
            'entity' => $this->class,
        ]);
    }

    /**
     * Map each generated class to the application path where the command writes it.
     *
     * The model, the entity controller, and the definition are always included. The index is included
     * when the list is enabled. Create is included when create or show is enabled. Edit is included
     * when update is enabled. Delete is included when delete is enabled. Show is included when show is
     * enabled. endpoints() is merged last, so a shared path would keep the endpoint source.
     *
     * @return array<string, string> Absolute path keys and PHP source values.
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
            $files[app_path('Entities/'.$this->class.'/Edit.php')] = $this->formClass('Edit', 'EntityEdit');
        }

        if ($this->has('delete')) {
            $files[app_path('Entities/'.$this->class.'/Delete.php')] = $this->deleteClass();
        }

        if ($this->has('show')) {
            $files[app_path('Entities/'.$this->class.'/Show.php')] = $this->showClass();
        }

        return array_merge($files, $this->endpoints());
    }

    /**
     * Build one operation controller source file for each selected endpoint.
     *
     * Each controller imports the entity class and EntityController. Create, Edit, Delete, and Show
     * also import the Definition. Fully qualified Illuminate names inside the invoke source are added
     * to the imports and shortened to their class basename. The imports are made unique and sorted.
     * Index has an empty invoke body. The result fills entities/operation.controller.stub.
     *
     * @return array<string, string> Absolute controller path keys and PHP source values.
     */
    public function endpoints(): array
    {
        $files = [];

        foreach ($this->endpointNames() as $name) {
            $imports = [
                "{$this->namespace}\\Entities\\{$this->class}Entity",
                'Chikara\\Http\\Controllers\\EntityController',
            ];

            if (in_array($name, ['Create', 'Edit', 'Delete', 'Show'], true)) {
                $imports[] = "{$this->namespace}\\Entities\\{$this->class}\\Definition";
            }

            $invoke = (string) preg_replace_callback(
                '/\\\\(Illuminate(?:\\\\\w+)+)/',
                function (array $match) use (&$imports): string {
                    $imports[] = $match[1];

                    return substr($match[1], (int) strrpos($match[1], '\\') + 1);
                },
                $this->endpointInvoke($name),
            );

            $imports = array_values(array_unique($imports));
            sort($imports);
            $invoke = trim($invoke, "\n");

            $files[$this->endpointPath($name)] = $this->stub('entities/operation.controller.stub', [
                'namespace' => $this->namespace,
                'entity' => $this->class,
                'uses' => implode('
', array_map(fn (string $import): string => "use {$import};", $imports)),
                'parent' => 'EntityController',
                'name' => $name,
                'invoke' => $invoke === '' ? '' : "\n".$invoke."\n",
            ]);
        }

        return $files;
    }

    /**
     * Report whether one operation was selected.
     *
     * @param string $operation Operation name compared to the stored list, usually show, create, update, or delete.
     *
     * @return bool True when the name is in operations, compared strictly.
     */
    public function has(string $operation): bool
    {
        return in_array($operation, $this->operations, true);
    }

    /**
     * Render the route block EntityRoutes would write for this entity.
     *
     * @return string The block from EntityRoutes::block(), including its begin and end markers. The list flag, operations, and soft-delete flag are passed through.
     */
    public function routeBlock(): string
    {
        return EntityRoutes::block($this->slug, $this->class, $this->list, $this->operations, $this->softDeletes);
    }

    /**
     * List the operation-controller suffixes this entity needs, in insertion order.
     *
     * Index is included when the list is enabled, Show when show is selected, Create when create is
     * selected, Edit when update is selected, and Delete when delete is selected.
     *
     * @return list<string> Zero or more of Index, Show, Create, Edit, and Delete.
     */
    private function endpointNames(): array
    {
        $names = [];

        foreach (['Index' => $this->list, 'Show' => $this->has('show'), 'Create' => $this->has('create'), 'Edit' => $this->has('update'), 'Delete' => $this->has('delete')] as $name => $wanted) {
            if ($wanted) {
                $names[] = $name;
            }
        }

        return $names;
    }

    /**
     * Return the controller method source inserted for one operation name.
     *
     * Index returns an empty string. Create returns the create and store methods. Edit returns the
     * edit, update, and inline methods. Delete returns the delete method, and also a softDelete method
     * that calls archive() when soft deletes are enabled. Show returns the show method. Any other name
     * returns an empty handle method. Those declarations are text for the generated controller, not
     * methods of this class.
     *
     * @param string $name Suffix from endpointNames(), or any other string that falls through to the empty handle method.
     *
     * @return string Method source, or an empty string for Index.
     */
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
            'title' => __('chikara::chikara.create').' '.$this->screen()->singular(),
            'cancelUrl' => route($this->routeName('index')),
            'form' => $definition->getCreateDefinition()->buildForm(),
        ]);
    }

    public function store(Definition $definition, \Illuminate\Http\Request $request): \Illuminate\Http\RedirectResponse
    {
        $this->authorizeOperation('store');

        return $definition->getCreateDefinition()->persist($request);
    }

PHP,
            'Edit' => <<<'PHP'
    public function edit(Definition $definition, string $id): \Illuminate\View\View
    {
        $this->authorizeOperation('edit');

        return view('chikara::entity.page', [
            'title' => __('chikara::chikara.edit').' '.$this->screen()->singular(),
            'cancelUrl' => route($this->routeName('index')),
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
            'editUrl' => $this->permitted('edit') ? route($this->routeName('edit'), ['id' => $id]) : null,
            'backUrl' => (string) $this->screenUrl('index'),
        ]);
    }

PHP,
            default => "    public function handle(): void\n    {\n    }\n",
        };
    }

    /**
     * Build the application path of one operation controller.
     *
     * @param string $name Suffix such as Index or Edit.
     *
     * @return string Absolute path under Http/Controllers/Entities/{class}/{class}{name}Controller.php.
     */
    private function endpointPath(string $name): string
    {
        $folder = 'Http/Controllers/Entities/'.$this->class;

        return app_path($folder.'/'.$this->class.$name.'Controller.php');
    }

    /**
     * Read a package stub and replace every {{ key }} placeholder.
     *
     * The stub path is the package stubs directory plus the given name. Each replacement is
     * substituted literally. file_get_contents() is cast to string, so a missing stub becomes empty
     * source. The result is trimmed and given one trailing newline.
     *
     * @param string $name Stub path relative to the package stubs directory, such as entities/index.stub.
     * @param array<string, string> $replace Map of placeholder names to the text that replaces {{ name }}.
     *
     * @return string Finished source with one trailing newline.
     */
    private function stub(string $name, array $replace): string
    {
        $source = (string) file_get_contents(dirname(__DIR__, 2).'/stubs/'.$name);

        foreach ($replace as $key => $value) {
            $source = str_replace('{{ '.$key.' }}', $value, $source);
        }

        return $this->file($source);
    }

    /**
     * Build the menu snippet inserted between the menu markers for this slug.
     *
     * The group is named with the quoted plural label, uses priority 100, and is placed in the top
     * bar. When the list is enabled it chains list() with the label Elenco, the list icon, and order
     * 1. When create is selected it chains create() with the label Aggiungi and the plus icon.
     * Create's order is 2 when the list entry exists and 1 otherwise. With neither entry, the group
     * has no further calls.
     *
     * @return string PHP statements from the menu-begin comment through the menu-end comment.
     */
    public function menuBlock(): string
    {
        $calls = [];
        $order = 1;
        $screen = '\\'.$this->namespace.'\\Entities\\'.$this->class.'Entity::class';

        if ($this->list) {
            $calls[] = "        ->list({$screen}, 'Elenco', 'list', {$order})";
            $order++;
        }

        if ($this->has('create')) {
            $calls[] = "        ->create({$screen}, 'Aggiungi', 'plus', {$order})";
        }

        $body = implode("\n", $calls);

        return <<<PHP
    // @chikara:menu-begin {$this->slug}
    \$menu->group({$this->string($this->plural)}, 100)
        ->position('topbar')
{$body};
    // @chikara:menu-end {$this->slug}
PHP;
    }

    /**
     * Insert this entity's controller imports and route block into a routes file.
     *
     * A use line is added for each endpoint controller that is not already present. The block is
     * inserted immediately before the last }); in the file, which is treated as the end of
     * Chikara::routes(). An empty route block returns the source after those imports and does not
     * insert a block. Throws RuntimeException when Chikara::routes() is missing, when }); is missing,
     * or when that }); occurs before the marker.
     *
     * @param string $source Current contents of routes/chikara.php.
     *
     * @return string Source with the imports and, unless the block is empty, the route block inserted.
     */
    public function patchRoutes(string $source): string
    {
        foreach ($this->endpointNames() as $name) {
            $use = 'use '.$this->namespace.'\\Http\\Controllers\\Entities\\'.$this->class.'\\'.$this->class.$name.'Controller;';

            if (! str_contains($source, $use)) {
                $source = $this->insertUse($source, $use);
            }
        }

        $marker = 'Chikara::routes(function (): void {';
        $start = strpos($source, $marker);
        $close = strrpos($source, '});');

        if ($start === false || $close === false || $close < $start) {
            throw new RuntimeException('routes/chikara.php non chiama Chikara::routes().');
        }

        $block = $this->routeBlock();

        if ($block === '') {
            return $source;
        }

        return substr($source, 0, $close).$block."\n".substr($source, $close);
    }

    /**
     * Insert the Chikara menu imports and this entity's menu block into a menu file.
     *
     * use Chikara\Chikara and use Chikara\Menu\Menu are added when missing. The block is inserted at
     * the start of the line that closes Chikara::menu(). Throws RuntimeException when Chikara::menu()
     * is missing, when that call's brace never closes, or when no newline precedes the closing brace.
     *
     * @param string $source Current contents of routes/menu.php.
     *
     * @return string Source with the imports and the menu block inserted.
     */
    public function patchMenu(string $source): string
    {
        if (! str_contains($source, 'use Chikara\\Chikara;')) {
            $source = $this->insertUse($source, 'use Chikara\\Chikara;');
        }

        if (! str_contains($source, 'use Chikara\\Menu\\Menu;')) {
            $source = $this->insertUse($source, 'use Chikara\\Menu\\Menu;');
        }

        $marker = 'Chikara::menu(function (Menu $menu): void {';
        $start = strpos($source, $marker);

        if ($start === false) {
            throw new RuntimeException('routes/menu.php non chiama Chikara::menu().');
        }

        $close = $this->closingBrace($source, $start);
        $lineStart = strrpos(substr($source, 0, $close), "\n");

        if ($lineStart === false) {
            throw new RuntimeException('routes/menu.php non chiude Chikara::menu().');
        }

        return substr($source, 0, $lineStart + 1).$this->menuBlock()."\n".substr($source, $lineStart + 1);
    }

    /**
     * Join import lines with newlines.
     *
     * @param list<string> $imports Lines to join, in the given order. An empty list yields an empty string.
     *
     * @return string The lines separated by newlines, with no added use keyword and no trailing newline.
     */
    private function useLines(array $imports): string
    {
        return implode("\n", $imports);
    }

    /**
     * Return generated afterSave source when create and update are not both selected, or an empty
     * string.
     *
     * The returned text is a protected method for a generated class, not a method of this class. It
     * rewrites the request input after from stay to index when update is not allowed, and from create
     * to index when create is not allowed, then returns the parent result. When
     * needsAfterSaveRedirect() is false, the result is empty.
     *
     * @return string Method source including its leading blank line, or an empty string.
     */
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

    /**
     * Report whether exactly one of create and update is selected.
     *
     * @return bool True when one of the two operations is present and the other is absent.
     */
    private function needsAfterSaveRedirect(): bool
    {
        return $this->has('create') xor $this->has('update');
    }

    /**
     * Build a PHP array literal of quoted strings.
     *
     * @param list<int|string> $values Values cast to strings and then quoted. Integer keys of an enum are quoted too.
     *
     * @return string A bracketed list such as ['open', 'closed'].
     */
    private function list(array $values): string
    {
        return '['.implode(', ', array_map(fn (int|string $value) => $this->string((string) $value), $values)).']';
    }

    /**
     * Wrap a value as a single-quoted PHP string.
     *
     * Backslashes and single quotes are escaped. No other characters are escaped.
     *
     * @param string $value Raw text to quote.
     *
     * @return string The text inside single quotes.
     */
    private function string(string $value): string
    {
        return "'".str_replace(['\\', "'"], ['\\\\', "\\'"], $value)."'";
    }

    /**
     * Insert one use statement after the namespace line.
     *
     * The search starts at the first occurrence of "namespace ". When that text is absent, it starts
     * at the beginning of the file. The statement is placed after the next newline. Throws
     * RuntimeException when that span contains no newline.
     *
     * @param string $source PHP file contents.
     * @param string $use A complete use statement, without a trailing newline.
     *
     * @return string Source with the use line inserted.
     */
    private function insertUse(string $source, string $use): string
    {
        $namespace = strpos($source, 'namespace ');
        $end = strpos($source, "\n", $namespace === false ? 0 : $namespace);

        if ($end === false) {
            throw new RuntimeException('Il file non ha un namespace.');
        }

        return substr($source, 0, $end + 1).$use."\n".substr($source, $end + 1);
    }

    /**
     * Find the closing brace that matches the first opening brace at or after a start index.
     *
     * Braces inside strings and comments are counted like any other brace. Throws RuntimeException
     * when no opening brace exists at or after the start, or when the depth never returns to zero.
     *
     * @param string $source File contents to scan.
     * @param int $start Byte offset at which the search for { begins.
     *
     * @return int Byte offset of the matching closing brace.
     */
    private function closingBrace(string $source, int $start): int
    {
        $open = strpos($source, '{', $start);

        if ($open === false) {
            throw new RuntimeException('routes/menu.php non chiude Chikara::menu().');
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

        throw new RuntimeException('routes/menu.php non chiude Chikara::menu().');
    }
}
