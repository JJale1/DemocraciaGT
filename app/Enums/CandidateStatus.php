<?php

declare(strict_types=1);

namespace App\Enums;

enum CandidateStatus: string
{
    case Precandidate = 'precandidate';
    case Inscribed = 'inscribed';
    case Withdrawn = 'withdrawn';
    case Disqualified = 'disqualified';
    case Elected = 'elected';

    public function label(): string
    {
        return match ($this) {
            self::Precandidate => 'Precandidato',
            self::Inscribed => 'Inscrito',
            self::Withdrawn => 'Retirado',
            self::Disqualified => 'Descalificado',
            self::Elected => 'Electo',
        };
    }
}
