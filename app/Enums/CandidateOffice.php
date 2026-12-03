<?php

declare(strict_types=1);

namespace App\Enums;

enum CandidateOffice: string
{
    case Presidente = 'presidente';
    case Vicepresidente = 'vicepresidente';
    case DiputadoDistrital = 'diputado_distrital';
    case DiputadoListaNacional = 'diputado_lista_nacional';
    case Alcalde = 'alcalde';
    case Sindico = 'sindico';
    case Concejal = 'concejal';

    public function label(): string
    {
        return match ($this) {
            self::Presidente => 'Presidente',
            self::Vicepresidente => 'Vicepresidente',
            self::DiputadoDistrital => 'Diputado distrital',
            self::DiputadoListaNacional => 'Diputado por lista nacional',
            self::Alcalde => 'Alcalde',
            self::Sindico => 'Síndico',
            self::Concejal => 'Concejal',
        };
    }

    /** Cargos que se definen a nivel nacional (sin departamento ni municipio). */
    public function isNational(): bool
    {
        return in_array($this, [self::Presidente, self::Vicepresidente, self::DiputadoListaNacional], true);
    }

    /** Cargos que se definen por distrito departamental. */
    public function isDistrict(): bool
    {
        return $this === self::DiputadoDistrital;
    }

    /** Cargos municipales (requieren departamento y municipio). */
    public function isMunicipal(): bool
    {
        return in_array($this, [self::Alcalde, self::Sindico, self::Concejal], true);
    }
}
