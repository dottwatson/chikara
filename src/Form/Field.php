<?php

namespace Chikara\Form;

use Chikara\Support\Authorizes;
use DateTimeInterface;

class Field
{
    public bool $required = false;

    public bool $disabled = false;

    public ?string $hint = null;

    public ?string $ability = null;

    /** @var array<int|string, string> */
    public array $options = [];

    /** @var list<self> */
    public array $fields = [];

    public function __construct(
        public string $name,
        public string $label,
        public string $type = 'text',
    ) {}

    public static function text(string $name, string $label): self
    {
        return new self($name, $label);
    }

    /**
     * @param  array<int|string, string>  $options
     */
    public static function select(string $name, string $label, array $options = []): self
    {
        $field = new self($name, $label, 'select');
        $field->options = $options;

        return $field;
    }

    public static function date(string $name, string $label): self
    {
        return new self($name, $label, 'date');
    }

    public static function money(string $name, string $label): self
    {
        return new self($name, $label, 'money');
    }

    public static function boolean(string $name, string $label): self
    {
        return new self($name, $label, 'boolean');
    }

    /**
     * @param  list<self>  $fields
     */
    public static function repeatable(string $name, string $label, array $fields): self
    {
        $field = new self($name, $label, 'repeatable');
        $field->fields = $fields;

        return $field;
    }

    public function required(bool $required = true): self
    {
        $this->required = $required;

        return $this;
    }

    public function hint(?string $hint): self
    {
        $this->hint = $hint;

        return $this;
    }

    /**
     * Visibile, ma il controllo non è compilabile.
     */
    public function disabled(bool $disabled = true): self
    {
        $this->disabled = $disabled;

        return $this;
    }

    public function can(?string $ability): self
    {
        $this->ability = $ability;

        return $this;
    }

    /**
     * @return list<self>
     */
    public function visibleChildren(): array
    {
        return array_values(array_filter(
            $this->fields,
            fn (self $field): bool => Authorizes::can($field->ability),
        ));
    }

    public function display(mixed $value): string
    {
        if ($value instanceof DateTimeInterface) {
            return $this->type === 'date' ? $value->format('Y-m-d') : $value->format('Y-m-d H:i:s');
        }

        if ($this->type === 'date' && is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}/', $value) === 1) {
            return substr($value, 0, 10);
        }

        if ($this->type === 'boolean') {
            if ($value === null || $value === '') {
                return '';
            }

            $label = self::isOn($value) ? __('chikara::chikara.yes') : __('chikara::chikara.no');

            return is_string($label) ? $label : '';
        }

        if ($this->type === 'select') {
            if ($value === null || $value === '') {
                return '';
            }

            return (string) ($this->options[$value] ?? $value);
        }

        if (is_array($value) || is_object($value)) {
            return '';
        }

        return (string) ($value ?? '');
    }

    public static function isOn(mixed $value): bool
    {
        return in_array($value, [true, 1, '1', 'on', 'true'], true);
    }
}
