<?php

namespace Chikara\Console;

use Illuminate\Support\Str;

class ColumnField
{
    /**
     * @param  array<int|string, string>  $options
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
     * @param  array{name: string, type_name: string, type: string, nullable: bool, auto_increment: bool, generation: mixed}  $column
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
            'decimal', 'numeric', 'float', 'double', 'real' => 'money',
            'date' => 'date',
            'datetime', 'timestamp' => 'datetime',
            'time' => 'time',
            'enum' => 'enum',
            default => 'text',
        };

        $options = [];

        if ($kind === 'boolean') {
            $options = ['0' => 'No', '1' => 'Sì'];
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

        $cast = null;

        if ($kind === 'date') {
            $cast = 'date';
        } elseif ($kind === 'datetime') {
            $cast = 'datetime';
        } elseif ($kind === 'money' && in_array($typeName, ['decimal', 'numeric'], true) && preg_match('/\(\d+,\s*(\d+)\)/', $type, $scale) === 1) {
            $cast = 'decimal:'.$scale[1];
        }

        $filter = match ($kind) {
            'text' => 'text',
            'number', 'money' => 'number',
            'date', 'datetime' => 'date',
            'boolean', 'enum' => 'list',
            default => null,
        };

        $precision = null;
        $scale = null;

        if ($kind === 'money' && preg_match('/\((\d+)\s*,\s*(\d+)\)/', $type, $decimal) === 1) {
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
}
