<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Política de paginación de la API: un único techo para todos los listados.
 */
final class Pagination
{
    public const DEFAULT_PER_PAGE = 15;

    public const MAX_PER_PAGE = 50;
}
