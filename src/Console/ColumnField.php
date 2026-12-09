<?php

namespace Chikara\Console;

use Illuminate\Support\Str;

/**
 * One database column interpreted as a form field.
 *
 * interpret() skips auto-increment columns, generated columns, and binary columns. The kind is
 * text, number, boolean, decimal, date, datetime, time, or enum. tinyint(1) is boolean. Decimal and
 * float types are decimal. An enum with no parsed values falls back to text. The label is the column
 * name as a headline. required is the opposite of nullable. A default of NULL or current_timestamp
 * is not treated as a default. foreignTable is not set by interpret().
 */
class ColumnField
{
    /**
     * Store the interpreted field.
     *
     * @param  string  $name  Column name.
     * @param  string  $label  Headline label.
     * @param  string  $kind  Field kind: text, number, boolean, decimal, date, datetime, time, or enum.
     * @param  bool  $required  True when the column is not nullable.
     * @param  string|null  $filter  Filter widget: text, number, date, list, or null.
     * @param  array<int|string, string>  $options  Enum or boolean choices.
     * @param  int|null  $max  Character length of a varchar or char column, or null.
     * @param  string|null  $cast  Eloquent cast: date, datetime, decimal:{scale}, or null.
     * @param  bool  $nullable  True when the column accepts null. Defaults to false.
     * @param  bool  $hasDefault  True when a usable default was found. Defaults to false.
     * @param  mixed  $default  The default value, or null when there is no usable default.
     * @param  int|null  $precision  Total digits of a decimal column. Defaults to null.
     * @param  int|null  $scale  Digits after the decimal point. Defaults to null.
     * @param  bool  $json  True when the column type is json. Defaults to false.
     * @param  string|null  $foreignTable  Related table, when known. interpret() leaves this null.
     * @return void
     */
    public function __construct(
        public string $name,
        public string $label,
        public string $kind,
        public bool $required,
        public ?string $filter,
        public array $options,
        public ?int $max,
        public ?string $cast,
        public bool $nullable = false,
        public bool $hasDefault = false,
        public mixed $default = null,
        public ?int $precision = null,
        public ?int $scale = null,
        public bool $json = false,
        public ?string $foreignTable = null,
    ) {}

    /**
     * Turn one schema column into a field, or skip it.
     *
     * @param  array{name: string, type_name: string, type: string, nullable: bool, auto_increment: bool, generation: mixed}  $column  Column descriptor. A default key is read when present.
     * @return self|null The field, or null for an auto-increment, generated, or binary column.
     */
    public static function interpret(array $column): ?self
    {
        if ($column['auto_increment'] || $column['generation'] !== null) {
            return null;
        }

        $typeName = strtolower($column['type_name']);
        $type = strtolower($column['type']);

        if (in_array($typeName, ['blob', 'tinyblob', 'mediumblob', 'longblob', 'binary', 'varbinary'], true)) {
            return null;
        }

        $kind = match ($typeName) {
            'varchar', 'char', 'text', 'tinytext', 'mediumtext', 'longtext', 'json', 'set' => 'text',
            'int', 'integer', 'bigint', 'mediumint', 'smallint', 'year' => 'number',
            'tinyint' => str_starts_with($type, 'tinyint(1)') ? 'boolean' : 'number',
            'decimal', 'numeric', 'float', 'double', 'real' => 'decimal',
            'date' => 'date',
            'datetime', 'timestamp' => 'datetime',
            'time' => 'time',
            'enum' => 'enum',
            default => 'text',
        };

        $options = [];

        if ($kind === 'boolean') {
            $options = ['0' => __('chikara::chikara.no'), '1' => __('chikara::chikara.yes')];
        }

        if ($kind === 'enum') {
            preg_match_all("/'((?:[^'\\\\]|\\\\.)*)'/", $column['type'], $matches);
            foreach ($matches[1] as $value) {
                $value = stripcslashes($value);
                $options[$value] = $value;
            }

            if ($options === []) {
                $kind = 'text';
            }
        }

        $max = null;

        if (in_array($typeName, ['varchar', 'char'], true) && preg_match('/\((\d+)\)/', $type, $length) === 1) {
            $max = (int) $length[1];
        }

        if ($max === null) {
            $max = match ($typeName) {
                'tinytext' => 255,
                'text' => 65535,
                'mediumtext' => 16777215,
                'longtext' => 4294967295,
                default => null,
            };
        }

        $cast = null;

        if ($kind === 'date') {
            $cast = 'date';
        } elseif ($kind === 'datetime') {
            $cast = 'datetime';
        } elseif ($kind === 'decimal' && in_array($typeName, ['decimal', 'numeric'], true) && preg_match('/\(\d+,\s*(\d+)\)/', $type, $scale) === 1) {
            $cast = 'decimal:'.$scale[1];
        }

        $filter = match ($kind) {
            'text' => 'text',
            'number', 'decimal' => 'number',
            'date', 'datetime' => 'date',
            'boolean', 'enum' => 'list',
            default => null,
        };

        $precision = null;
        $scale = null;

        if ($kind === 'decimal' && preg_match('/\((\d+)\s*,\s*(\d+)\)/', $type, $decimal) === 1) {
            $precision = (int) $decimal[1];
            $scale = (int) $decimal[2];
        }

        $default = $column['default'] ?? null;
        $hasDefault = $default !== null
            && ! (is_string($default) && (preg_match('/^current_timestamp/i', $default) === 1 || strcasecmp($default, 'NULL') === 0));

        return new self(
            $column['name'],
            Str::headline($column['name']),
            $kind,
            ! $column['nullable'],
            $filter,
            $options,
            $max,
            $cast,
            $column['nullable'],
            $hasDefault,
            $hasDefault ? $default : null,
            $precision,
            $scale,
            $typeName === 'json',
        );
    }

    /**
     * Choose the column used as the text of this entity in a relation field.
     *
     * A json column is skipped. name, title, and label win, in that order, when one of them is a
     * text column. Otherwise the first text column is used. A list with no text column returns null.
     *
     * @param  list<self>  $fields  Columns already interpreted. Non-text and json columns are ignored.
     * @return string|null The chosen column name, or null when none qualifies.
     */
    public static function labelName(array $fields): ?string
    {
        $names = [];

        foreach ($fields as $field) {
            if ($field->json || $field->kind !== 'text') {
                continue;
            }

            $names[] = $field->name;
        }

        foreach (['name', 'title', 'label'] as $preferred) {
            if (in_array($preferred, $names, true)) {
                return $preferred;
            }
        }

        return $names[0] ?? null;
    }
}
