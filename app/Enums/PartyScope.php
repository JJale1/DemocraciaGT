<?php

declare(strict_types=1);

namespace App\Enums;

enum PartyScope: string
{
    case National = 'national';
    case Departmental = 'departmental';
    case Municipal = 'municipal';

    public function label(): string
    {
        return match ($this) {
            self::National => 'Nacional',
            self::Departmental => 'Departamental',
            self::Municipal => 'Municipal',
        };
    }
}
