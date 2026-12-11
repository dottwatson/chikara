<?php

namespace Chikara\DataTables;

use Chikara\Console\ColumnField;
use Chikara\DataTables\Editors\BooleanEditor;
use Chikara\DataTables\Editors\DateEditor;
use Chikara\DataTables\Editors\DateTimeEditor;
use Chikara\DataTables\Editors\DecimalEditor;
use Chikara\DataTables\Editors\EmailEditor;
use Chikara\DataTables\Editors\NumberEditor;
use Chikara\DataTables\Editors\TextareaEditor;
use Chikara\DataTables\Editors\TextEditor;
use Chikara\DataTables\Editors\TimeEditor;
use Chikara\Support\SchemaInspector;
use Closure;
use Illuminate\Database\Eloquent\Model;

/**
 * Turn an inline-column definition into the editor payload the table sends to the browser.
 *
 * A definition that names an InlineEditor subclass is rendered through that class. Otherwise the
 * type comes from the definition, the model cast, the database column, or the attribute field.
 * text, textarea, number, decimal, email, date, datetime, time, and boolean use the package
 * editor for that type. Decimal casts and decimal or numeric columns use DecimalEditor. Float
 * and double stay on NumberEditor. Email is used only when the field type is email. Select stays
 * a table editor. Relation and file fields have no default class. A closure on the definition
 * runs after the constructor and before render. It is not called when there is no editor instance.
 * Script and link tags are split out of the HTML into assets.
 */
final class InlineEditorResolver
{
    /**
     * Default editor class for each type that is not drawn by the table itself.
     *
     * @var array<string, class-string<InlineEditor>>
     */
    private const EDITORS = [
        'text' => TextEditor::class,
        'textarea' => TextareaEditor::class,
        'number' => NumberEditor::class,
        'decimal' => DecimalEditor::class,
        'email' => EmailEditor::class,
        'date' => DateEditor::class,
        'datetime' => DateTimeEditor::class,
        'time' => TimeEditor::class,
        'boolean' => BooleanEditor::class,
    ];

    /**
     * Field types that do not get a default editor class.
     *
     * @var list<string>
     */
    private const WITHOUT_DEFAULT = [
        'file',
        'relation_select',
        'relation_search',
        'relation_check',
    ];

    /**
     * Keep the schema reader and the option normalizer.
     *
     * @param  SchemaInspector  $schema  Reads the column metadata used when the definition has no type.
     * @param  FilterOptions  $options  Normalizes enum and boolean choices into value/label pairs.
     * @return void
     */
    public function __construct(
        private SchemaInspector $schema,
        private FilterOptions $options,
    ) {}

    /**
     * Build the editor payload for one column.
     *
     * @param  string  $name  Column name.
     * @param  string  $label  Caption passed to a custom editor.
     * @param  array{type: ?string, options: list<array{value: string, label: string}>, rules: array{roles: list<string>, permissions: list<string>}, class?: class-string<InlineEditor>, configure?: Closure, field?: string}  $definition  Editor definition from the adapter.
     * @param  Model  $model  Row model, used for casts and schema.
     * @return array{editor: array<string, mixed>, assets: string}|null The payload, or null when no editor can be chosen or a select has no options.
     */
    public function resolve(string $name, string $label, array $definition, Model $model): ?array
    {
        $editor = $this->make($name, $label, $definition, $model);

        if ($editor instanceof InlineEditor) {
            return $this->surface($editor);
        }

        $control = $this->control($name, $definition, $model);

        if ($control === null || $control['type'] !== 'select' || $control['options'] === []) {
            return null;
        }

        return [
            'editor' => [
                'name' => $name,
                'type' => 'select',
                'nullable' => $control['nullable'],
                'max' => $control['max'],
                'options' => $control['options'],
            ],
            'assets' => '',
        ];
    }

