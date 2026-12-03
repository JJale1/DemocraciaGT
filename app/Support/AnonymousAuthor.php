<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Support\Str;

/**
 * Seudónimo público de quien reseña. Publicar el nombre completo —o el id— en una
 * plataforma política expone al autor: sólo se revela la inicial.
 */
final class AnonymousAuthor
{
    public const FALLBACK = 'Ciudadano.';

    public static function nameFor(?string $fullName): string
    {
        $name = trim((string) $fullName);

        if ($name === '') {
            return self::FALLBACK;
        }

        $initial = mb_strtoupper(mb_substr(Str::ascii($name), 0, 1));

        return "Ciudadano {$initial}.";
    }
}
