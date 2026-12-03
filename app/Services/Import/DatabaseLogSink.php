<?php

declare(strict_types=1);

namespace App\Services\Import;

use App\Models\ImportBatch;
use App\Models\ImportLog;

/**
 * Persiste cada incidencia en `import_logs`, asociada a su ejecución.
 */
final class DatabaseLogSink implements ImportLogSink
{
    public function __construct(private readonly ImportBatch $batch) {}

    public function log(?int $rowNumber, string $level, string $message, array $payload = []): void
    {
        ImportLog::query()->create([
            'import_batch_id' => $this->batch->getKey(),
            'row_number' => $rowNumber,
            'level' => $level,
            'message' => $message,
            'payload' => $payload === [] ? null : $payload,
        ]);
    }
}
