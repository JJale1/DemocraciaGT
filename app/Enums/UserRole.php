<?php

declare(strict_types=1);

namespace App\Enums;

enum UserRole: string
{
    case Citizen = 'citizen';
    case Moderator = 'moderator';
    case Admin = 'admin';

    public function label(): string
    {
        return match ($this) {
            self::Citizen => 'Ciudadano',
            self::Moderator => 'Moderador',
            self::Admin => 'Administrador',
        };
    }

    /** Moderadores y administradores pueden aprobar o rechazar reseñas. */
    public function canModerate(): bool
    {
        return in_array($this, [self::Moderator, self::Admin], true);
    }
}
