<?php

declare(strict_types=1);

namespace App\Enums;

enum CandidateRole: string
{
    case Titular = 'titular';
    case Suplente = 'suplente';

    public function label(): string
    {
        return match ($this) {
            self::Titular => 'Titular',
            self::Suplente => 'Suplente',
        };
    }
}
