<?php

namespace Chikara\Entities;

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

    public function cast(?int $scale): string
    {
        return match ($this) {
            self::String => 'string',
            self::Integer, self::ForeignId, self::Id => 'integer',
            self::Decimal => 'decimal:'.$scale,
            self::Boolean => 'boolean',
            self::Date => 'date',
            self::DateTime => 'datetime',
            self::Json => 'array',
        };
    }

    /**
     * @return list<string>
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