    /**
     * Build the editor instance for one column.
     *
     * The closure, when one is stored and the column has an editor class, runs after the
     * constructor. Its return value is ignored. Select, relation, and file return null, and their
     * closure is not called.
     *
     * @param  string  $name  Column name passed to the editor constructor.
     * @param  string  $label  Caption passed to the editor constructor.
     * @param  array{type: ?string, options: list<array{value: string, label: string}>, rules?: array{roles: list<string>, permissions: list<string>}, class?: class-string<InlineEditor>, configure?: Closure, field?: string}  $definition  Editor definition from the adapter.
     * @param  Model  $model  Row model, used for casts and schema.
     * @return InlineEditor|null The configured editor, or null when this column has no editor class.
     */
    public function make(string $name, string $label, array $definition, Model $model): ?InlineEditor
    {
        $class = $this->editorClass($name, $definition, $model);

        if ($class === null) {
            return null;
        }

        $instance = app()->make($class, [
            'name' => $name,
            'label' => $label,
        ]);
        $configure = $definition['configure'] ?? null;

        if ($configure instanceof Closure) {
            $configure($instance);
        }

        return $instance;
    }

    /**
     * Choose the editor class for one column.
     *
     * An explicit InlineEditor subclass wins. Otherwise the default class of the resolved type is
     * used. Select, relation, and file have no class.
     *
     * @param  string  $name  Column name.
     * @param  array{type?: ?string, options?: list<array{value: string, label: string}>, class?: class-string<InlineEditor>, field?: string}  $definition  Editor definition.
     * @param  Model  $model  Row model, used for casts and schema.
     * @return class-string<InlineEditor>|null The class, or null when this column has no editor class.
     */
    public function editorClass(string $name, array $definition, Model $model): ?string
    {
        $explicit = $definition['class'] ?? null;

        if (is_string($explicit) && is_subclass_of($explicit, InlineEditor::class)) {
            return $explicit;
        }

        $control = $this->control($name, $definition, $model);

        if ($control === null || $control['type'] === 'select' || $this->fieldSkipsDefault($definition)) {
            return null;
        }

        return self::EDITORS[$control['type']] ?? null;
    }

    /**
     * Render a configured editor and split its assets from the body.
     *
     * @param  InlineEditor  $instance  Editor already constructed and configured.
     * @return array{editor: array<string, mixed>, assets: string} The surface editor and the extracted script and link tags.
     */
    private function surface(InlineEditor $instance): array
    {
        $markup = $this->splitMarkup($instance->render(null));

        return [
            'editor' => [
                'name' => $instance->name,
                'label' => $instance->label,
                'type' => 'surface',
                'nullable' => true,
                'max' => null,
                'options' => [],
                'surface' => $instance->surface(),
                'size' => $instance->size(),
                'side' => $instance->side(),
                'width' => $instance->width(),
                'body' => $markup['body'],
            ],
            'assets' => $markup['assets'],
        ];
    }

    /**
     * Choose a control from the definition, the cast, the schema, or the field type.
     *
     * @param  string  $name  Column name.
     * @param  array{type?: ?string, options?: list<array{value: string, label: string}>, field?: string}  $definition  Type, options, and the optional attribute field type.
     * @param  Model  $model  Row model, used for the cast.
     * @return array{type: string, nullable: bool, max: ?int, options: list<array{value: string, label: string}>}|null The control, or null when the type is not an editor type.
     */
    private function control(string $name, array $definition, Model $model): ?array
    {
        $type = $definition['type'] ?? null;
        $options = is_array($definition['options'] ?? null) ? $definition['options'] : [];
        $schema = $this->schema->columns($model)[$name] ?? null;
        $nullable = (bool) ($schema['nullable'] ?? true);
        $max = null;

        if ($type === null) {
            $fromCast = $this->typeFromCast($model, $name);

            if ($fromCast !== null) {
                $type = $fromCast;
            }
        }

        if (($type === null || ($type === 'select' && $options === [])) && is_array($schema)) {
            $column = $schema;
            $column['auto_increment'] = (bool) ($schema['auto_increment'] ?? false);
            $column['generation'] = $schema['generation'] ?? null;
            $interpreted = ColumnField::interpret($column);

            if ($interpreted !== null) {
                $type ??= match ($interpreted->kind) {
                    'decimal' => $this->decimalEditorType($schema),
                    'enum' => 'select',
                    'text' => $this->isLongText($schema) ? 'textarea' : 'text',
                    default => $interpreted->kind,
                };

                if ($options === []) {
                    $options = $this->options->normalize($interpreted->options);
                }

                $max = $interpreted->max;
                $nullable = ! $interpreted->required;
            }
        }

        $field = $definition['field'] ?? null;

        if ($field === 'email' && ($type === null || $type === 'text')) {
            $type = 'email';
        }

        if ($type === null && is_string($field) && (isset(self::EDITORS[$field]) || $field === 'select')) {
            $type = $field;
        }

        if (! is_string($type) || ($type !== 'select' && ! isset(self::EDITORS[$type]))) {
            return null;
        }

        return [
            'type' => $type,
            'nullable' => $nullable,
            'max' => $max,
            'options' => $options,
        ];
    }

