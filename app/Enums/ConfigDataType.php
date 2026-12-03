<?php

declare(strict_types=1);

namespace App\Enums;

enum ConfigDataType: string
{
    case String = 'string';
    case Integer = 'integer';
    case Decimal = 'decimal';
    case Boolean = 'boolean';
    case Date = 'date';
    case Json = 'json';

    public function label(): string
    {
        return match ($this) {
            self::String => 'Texto',
            self::Integer => 'Entero',
            self::Decimal => 'Decimal',
            self::Boolean => 'Booleano',
            self::Date => 'Fecha',
            self::Json => 'JSON',
        };
    }
}
