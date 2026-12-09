<?php

namespace Chikara\DataTables;

use Chikara\Console\ColumnField;
use Chikara\Support\SchemaInspector;
use Illuminate\Database\Eloquent\Model;

/**
 * Turn an inline-column definition into the editor payload the table sends to the browser.
 *
 * A definition that names an InlineEditor subclass is rendered through that class, and script and
 * link tags are split out of the HTML into assets. Otherwise a builtin control is chosen from the
 * definition type, the model cast, or the database column. The builtin types are text, textarea,
 * number, date, datetime, time, select, and boolean. A select with no options is refused. Boolean
 * options default to no and yes. The builtin payload carries no assets.
 */
final class InlineEditorResolver
{
    /**
     * @var list<string>
     */
    private const TYPES = ['text', 'textarea', 'number', 'date', 'datetime', 'time', 'select', 'boolean'];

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
     * @param  array{type: ?string, options: list<array{value: string, label: string}>, rules: array{roles: list<string>, permissions: list<string>}, class?: class-string<InlineEditor>}  $definition  Editor definition from the adapter.
     * @param  Model  $model  Row model, used for casts and schema.
     * @return array{editor: array<string, mixed>, assets: string}|null The payload, or null when no builtin type can be chosen or a select has no options.
     */
    public function resolve(string $name, string $label, array $definition, Model $model): ?array
    {
        $class = $definition['class'] ?? null;

        if (is_string($class) && is_subclass_of($class, InlineEditor::class)) {
            return $this->surface($name, $label, $class);
        }

        $editor = $this->builtin($name, $definition, $model, $this->schema->columns($model)[$name] ?? null);

        if ($editor === null) {
            return null;
        }

        return [
            'editor' => $editor,
            'assets' => '',
        ];
    }

    /**
     * Render a custom InlineEditor and split its assets from the body.
     *
     * @param  string  $name  Column name passed to the editor constructor.
     * @param  string  $label  Caption passed to the editor constructor.
     * @param  class-string<InlineEditor>  $class  Editor class.
     * @return array{editor: array<string, mixed>, assets: string}|null Null when the class is not an InlineEditor subclass. Otherwise the surface editor and the extracted script and link tags.
     */
    private function surface(string $name, string $label, string $class): ?array
    {
        if (! is_subclass_of($class, InlineEditor::class)) {
            return null;
        }

        $instance = app()->make($class, [
            'name' => $name,
            'label' => $label,
        ]);
        $markup = $this->splitMarkup($instance->render(null));

        return [
            'editor' => [
                'name' => $name,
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
     * Choose a builtin control from the definition, the cast, or the schema.
     *
     * @param  string  $name  Column name.
     * @param  array{type: ?string, options: list<array{value: string, label: string}>}  $definition  Type and options already collected.
     * @param  Model  $model  Row model, used for the cast.
     * @param  array<string, mixed>|null  $schema  Column metadata, or null when the column is unknown.
     * @return array{name: string, type: string, nullable: bool, max: ?int, options: list<array{value: string, label: string}>}|null The control, or null when the type is not builtin or a select has no options.
     */
    private function builtin(string $name, array $definition, Model $model, ?array $schema): ?array
    {
        $type = $definition['type'];
        $options = $definition['options'];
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
                    'decimal' => 'number',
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

        if (! is_string($type) || ! in_array($type, self::TYPES, true)) {
            return null;
        }

        if ($type === 'boolean' && $options === []) {
            $options = $this->options->normalize(['0' => __('chikara::chikara.no'), '1' => __('chikara::chikara.yes')]);
        }

        if ($type === 'select' && $options === []) {
            return null;
        }

        return [
            'name' => $name,
            'type' => $type,
            'nullable' => $nullable,
            'max' => $max,
            'options' => $options,
        ];
    }

    /**
     * Map an Eloquent cast to a builtin editor type.
     *
     * @param  Model  $model  Row model.
     * @param  string  $name  Attribute name.
     * @return string|null "number", "date", "datetime", "boolean", or "textarea", or null when the cast is missing or not one of those.
     */
    private function typeFromCast(Model $model, string $name): ?string
    {
        $cast = $model->getCasts()[$name] ?? null;

        if (! is_string($cast)) {
            return null;
        }

        $cast = strtolower($cast);

        if (str_starts_with($cast, 'decimal')) {
            return 'number';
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
