<?php

declare(strict_types=1);

namespace App\Services\Import;

/**
 * Sólo imprime (modo `--dry-run` o ejecución manual).
 */
final class ConsoleLogSink implements ImportLogSink
{
    /** @var callable(string, string): void */
    private $writer;

    /** @param callable(string, string): void|null $writer */
    public function __construct(?callable $writer = null)
    {
        $this->writer = $writer ?? static function (string $level, string $message): void {
            fwrite(STDERR, sprintf("[%s] %s\n", strtoupper($level), $message));
        };
    }

    public function log(?int $rowNumber, string $level, string $message, array $payload = []): void
    {
        $prefix = $rowNumber === null ? '' : sprintf('fila %d: ', $rowNumber);
        ($this->writer)($level, $prefix.$message);
    }
}
