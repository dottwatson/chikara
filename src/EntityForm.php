<?php

namespace Chikara;

use Chikara\Entities\AbilityChecker;
use Chikara\Entities\ColumnType;
use InvalidArgumentException;

/**
 * Campi di create e update visibili a un utente, letti dalla dichiarazione di {@see Entity::toArray()}.
 */
class EntityForm
{
    /**
     * @param  array<string, mixed>  $resource  Dichiarazione di {@see Entity::toArray()}.
     */
    public function __construct(
        private array $resource,
        private AbilityChecker $access,
    ) {}

    public static function from(Entity $resource, AbilityChecker $access): self
    {
        return new self($resource->toArray(), $access);
    }

    /**
     * Campi compilabili in creazione, nell'ordine degli attributi.
     *
     * @return list<array{
     *     name: string,
     *     label: string,
     *     hint: string|null,
     *     type: string,
     *     options: array<array-key, mixed>,
     *     input: bool
     * }>
     */
    public function createFields(): array
    {
        return $this->fields(true);
    }

    /**
     * Campi della modifica. Senza gestione il campo resta visibile con input false.
     *
     * @return list<array{
     *     name: string,
     *     label: string,
     *     hint: string|null,
     *     type: string,
     *     options: array<array-key, mixed>,
     *     input: bool
     * }>
     */
    public function updateFields(): array
    {
        return $this->fields(false);
    }

    /**
     * @return list<array{
     *     name: string,
     *     label: string,
     *     hint: string|null,
     *     type: string,
     *     options: array<array-key, mixed>,
     *     input: bool
     * }>
     */
    private function fields(bool $create): array
    {
        $fields = [];

        foreach ($this->resource['attributes'] as $attribute) {
            if (! $attribute['form']) {
                continue;
            }

            $input = $this->input($attribute, $create);

            if ($input === null) {
                continue;
            }

            $fields[] = $this->field($attribute, $input);
        }

        return $fields;
    }

    /**
     * @param  array<string, mixed>  $attribute
     */
    private function input(array $attribute, bool $create): ?bool
    {
        $operation = $create ? $this->resource['crud']['create'] : $this->resource['crud']['update'];
        $managed = $attribute['manageable']
            && $this->allows($attribute['manage'])
            && $this->allows($operation);

        if ($create) {
            return $managed ? true : null;
        }

        if ($managed) {
            return true;
        }

        if ($this->allows($attribute['see'])) {
            return false;
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $attribute
     * @return array{
     *     name: string,
     *     label: string,
     *     hint: string|null,
     *     type: string,
     *     options: array<array-key, mixed>,
     *     input: bool
     * }
     */
    private function field(array $attribute, bool $input): array
    {
        $declared = $this->resource['form'][$attribute['name']] ?? [];

        return [
            'name' => $attribute['name'],
            'label' => $this->label($attribute, $declared),
            'hint' => $this->hint($attribute, $declared),
            'type' => $this->type($attribute, $declared),
            'options' => $this->options($attribute, $declared),
            'input' => $input,
        ];
    }

    /**
     * @param  array<string, mixed>  $attribute
     * @param  array<string, mixed>  $declared
     */
    private function label(array $attribute, array $declared): string
    {
        if (is_string($declared['label'] ?? null) && $declared['label'] !== '') {
            return $declared['label'];
        }

        if (is_string($attribute['label']) && $attribute['label'] !== '') {
            return $attribute['label'];
        }

        return $attribute['name'];
    }

    /**
     * @param  array<string, mixed>  $attribute
     * @param  array<string, mixed>  $declared
     */
    private function hint(array $attribute, array $declared): ?string
    {
        if (array_key_exists('hint', $declared)) {
            return $declared['hint'];
        }

        return $attribute['hint'];
    }

    /**
     * @param  array<string, mixed>  $attribute
     * @param  array<string, mixed>  $declared
     */
    private function type(array $attribute, array $declared): string
    {
        if (is_string($declared['type'] ?? null) && $declared['type'] !== '') {
            return $declared['type'];
        }

        $name = $attribute['name'];

        return match (ColumnType::{$attribute['type']}) {
            ColumnType::String, ColumnType::Json => 'text',
            ColumnType::Integer, ColumnType::Decimal => 'number',
            ColumnType::Boolean => 'boolean',
            ColumnType::Date => 'date',
            ColumnType::DateTime => 'datetime-local',
            ColumnType::ForeignId => 'select',
            ColumnType::Id => throw new InvalidArgumentException("Il campo [{$name}] non ha un controllo."),
        };
    }

    /**
     * @param  array<string, mixed>  $attribute
     * @param  array<string, mixed>  $declared
     * @return array<array-key, mixed>
     */
    private function options(array $attribute, array $declared): array
    {
        if (! array_key_exists('options', $declared)) {
            return [];
        }

        $options = $declared['options'];

        if (! is_array($options)) {
            throw new InvalidArgumentException("Le opzioni del campo [{$attribute['name']}] non sono un elenco.");
        }

        return $options;
    }

    private function allows(?string $ability): bool
    {
        if ($ability === null) {
            return true;
        }

        return $this->access->allows($ability);
    }
}
