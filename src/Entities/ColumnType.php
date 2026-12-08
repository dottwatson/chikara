<?php

namespace Chikara\Entities;

/**
 * The attribute kinds a scheme column can have.
 *
 * Id and Json have no filter widget. String, Integer, Decimal, Boolean, Date, and DateTime map to
 * a filter, and ForeignId maps to a relation filter. rules() is the validation list for that kind.
 */
enum ColumnType
{
    case Id;
    case String;
    case Integer;
    case Decimal;
    case Boolean;
    case Date;
    case DateTime;
    case ForeignId;
    case Json;

    /**
     * Validation rules for this kind.
     *
     * @param  int|null  $length  Maximum length, used only by String as the max rule. Other kinds ignore it.
     * @param  int|null  $scale  Decimal scale, used only by Decimal as the upper bound of the decimal rule. Other kinds ignore it.
     * @return list<string> The Laravel rule strings for this kind.
     */
    public function rules(?int $length, ?int $scale): array
    {
        return match ($this) {
            self::String => ['string', 'max:'.$length],
            self::Integer, self::ForeignId, self::Id => ['integer'],
            self::Decimal => ['numeric', 'decimal:0,'.$scale],
            self::Boolean => ['boolean'],
            self::Date, self::DateTime => ['date'],
            self::Json => ['array'],
        };
    }

    /**
     * Name of the filter widget for this kind.
     *
     * @return string|null "text", "number", "boolean", "date", or "relation". Null for Id and Json, which are not filtered.
     */
    public function filterType(): ?string
    {
        return match ($this) {
            self::String => 'text',
            self::Integer, self::Decimal => 'number',
            self::Boolean => 'boolean',
            self::Date, self::DateTime => 'date',
            self::ForeignId => 'relation',
            self::Id, self::Json => null,
        };
    }
}
