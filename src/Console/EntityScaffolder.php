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
 * copies of the route and menu files and do not write them. syncRoutes() and syncMenu() make an
 * existing block match the selected operations: missing routes and menu children are added, and
 * generated routes and children that were not selected are removed.
 */
class EntityScaffolder
{
    /**
     * Store the table, naming, operations, and columns the generators read.
     *
     * @param  string  $namespace  Namespace written into the generated classes, without a trailing backslash.
     * @param  string  $table  Table name assigned to the model.
     * @param  string  $class  Short class name shared by the model, the entity, and the controllers.
     * @param  string  $singular  Singular label passed through to the entity controller stub.
     * @param  string  $plural  Plural label quoted into the generated menu group.
     * @param  string  $slug  Route slug, and the name used in the route and menu markers.
     * @param  bool  $list  True includes the index class, the index controller, and the list routes.
     * @param  list<'show'|'create'|'update'|'inline'|'delete'>  $operations  Selected operations. show adds the detail, create adds the create form, update adds the edit form, inline adds the cell save, and delete adds deletion.
     * @param  bool  $softDeletes  True adds SoftDeletes on the model, softDeletes() on the scheme, and an archive method in the delete controller source.
     * @param  string|null  $primaryKey  Single primary-key column, or null when there is none. The value id is not repeated as a model property.
     * @param  bool  $incrementing  False writes public $incrementing = false on the model. True writes no incrementing property.
     * @param  list<ColumnField>  $columns  Columns written into fillable, casts, the scheme, the form, the index, and the filters.
     * @param  bool  $timestamps  True adds timestamps() to the scheme and marks created_at and updated_at as not listable. Defaults to false.
     * @param  list<string>  $timestampColumns  Date-time column names emitted individually on the scheme. Defaults to an empty list.
     * @param  string  $primaryKind  string renders a non-id primary key with scheme string(). Every other value, including the default integer, renders it with scheme integer().
     * @param  array<string, string>  $relationLabels  Column name to the related table's label column. A column absent from this map does not get belongsTo() on the scheme. The model method is still generated when the related class exists.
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
        /** @var list<'show'|'create'|'update'|'inline'|'delete'> */
        public array $operations,
        public bool $softDeletes,
        public ?string $primaryKey,
        public bool $incrementing,
        public array $columns,
        public bool $timestamps = false,
        public array $timestampColumns = [],
        public string $primaryKind = 'integer',
        /** @var array<string, string> */
        public array $relationLabels = [],
    ) {}

    /**
     * Build the Eloquent model source for this entity.
     *
     * Soft deletes add the SoftDeletes import and trait. A primary key other than null or id sets
     * $primaryKey. A non-incrementing model sets $incrementing to false. When timestamps is false the
     * model sets $timestamps to false. $fillable lists every column name. $casts lists a json column
     * as array and every other column whose cast is not null, and is omitted when that list is empty.
     * Each related class that exists becomes a belongsTo method, including when the scheme does not
     * call belongsTo(). The table property is always set. The source is returned with one trailing
     * newline.
     *
     * @return string Model class source.
     */
    public function model(): string
    {
        $traits = $this->softDeletes ? 'use SoftDeletes;' : '';
        $imports = ['use Illuminate\\Database\\Eloquent\\Model;'];

        if ($this->relationNames() !== []) {
            $imports[] = 'use Illuminate\\Database\\Eloquent\\Relations\\BelongsTo;';
        }

        if ($this->softDeletes) {
            $imports[] = 'use Illuminate\\Database\\Eloquent\\SoftDeletes;';
        }

        $imports = implode("\n", $imports);

        $primary = $this->primaryKey !== null && $this->primaryKey !== 'id'
            ? "\n    protected \$primaryKey = ".$this->string($this->primaryKey).";\n"
            : '';

        $incrementing = $this->incrementing ? '' : "\n    public \$incrementing = false;\n";
        $timestamps = $this->timestamps ? '' : "\n    public \$timestamps = false;\n";

        $fillable = $this->columns === [] ? '' : implode(",\n", array_map(
            fn (ColumnField $column) => '        '.$this->string($column->name),
            $this->columns,
        )).",\n";

        $casts = '';
        $castLines = [];

        foreach ($this->columns as $column) {
            $cast = $column->json ? 'array' : $column->cast;

            if ($cast !== null) {
                $castLines[] = '        '.$this->string($column->name).' => '.$this->string($cast);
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
{{$traitLine}{$primary}{$incrementing}{$timestamps}
    protected \$table = {$this->string($this->table)};

    protected \$fillable = [
{$fillable}    ];
{$casts}{$this->relationMethodSource()}}
PHP);
    }

    /**
     * Trim trailing whitespace from generated source and end it with one newline.
     *
     * @param  string  $source  Class or snippet source, including a heredoc body.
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
     * least one option appends validate(Rule::in()) of the option keys. belongsTo() is appended only
     * when relatedClass() returns a model and relationLabel() returns a column. The relation name is
     * the same one relationNames() gives the model method.
     *
     * @param  ColumnField  $column  Column whose name, kind, json flag, foreign table, required flag, default, label, max, and options are read.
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
                'decimal' => $this->decimalCall($column, $name),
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
        $label = $this->relationLabel($column);

        if ($related !== null && $label !== null) {
            $relation = $this->relationNames()[$column->name];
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
     * @param  ColumnField  $column  Column passed to dataExpression().
     * @return string The data expression with each $data-> prefix replaced by $scheme->.
     */
    private function schemeExpression(ColumnField $column): string
    {
        return str_replace('$data->', '$scheme->', $this->dataExpression($column));
    }

    /**
     * Build the form attribute statements, one column at a time.
     *
     * Each statement stores the attribute and appends it to $attributes. A foreign column whose
     * relationLabel() is set also calls setting('label') on its field.
     *
     * @return list<string> Indented PHP statements.
     */
    private function attributeLines(): array
    {
        $lines = [];

        foreach ($this->columns as $column) {
            $lines[] = '        $attribute = $scheme->attribute('.$this->string($column->name).');';
            $label = $this->relationLabel($column);

            if ($label !== null && $this->relatedClass($column) !== null) {
                $lines[] = '        $attribute->field()->setting(\'label\', '.$this->string($label).');';
            }

            $lines[] = '        $attributes[] = $attribute;';
        }

        return $lines;
    }

    /**
     * Build the index column lines, one per column.
     *
     * Every line sets the column label. The inline editor stays off, which is the column default.
     *
     * @return list<string> Lines of the form $list->column('name')->label('label');
     */
    private function indexColumnLines(): array
    {
        $lines = [];

        foreach ($this->columns as $column) {
            $lines[] = '        $list->column('.$this->string($column->name).')->label('.$this->string($column->label).');';
        }

        return $lines;
    }

    /**
     * Build one index filter line per column.
     *
     * A boolean column becomes a select of 0 and 1, labeled with the chikara no and yes translations.
     * An enum that has options becomes a select of those quoted values and labels. A column with a
     * foreign table is skipped, so the relation filter keeps its default options. Every other column,
     * including an enum with no options, becomes a filter whose placeholder is the column label.
     *
     * @return list<string> Indented $filters->filter() statements.
     */
    private function filterLines(): array
    {
        $lines = [];

        foreach ($this->columns as $column) {
            if ($column->foreignTable !== null) {
                continue;
            }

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
     * Build the decimal() call for a decimal column.
     *
     * @param  ColumnField  $column  Column whose precision and scale are read. A null precision becomes 8 and a null scale becomes 2.
     * @param  string  $name  Column name already wrapped as a quoted PHP string.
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
     * number or decimal is written unquoted. Any other string is quoted.
     *
     * @param  ColumnField  $column  Column whose hasDefault, default, and kind are read.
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

        if (is_numeric($value) && in_array($column->kind, ['number', 'decimal'], true)) {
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
     * @param  ColumnField  $column  Column whose foreignTable is read.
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
     * Return the label column recorded for one foreign column.
     *
     * @param  ColumnField  $column  Column whose name is looked up in relationLabels.
     * @return string|null The label column, or null when this column has no recorded label.
     */
    private function relationLabel(ColumnField $column): ?string
    {
        $label = $this->relationLabels[$column->name] ?? null;

        return is_string($label) && $label !== '' ? $label : null;
    }

    /**
     * Map each foreign column that has a related class to its Eloquent method name.
     *
     * The name is the camel singular of the foreign table when the column is that name plus _id.
     * Otherwise it is the camel form of the column without a trailing _id. A name already used by
     * an earlier column becomes the camel form of the whole column name.
     *
     * @return array<string, string> Column name to method name. Columns without a related class are absent.
     */
    private function relationNames(): array
    {
        $names = [];
        $used = [];

        foreach ($this->columns as $column) {
            if ($this->relatedClass($column) === null) {
                continue;
            }

            $name = $this->relationName($column);

            if (isset($used[$name])) {
                $name = Str::camel($column->name);
            }

            $used[$name] = true;
            $names[$column->name] = $name;
        }

        return $names;
    }

    /**
     * Choose the Eloquent method name for one foreign column before collision handling.
     *
     * @param  ColumnField  $column  Column whose name and foreign table are read.
     * @return string A camel method name. An empty foreign table still returns a camel name.
     */
    private function relationName(ColumnField $column): string
    {
        $fromTable = Str::camel(Str::singular((string) $column->foreignTable));

        if ($column->name === Str::snake($fromTable).'_id') {
            return $fromTable;
        }

        $fromColumn = Str::camel((string) Str::beforeLast($column->name, '_id'));

        return $fromColumn !== '' ? $fromColumn : $fromTable;
    }

    /**
     * Build the belongsTo methods appended to the model.
     *
     * @return string Method source, each method starting with a blank line, or an empty string when there are no related classes.
     */
    private function relationMethodSource(): string
    {
        $methods = '';

        foreach ($this->relationNames() as $column => $relation) {
            $field = null;

            foreach ($this->columns as $candidate) {
                if ($candidate->name === $column) {
                    $field = $candidate;
                    break;
                }
            }

            if ($field === null) {
                continue;
            }

            $related = $this->relatedClass($field);

            if ($related === null) {
                continue;
            }

            $short = Str::afterLast($related, '\\');
            $methods .= "\n    public function {$relation}(): BelongsTo\n    {\n        return \$this->belongsTo({$short}::class, {$this->string($field->name)});\n    }\n";
        }

        return $methods;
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
        $label = ColumnField::labelName($this->columns);

        return $this->stub('entities/definition.stub', [
            'namespace' => $this->namespace,
            'modelNamespace' => $this->namespace.'\\Models',
            'model' => $this->class,
            'entity' => $this->class,
            'uses' => $imports,
            'label' => $label === null ? '' : "\n    public static ?string \$label = {$this->string($label)};\n",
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
     * @param  string  $name  Generated class name, Create or Edit.
     * @param  string  $parent  Parent class short name written into the stub, EntityCreate or EntityEdit.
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
     * when update or inline is enabled. Delete is included when delete is enabled. Show is included when show is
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

        if ($this->has('update') || $this->has('inline')) {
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
     * List every operation class and controller this entity can have.
     *
     * The list does not depend on the selected operations. It covers Index, Create, Edit, Show, and
     * Delete, each with its controller.
     *
     * @return list<string> Absolute paths.
     */
    public function operationPaths(): array
    {
        $paths = [];

        foreach (['Index', 'Create', 'Edit', 'Show', 'Delete'] as $name) {
            $paths[] = app_path('Entities/'.$this->class.'/'.$name.'.php');
            $paths[] = app_path('Http/Controllers/Entities/'.$this->class.'/'.$this->class.$name.'Controller.php');
        }

        return $paths;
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
     * @param  string  $operation  Operation name compared to the stored list, usually show, create, update, or delete.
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
     * selected, Edit when update or inline is selected, and Delete when delete is selected.
     *
     * @return list<string> Zero or more of Index, Show, Create, Edit, and Delete.
     */
    private function endpointNames(): array
    {
        $names = [];

        foreach (['Index' => $this->list, 'Show' => $this->has('show'), 'Create' => $this->has('create'), 'Edit' => $this->has('update') || $this->has('inline'), 'Delete' => $this->has('delete')] as $name => $wanted) {
            if ($wanted) {
                $names[] = $name;
            }
        }

        return $names;
    }

    /**
     * Return the controller method source inserted for one operation name.
     *
     * Index returns an empty string. Create returns the create and store methods. Edit returns edit
     * and update when update is selected, and inline when inline is selected. Delete returns the delete method, and also a softDelete method
     * that calls archive() when soft deletes are enabled. Show returns the show method. Any other name
     * returns an empty handle method. Those declarations are text for the generated controller, not
     * methods of this class.
     *
     * @param  string  $name  Suffix from endpointNames(), or any other string that falls through to the empty handle method.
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
            'Edit' => $this->editEndpoint(),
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

        $model = $this->find($id);

        return view('chikara::entity.show', [
            'title' => $this->screen()->singular(),
            'model' => $model,
            'fields' => $definition->getShowDefinition()->fields(),
            'boards' => $definition->getShowDefinition()->boards($model),
            'editUrl' => $this->permitted('edit') ? $this->screenUrl('edit', $id) : null,
            'backUrl' => (string) $this->screenUrl('index'),
        ]);
    }

PHP,
            default => "    public function handle(): void\n    {\n    }\n",
        };
    }

    /**
     * Return the edit-controller methods for the selected operations.
     *
     * update writes edit() and update(). inline writes inline(). A selection with both keeps the
     * form methods first. The declarations are text for the generated controller.
     *
     * @return string Method source. Empty when neither update nor inline was selected.
     */
    private function editEndpoint(): string
    {
        $methods = [];

        if ($this->has('update')) {
            $methods[] = <<<'PHP'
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
PHP;
        }

        if ($this->has('inline')) {
            $methods[] = <<<'PHP'
    public function inline(\Illuminate\Http\Request $request, string $id): \Illuminate\Contracts\Support\Responsable
    {
        return $this->inlineRecord($request, $id);
    }
PHP;
        }

        return implode("\n\n", $methods);
    }

    /**
     * Build the application path of one operation controller.
     *
     * @param  string  $name  Suffix such as Index or Edit.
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
     * @param  string  $name  Stub path relative to the package stubs directory, such as entities/index.stub.
     * @param  array<string, string>  $replace  Map of placeholder names to the text that replaces {{ name }}.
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
     * The element is named with the quoted plural label. When the list is enabled it adds an index
     * child labelled Elenco, with the list icon. When create is selected it adds a create child
     * labelled Aggiungi, with the plus icon, after the list child. With neither entry, children is
     * empty. The screen class is a fully qualified ::class constant, so the config file needs no import.
     *
     * @return string PHP array element from the menu-begin comment through the menu-end comment.
     */
    public function menuBlock(): string
    {
        $children = [];
        $screen = '\\'.$this->namespace.'\\Entities\\'.$this->class.'Entity::class';

        if ($this->list) {
            $children[] = "            ['screen' => {$screen}, 'action' => 'index', 'label' => 'Elenco', 'icon' => 'list'],";
        }

        if ($this->has('create')) {
            $children[] = "            ['screen' => {$screen}, 'action' => 'create', 'label' => 'Aggiungi', 'icon' => 'plus'],";
        }

        $body = implode("\n", $children);

        return <<<PHP
    // @chikara:menu-begin {$this->slug}
    [
        'label' => {$this->string($this->plural)},
        'children' => [
{$body}
        ],
    ],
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
     * @param  string  $source  Current contents of routes/chikara.php.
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
            throw new RuntimeException('routes/chikara.php does not call Chikara::routes().');
        }

        $block = $this->routeBlock();

        if ($block === '') {
            return $source;
        }

        return substr($source, 0, $close).$block."\n".substr($source, $close);
    }

    /**
     * Add the controller imports and routes that the slug's existing block does not register.
     *
     * A missing controller use is placed after the last use of this entity's controllers, or after
     * the namespace line when none of those uses exist. The route statements come from
     * EntityRoutes::integrate(). A source without this slug's route markers is returned with the
     * imports added and no route statements.
     *
     * @param  string  $source  Current contents of routes/chikara.php.
     * @return string Source with the missing imports and routes inserted.
     */
    public function integrateRoutes(string $source): string
    {
        foreach ($this->endpointNames() as $name) {
            $use = 'use '.$this->namespace.'\\Http\\Controllers\\Entities\\'.$this->class.'\\'.$this->class.$name.'Controller;';
            $source = $this->insertControllerUse($source, $use);
        }

        return EntityRoutes::integrate($source, $this->slug, $this->class, $this->list, $this->operations, $this->softDeletes);
    }

    /**
     * Make the route file match the selected list and operations.
     *
     * When the slug has no begin marker, the whole block is inserted. When the marker exists, generated
     * routes that are no longer selected are removed and the missing ones are inserted. A block that
     * loses every route, and whose selection is empty, is removed with its markers. Controller imports
     * that no longer appear in the file are removed. Custom route names inside the block stay.
     *
     * @param  string  $source  Current contents of routes/chikara.php.
     * @return string Source that registers the selected operations.
     */
    public function syncRoutes(string $source): string
    {
        $marker = "// @chikara:begin {$this->slug} ";

        if (! str_contains($source, $marker)) {
            if (! $this->list && $this->operations === []) {
                return $source;
            }

            return $this->patchRoutes($source);
        }

        $source = EntityRoutes::withdraw($source, $this->slug, $this->list, $this->operations);

        if (! $this->list && $this->operations === [] && ! EntityRoutes::blockHasRoute($source, $this->slug)) {
            $source = EntityRoutes::strip($source, $this->slug);
        }

        $source = $this->pruneControllerUses($source);

        if (! str_contains($source, $marker)) {
            return $source;
        }

        return $this->integrateRoutes($source);
    }

    /**
     * Add the Elenco and Aggiungi children that the slug's menu block does not already list.
     *
     * Index is added when the list is enabled. Create is added when that operation is selected, after
     * the list child when that child is present. A source without this slug's menu markers, or
     * without a children list, is returned unchanged.
     *
     * @param  string  $source  Current contents of config/menu/top.php.
     * @return string Source with the missing children inserted.
     */
    public function integrateMenu(string $source): string
    {
        $begin = "// @chikara:menu-begin {$this->slug}";
        $end = "// @chikara:menu-end {$this->slug}";
        $start = strpos($source, $begin);
        $finish = strpos($source, $end);

        if ($start === false || $finish === false || $finish < $start) {
            return $source;
        }

        $block = substr($source, $start, $finish - $start);
        $screen = '\\'.$this->namespace.'\\Entities\\'.$this->class.'Entity::class';
        $hasIndex = str_contains($block, "'action' => 'index'");
        $lines = [];

        if ($this->list && ! $hasIndex) {
            $lines[] = "            ['screen' => {$screen}, 'action' => 'index', 'label' => 'Elenco', 'icon' => 'list'],";
        }

        if ($this->has('create') && ! str_contains($block, "'action' => 'create'")) {
            $lines[] = "            ['screen' => {$screen}, 'action' => 'create', 'label' => 'Aggiungi', 'icon' => 'plus'],";
        }

        if ($lines === []) {
            return $source;
        }

        $children = strpos($source, '        ],', $start);

        if ($children === false || $children > $finish) {
            return $source;
        }

        return substr($source, 0, $children).implode("\n", $lines)."\n".substr($source, $children);
    }

    /**
     * Make the menu block match the selected list and create operation.
     *
     * Elenco is removed when the list is off and Aggiungi is removed when create is off. A missing
     * child is then inserted. When neither child is selected and the block has no other child, the
     * marked block is removed. When the markers are absent and a child is selected, the block is
     * inserted. An empty menu file in that case throws RuntimeException.
     *
     * @param  string  $source  Current contents of config/menu/top.php.
     * @return string Source whose menu matches the selection.
     */
    public function syncMenu(string $source): string
    {
        $begin = "// @chikara:menu-begin {$this->slug}";

        if (! str_contains($source, $begin)) {
            if (! $this->list && ! $this->has('create')) {
                return $source;
            }

            if (trim($source) === '') {
                throw new RuntimeException('config/menu/top.php is missing.');
            }

            return $this->patchMenu($source);
        }

        $source = $this->withoutMenuChildren($source);
        $block = $this->menuSlice($source);

        if (! $this->list && ! $this->has('create') && ! str_contains($block, "'action' =>")) {
            return $this->stripMenu($source);
        }

        return $this->integrateMenu($source);
    }

    /**
     * Remove the Elenco and Aggiungi lines that the selection no longer includes.
     *
     * Lines outside this slug's menu markers are left in place.
     *
     * @param  string  $source  Menu file contents.
     * @return string Source without the dropped children.
     */
    private function withoutMenuChildren(string $source): string
    {
        $begin = "// @chikara:menu-begin {$this->slug}";
        $end = "// @chikara:menu-end {$this->slug}";
        $start = strpos($source, $begin);
        $finish = strpos($source, $end);

        if ($start === false || $finish === false || $finish < $start) {
            return $source;
        }

        $block = substr($source, $start, $finish - $start);

        if (! $this->list) {
            $block = (string) preg_replace("/^.*'action' => 'index'.*\n/m", '', $block);
        }

        if (! $this->has('create')) {
            $block = (string) preg_replace("/^.*'action' => 'create'.*\n/m", '', $block);
        }

        return substr($source, 0, $start).$block.substr($source, $finish);
    }

    /**
     * Return the text between this slug's menu markers.
     *
     * @param  string  $source  Menu file contents.
     * @return string The marked text, or an empty string when a marker is missing.
     */
    private function menuSlice(string $source): string
    {
        $begin = "// @chikara:menu-begin {$this->slug}";
        $end = "// @chikara:menu-end {$this->slug}";
        $start = strpos($source, $begin);
        $finish = strpos($source, $end);

        if ($start === false || $finish === false || $finish < $start) {
            return '';
        }

        return substr($source, $start, $finish - $start);
    }

    /**
     * Remove this slug's menu markers and the element between them.
     *
     * @param  string  $source  Menu file contents.
     * @return string Source without that marked block.
     */
    private function stripMenu(string $source): string
    {
        $pattern = '/^[ \t]*\/\/ @chikara:menu-begin '.preg_quote($this->slug, '/').'[ \t]*\n.*?^[ \t]*\/\/ @chikara:menu-end '.preg_quote($this->slug, '/').'[ \t]*\n?/ms';

        return (string) preg_replace($pattern, '', $source, 1);
    }

    /**
     * Insert one controller use beside the uses this entity already has.
     *
     * When the statement is already present the source is returned unchanged. Otherwise it is placed
     * after the last use of this entity's controllers. When that entity has no use yet, the statement
     * is inserted with insertUse().
     *
     * @param  string  $source  PHP file contents.
     * @param  string  $use  A complete use statement, without a trailing newline.
     * @return string Source with the use line present.
     */
    private function insertControllerUse(string $source, string $use): string
    {
        if (str_contains($source, $use)) {
            return $source;
        }

        $prefix = 'use '.$this->namespace.'\\Http\\Controllers\\Entities\\'.$this->class.'\\';
        $last = strrpos($source, $prefix);

        if ($last === false) {
            return $this->insertUse($source, $use);
        }

        $lineEnd = strpos($source, "\n", $last);

        if ($lineEnd === false) {
            return $source."\n".$use."\n";
        }

        return substr($source, 0, $lineEnd + 1).$use."\n".substr($source, $lineEnd + 1);
    }

    /**
     * Remove controller imports that the route file no longer references.
     *
     * Index, Create, Edit, Delete, and Show are checked. A use stays when the controller short name
     * still appears as a ::class reference or before a dot.
     *
     * @param  string  $source  Route file contents.
     * @return string Source without the unused imports.
     */
    private function pruneControllerUses(string $source): string
    {
        foreach (['Index', 'Create', 'Edit', 'Delete', 'Show'] as $name) {
            $short = $this->class.$name.'Controller';

            if (str_contains($source, $short.'::class') || str_contains($source, $short.'.')) {
                continue;
            }

            $source = (string) preg_replace('/^use [^;]*\\\\'.$short.';\n/m', '', $source);
        }

        return $source;
    }

    /**
     * Insert this entity's menu block into a top-bar config file.
     *
     * The block is inserted immediately before the last line whose trimmed text is ];. Throws
     * RuntimeException when that line is missing.
     *
     * @param  string  $source  Current contents of config/menu/top.php.
     * @return string Source with the menu block inserted.
     */
    public function patchMenu(string $source): string
    {
        $lines = preg_split("/\r\n|\n|\r/", $source);

        if ($lines === false) {
            throw new RuntimeException('config/menu/top.php does not return an array.');
        }

        $close = null;

        for ($i = count($lines) - 1; $i >= 0; $i--) {
            if (trim($lines[$i]) === '];') {
                $close = $i;

                break;
            }
        }

        if ($close === null) {
            throw new RuntimeException('config/menu/top.php does not return an array.');
        }

        $block = preg_split("/\r\n|\n|\r/", rtrim($this->menuBlock(), "\r\n")) ?: [];
        array_splice($lines, $close, 0, $block);
        $patched = implode("\n", $lines);

        return str_ends_with($source, "\n") ? $patched."\n" : $patched;
    }

    /**
     * Join import lines with newlines.
     *
     * @param  list<string>  $imports  Lines to join, in the given order. An empty list yields an empty string.
     * @return string The lines separated by newlines, with no added use keyword and no trailing newline.
     */
    private function useLines(array $imports): string
    {
        return implode("\n", $imports);
    }

    /**
     * Build a PHP array literal of quoted strings.
     *
     * @param  list<int|string>  $values  Values cast to strings and then quoted. Integer keys of an enum are quoted too.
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
     * @param  string  $value  Raw text to quote.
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
     * @param  string  $source  PHP file contents.
     * @param  string  $use  A complete use statement, without a trailing newline.
     * @return string Source with the use line inserted.
     */
    private function insertUse(string $source, string $use): string
    {
        $namespace = strpos($source, 'namespace ');
        $end = strpos($source, "\n", $namespace === false ? 0 : $namespace);

        if ($end === false) {
            throw new RuntimeException('The file has no namespace.');
        }

        return substr($source, 0, $end + 1).$use."\n".substr($source, $end + 1);
    }
}