    /**
     * Report whether the attribute field must not receive a default editor class.
     *
     * @param  array{field?: string}  $definition  Editor definition. field is the attribute control type when the list provided one.
     * @return bool True for file and relation fields.
     */
    private function fieldSkipsDefault(array $definition): bool
    {
        $field = $definition['field'] ?? null;

        return is_string($field) && in_array($field, self::WITHOUT_DEFAULT, true);
    }

    /**
     * Choose number or decimal for a column ColumnField called decimal.
     *
     * Float, double, and real stay on the number editor. Decimal and numeric use the decimal editor.
     *
     * @param  array<string, mixed>  $schema  Column metadata.
     * @return string "number" or "decimal".
     */
    private function decimalEditorType(array $schema): string
    {
        $typeName = strtolower((string) ($schema['type_name'] ?? ''));

        if (in_array($typeName, ['float', 'double', 'real'], true)) {
            return 'number';
        }

        return 'decimal';
    }

    /**
     * Map an Eloquent cast to an editor type.
     *
     * @param  Model  $model  Row model.
     * @param  string  $name  Attribute name.
     * @return string|null "number", "decimal", "date", "datetime", "boolean", or "textarea", or null when the cast is missing or not one of those.
     */
    private function typeFromCast(Model $model, string $name): ?string
    {
        $cast = $model->getCasts()[$name] ?? null;

        if (! is_string($cast)) {
            return null;
        }

        $cast = strtolower($cast);

        if (str_starts_with($cast, 'decimal')) {
            return 'decimal';
        }

        return match ($cast) {
            'date', 'immutable_date' => 'date',
            'datetime', 'immutable_datetime', 'timestamp', 'immutable_timestamp' => 'datetime',
            'bool', 'boolean' => 'boolean',
            'int', 'integer', 'float', 'double', 'real' => 'number',
            'array', 'json', 'collection', 'object' => 'textarea',
            default => null,
        };
    }

    /**
     * Detect a column whose text editor should be a textarea.
     *
     * @param  array<string, mixed>  $schema  Column metadata.
     * @return bool True for text, tinytext, mediumtext, longtext, and json.
     */
    private function isLongText(array $schema): bool
    {
        return in_array(strtolower((string) ($schema['type_name'] ?? '')), ['text', 'tinytext', 'mediumtext', 'longtext', 'json'], true);
    }

    /**
     * Pull script and link tags out of editor HTML.
     *
     * @param  string  $html  Rendered editor body.
     * @return array{body: string, assets: string} The body without those tags, and the tags concatenated in the order they were found.
     */
    private function splitMarkup(string $html): array
    {
        $assets = '';

        foreach (['/<script\b[^>]*>.*?<\/script>/is', '/<link\b[^>]*>/is'] as $pattern) {
            $html = preg_replace_callback($pattern, function (array $match) use (&$assets): string {
                $assets .= $match[0];

                return '';
            }, $html) ?? $html;
        }

        return [
            'body' => trim($html),
            'assets' => $assets,
        ];
    }
}
