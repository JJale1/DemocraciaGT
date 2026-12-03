<?php

declare(strict_types=1);

namespace App\Services\Import;

use Generator;
use InvalidArgumentException;
use RuntimeException;

/**
 * Lee el dataset de OpenSanctions sobre los diputados del Congreso de Guatemala
 * (`gt_congress`) en cualquiera de los dos formatos oficiales de descarga:
 *
 *   - `targets.nested.json` → un objeto JSON por línea (NDJSON) o un arreglo JSON,
 *                              con `properties`: name, birthDate, political,
 *                              district, address, sourceUrl…
 *   - `targets.simple.csv`  → tabla aplanada (id, schema, name, birth_date,
 *                              addresses…). No trae partido ni distrito: esos campos
 *                              quedan en `null` y el importador lo deja en el log.
 *
 * Normaliza ambos a un vocabulario común: `id`, `name`, `birth_date`, `party`,
 * `district`, `address`, `source_url`, `dataset`.
 */
final class OpenSanctionsReader
{
    /** @var list<string>|null */
    private ?array $headers = null;

    public function __construct(
        private readonly string $path,
        private readonly string $format = 'auto',
    ) {}

    /**
     * @return Generator<int, array{row: int, data: array<string, mixed>}>
     */
    public function rows(): Generator
    {
        if (! is_file($this->path) || ! is_readable($this->path)) {
            throw new RuntimeException("No se puede leer el archivo: {$this->path}");
        }

        $format = $this->resolveFormat();

        if ($format === 'csv') {
            yield from $this->csvRows();

            return;
        }

        yield from $this->jsonRows();
    }

    private function resolveFormat(): string
    {
        $format = strtolower($this->format);

        if ($format !== '' && $format !== 'auto') {
            if (! in_array($format, ['json', 'csv'], true)) {
                throw new InvalidArgumentException("Formato no soportado: {$format} (usa json, csv o auto).");
            }

            return $format;
        }

        $extension = strtolower(pathinfo($this->path, PATHINFO_EXTENSION));

        if ($extension === 'csv') {
            return 'csv';
        }

        if ($extension === 'json' || $extension === 'ndjson') {
            return 'json';
        }

        // Sin extensión concluyente: mira los primeros bytes.
        $head = (string) file_get_contents($this->path, false, null, 0, 512);

        return str_contains($head, ',') && ! str_contains($head, '{') ? 'csv' : 'json';
    }

    /** @return Generator<int, array{row: int, data: array<string, mixed>}> */
    private function jsonRows(): Generator
    {
        $raw = file_get_contents($this->path);
        if ($raw === false) {
            throw new RuntimeException("No se pudo leer el archivo: {$this->path}");
        }

        $trimmed = ltrim($raw);

        if (str_starts_with($trimmed, '[')) {
            $items = $this->decode($raw);
            if (! is_array($items)) {
                throw new InvalidArgumentException('El JSON debe ser una lista de entidades.');
            }

            foreach (array_values($items) as $index => $item) {
                $data = $this->normalize(is_array($item) ? $item : []);
                if ($data !== []) {
                    yield ['row' => $index + 1, 'data' => $data];
                }
            }

            return;
        }

        $row = 0;
        foreach (preg_split('/\r?\n/', $raw) as $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }

            $row++;
            $item = $this->decode($line);
            if (! is_array($item)) {
                continue;
            }

            $data = $this->normalize($item);
            if ($data !== []) {
                yield ['row' => $row, 'data' => $data];
            }
        }
    }

    /** @return Generator<int, array{row: int, data: array<string, mixed>}> */
    private function csvRows(): Generator
    {
        $handle = fopen($this->path, 'rb');
        if ($handle === false) {
            throw new RuntimeException("No se pudo abrir el archivo: {$this->path}");
        }

        try {
            $row = 0;

            while (($cells = fgetcsv($handle, 0, ',', '"', '\\')) !== false) {
                $row++;

                if ($cells === [null] || $cells === []) {
                    continue;
                }

                if ($this->headers === null) {
                    $this->headers = array_map(
                        static fn (string $header): string => strtolower(trim($header, " \t\"")),
                        array_map(static fn (mixed $cell): string => (string) $cell, $cells),
                    );

                    continue;
                }

                $record = [];
                foreach ($this->headers as $index => $key) {
                    $record[$key] = trim((string) ($cells[$index] ?? ''));
                }

                $data = $this->normalizeCsv($record);
                if ($data !== []) {
                    // +1: la fila 1 es la cabecera (el número coincide con el editor).
                    yield ['row' => $row, 'data' => $data];
                }
            }

            if ($this->headers === null) {
                throw new InvalidArgumentException('El CSV no tiene cabecera.');
            }
        } finally {
            fclose($handle);
        }
    }

    private function decode(string $json): mixed
    {
        try {
            return json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $exception) {
            throw new InvalidArgumentException('JSON inválido: '.$exception->getMessage(), 0, $exception);
        }
    }

    /**
     * Normaliza una entidad `targets.nested.json` (FollowTheMoney anidado).
     *
     * @param  array<string, mixed>  $entity
     * @return array<string, mixed>
     */
    private function normalize(array $entity): array
    {
        $properties = isset($entity['properties']) && is_array($entity['properties'])
            ? $entity['properties']
            : $entity;

        $data = [
            'id' => $this->scalar($entity['id'] ?? null),
            'name' => $this->first($properties['name'] ?? $properties['caption'] ?? $entity['caption'] ?? null),
            'birth_date' => $this->first($properties['birthDate'] ?? $properties['birth_date'] ?? null),
            'party' => $this->first($properties['political'] ?? $properties['party'] ?? null),
            'district' => $this->first($properties['district'] ?? null),
            'address' => $this->first($properties['address'] ?? $properties['addresses'] ?? null),
            'source_url' => $this->first($properties['sourceUrl'] ?? $properties['source_url'] ?? null),
            'dataset' => $this->first($entity['datasets'] ?? $properties['dataset'] ?? null),
        ];

        return array_filter($data, static fn (mixed $value): bool => $value !== null && $value !== '');
    }

    /**
     * Normaliza una fila de `targets.simple.csv`.
     *
     * @param  array<string, string>  $record
     * @return array<string, mixed>
     */
    private function normalizeCsv(array $record): array
    {
        $data = [
            'id' => $record['id'] ?? null,
            'name' => $record['name'] ?? null,
            'birth_date' => $record['birth_date'] ?? null,
            'party' => $record['party'] ?? $record['political'] ?? null,
            'district' => $record['district'] ?? null,
            'address' => $record['addresses'] ?? $record['address'] ?? null,
            'source_url' => $record['sourceurl'] ?? $record['source_url'] ?? null,
            'dataset' => $record['dataset'] ?? null,
        ];

        return array_filter($data, static fn (mixed $value): bool => $value !== null && trim((string) $value) !== '');
    }

    /** Acepta escalares y arreglos (FollowTheMoney guarda listas). */
    private function first(mixed $value): ?string
    {
        if (is_array($value)) {
            $value = reset($value);
        }

        return $this->scalar($value);
    }

    private function scalar(mixed $value): ?string
    {
        if (! is_string($value) && ! is_numeric($value)) {
            return null;
        }

        $string = trim((string) $value);

        return $string === '' ? null : $string;
    }
}
