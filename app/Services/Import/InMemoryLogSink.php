<?php

declare(strict_types=1);

namespace App\Services\Import;

/**
 * Acumula las incidencias en memoria (tests y resumen final).
 */
final class InMemoryLogSink implements ImportLogSink
{
    /** @var list<array{row: int|null, level: string, message: string, payload: array<string, mixed>}> */
    public array $entries = [];

    public function log(?int $rowNumber, string $level, string $message, array $payload = []): void
    {
        $this->entries[] = [
            'row' => $rowNumber,
            'level' => $level,
            'message' => $message,
            'payload' => $payload,
        ];
    }

    /** @return list<array{row: int|null, level: string, message: string, payload: array<string, mixed>}> */
    public function errors(): array
    {
        return array_values(array_filter($this->entries, static fn (array $e): bool => $e['level'] === 'error'));
    }

    public function countByLevel(string $level): int
    {
        return count(array_filter($this->entries, static fn (array $e): bool => $e['level'] === $level));
    }
}
