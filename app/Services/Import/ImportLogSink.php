<?php

declare(strict_types=1);

namespace App\Services\Import;

/**
 * Destino de las incidencias de importación.
 */
interface ImportLogSink
{
    /** @param array<string, mixed> $payload */
    public function log(?int $rowNumber, string $level, string $message, array $payload = []): void;
}
