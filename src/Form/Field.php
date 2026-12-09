<?php

namespace Chikara\Form;

use DateTimeInterface;

/**
 * One read-only or editable control used by the detail page and by form fields that share this
 * shape.
 *
 * name, label, and type identify the control. type defaults to text. required and disabled are
 * flags. hint is optional help. options is the select map. display() turns a stored value into the
 * text the detail page prints. isOn() is the set of values treated as a checked boolean.
 */
class Field
{
    public bool $required = false;

    public bool $disabled = false;

    public ?string $hint = null;

    /** @var array<int|string, string> */
    public array $options = [];

    /**
     * Store the control identity.
     *
     * @param  string  $name  Field name.
     * @param  string  $label  Caption.
     * @param  string  $type  Control type. Defaults to "text".
     * @return void
     */
    public function __construct(
        public string $name,
        public string $label,
        public string $type = 'text',
    ) {}

    /**
     * Build a select field.
     *
     * @param  string  $name  Field name.
     * @param  string  $label  Caption.
     * @param  array<int|string, string>  $options  Value-to-label map. Defaults to an empty map.
     * @return self The select field.
     */
    public static function select(string $name, string $label, array $options = []): self
    {
        $field = new self($name, $label, 'select');
        $field->options = $options;

        return $field;
    }

    /**
     * Build a date field.
     *
     * @param  string  $name  Field name.
     * @param  string  $label  Caption.
     * @return self The date field.
     */
    public static function date(string $name, string $label): self
    {
        return new self($name, $label, 'date');
    }

    /**
     * Build a decimal field.
     *
     * @param  string  $name  Field name.
     * @param  string  $label  Caption.
     * @return self The decimal field.
     */
    public static function decimal(string $name, string $label): self
    {
        return new self($name, $label, 'decimal');
    }

    /**
     * Build a money field.
     *
     * The detail page uses this only when the attribute field type is money. A decimal column does
     * not select it.
     *
     * @param  string  $name  Field name.
     * @param  string  $label  Caption.
     * @return self The money field.
     */
    public static function money(string $name, string $label): self
    {
        return new self($name, $label, 'money');
    }

    /**
     * Build a boolean field.
     *
     * @param  string  $name  Field name.
     * @param  string  $label  Caption.
     * @return self The boolean field.
     */
    public static function boolean(string $name, string $label): self
    {
        return new self($name, $label, 'boolean');
    }

    /**
     * Mark the field required or optional.
     *
     * @param  bool  $required  True marks it required. Defaults to true.
     * @return self This field.
     */
    public function required(bool $required = true): self
    {
        $this->required = $required;

        return $this;
    }

    /**
     * Set the help text.
     *
     * @param  string|null  $hint  Help text, or null to clear it.
     * @return self This field.
     */
    public function hint(?string $hint): self
    {
        $this->hint = $hint;

        return $this;
    }

    /**
     * Mark the control visible but not fillable.
     *
     * @param  bool  $disabled  True disables it. Defaults to true.
     * @return self This field.
     */
    public function disabled(bool $disabled = true): self
    {
        $this->disabled = $disabled;

        return $this;
    }

    /**
     * Turn a stored value into the text shown for this field.
     *
     * @param  mixed  $value  Stored value. Dates are formatted, booleans become yes or no, selects use the option label, and arrays or objects become an empty string.
     * @return string The display text. Null and empty values become an empty string except where a boolean or select has a real value.
     */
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

    /**
     * Decide whether a value counts as checked.
     *
     * @param  mixed  $value  Candidate value.
     * @return bool True for true, 1, "1", "on", and "true". The comparison is strict.
     */
    public static function isOn(mixed $value): bool
    {
        return in_array($value, [true, 1, '1', 'on', 'true'], true);
    }
}
