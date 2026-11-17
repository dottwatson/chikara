<?php

namespace Chikara\Form;

class Layout
{
    /**
     * @param  list<Field>  $fields
     * @return list<list<list<list<Field>>>>|null
     */
    public static function resolve(?string $schema, array $fields): ?array
    {
        if ($schema === null || trim($schema) === '') {
            return null;
        }

        /** @var array<string, Field> $available */
        $available = [];

        foreach ($fields as $field) {
            $available[$field->name] = $field;
        }

        /** @var array<string, true> $used */
        $used = [];

        /** @var list<list<list<list<Field>>>> $rows */
        $rows = [];

        foreach (preg_split('/\R/u', $schema) ?: [] as $line) {
            $columns = self::columns(trim($line), $available, $used);

            if ($columns !== []) {
                $rows[] = $columns;
            }
        }

        foreach ($fields as $field) {
            if (! isset($used[$field->name])) {
                $rows[] = [[[$field]]];
                $used[$field->name] = true;
            }
        }

        return $rows;
    }

    /**
     * @param  array<string, Field>  $available
     * @param  array<string, true>  $used
     * @return list<list<list<Field>>>
     */
    private static function columns(string $line, array $available, array &$used): array
    {
        if ($line === '') {
            return [];
        }

        $columns = [];

        foreach (explode(';', $line) as $columnSource) {
            $groups = self::groups($columnSource, $available, $used);

            if ($groups !== []) {
                $columns[] = $groups;
            }
        }

        return $columns;
    }

    /**
     * @param  array<string, Field>  $available
     * @param  array<string, true>  $used
     * @return list<list<Field>>
     */
    private static function groups(string $columnSource, array $available, array &$used): array
    {
        $groups = [];

        foreach (explode(',', $columnSource) as $groupSource) {
            $group = [];

            foreach (explode('&', $groupSource) as $name) {
                $name = trim($name);

                if ($name === '' || isset($used[$name]) || ! isset($available[$name])) {
                    continue;
                }

                $group[] = $available[$name];
                $used[$name] = true;
            }

            if ($group !== []) {
                $groups[] = $group;
            }
        }

        return $groups;
    }
}
