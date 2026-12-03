<?php

declare(strict_types=1);

namespace App\Services\Import;

use Generator;
use InvalidArgumentException;
use RuntimeException;

/**
 * Lee el archivo de entrada (CSV, CSV con `;`/tabuladores o JSON) y normaliza las
 * cabeceras a un vocabulario canónico.
 *
 * Formato esperado (plataforma tipo Gobernantes.info):
 *   nombre, cargo, partido, departamento, biografia, [municipio], [periodo],
 *   [siglas], [url_fuente], [numero_papeleta], [posicion]
 *
 * Se aceptan alias en español e inglés (ver self::ALIASES) y también JSON con la
 * forma `[{...}]` o `{"data": [{...}]}`.
 */
final class GobernantesFileReader
{
    /** Cabeceras aceptadas → campo canónico. */
    public const ALIASES = [
        'nombre' => 'name',
        'nombre_completo' => 'name',
        'nombre_y_apellidos' => 'name',
        'candidato' => 'name',
        'candidata' => 'name',
        'persona' => 'name',
        'full_name' => 'name',
        'name' => 'name',

        'cargo' => 'office',
        'cargo_publico' => 'office',
        'puesto' => 'office',
        'puesto_de_eleccion_popular' => 'office',
        'tipo_de_cargo' => 'office',
        'eleccion' => 'office',
        'office' => 'office',
        'position' => 'office',

        'partido' => 'party',
        'partido_politico' => 'party',
        'organizacion_politica' => 'party',
        'agrupacion_politica' => 'party',
        'coalicion' => 'party',
        'party' => 'party',

        'siglas' => 'party_acronym',
        'siglas_partido' => 'party_acronym',
        'acronimo' => 'party_acronym',
        'party_acronym' => 'party_acronym',
        'acronym' => 'party_acronym',

        'departamento' => 'department',
        'departamento_distrito' => 'department',
        'distrito' => 'department',
        'demarcacion' => 'department',
        'estado' => 'department',
        'provincia' => 'department',
        'department' => 'department',

        'municipio' => 'municipality',
        'municipalidad' => 'municipality',
        'ciudad' => 'municipality',
        'municipality' => 'municipality',

        'biografia' => 'biography',
        'bio' => 'biography',
        'resena' => 'biography',
        'perfil' => 'biography',
        'descripcion' => 'biography',
        'biography' => 'biography',

        'trayectoria' => 'trajectory',
        'trayectoria_politica' => 'trajectory',
        'trajectory' => 'trajectory',

        'propuestas' => 'government_plan',
        'plan_de_gobierno' => 'government_plan',
        'plan' => 'government_plan',
        'propuesta' => 'government_plan',
        'government_plan' => 'government_plan',

        'profesion' => 'profession',
        'profession' => 'profession',
        'educacion' => 'education',
        'formacion' => 'education',
        'education' => 'education',

        'periodo' => 'period',
        'periodo_electoral' => 'period',
        'legislatura' => 'period',
        'electoral_period' => 'period',
        'period' => 'period',

        'url_fuente' => 'source_url',
        'fuente_url' => 'source_url',
        'enlace_fuente' => 'source_url',
        'url' => 'source_url',
        'fuente' => 'source_url',
        'source_url' => 'source_url',
        'source' => 'source_url',

        'numero_papeleta' => 'ballot_number',
        'no_papeleta' => 'ballot_number',
        'papeleta' => 'ballot_number',
        'numero' => 'ballot_number',
        'ballot_number' => 'ballot_number',

        'posicion' => 'list_position',
        'posicion_en_lista' => 'list_position',
        'casilla' => 'list_position',
        'list_position' => 'list_position',

        'color' => 'party_color',
        'color_partido' => 'party_color',
        'color_hex' => 'party_color',
    ];

    public function __construct(private readonly string $path) {}

    /**
     * @return Generator<int, array{row: int, data: array<string, mixed>}>
     */
    public function rows(): Generator
    {
        if (! is_file($this->path) || ! is_readable($this->path)) {
            throw new RuntimeException("No se puede leer el archivo: {$this->path}");
        }

        $extension = strtolower(pathinfo($this->path, PATHINFO_EXTENSION));

        if ($extension === 'json') {
            yield from $this->jsonRows();

            return;
        }

        yield from $this->csvRows();
    }

    /** @return Generator<int, array{row: int, data: array<string, mixed>}> */
    private function csvRows(): Generator
    {
        $handle = fopen($this->path, 'rb');
        if ($handle === false) {
            throw new RuntimeException("No se pudo abrir el archivo: {$this->path}");
        }

        try {
            $firstLine = (string) fgets($handle);
            rewind($handle);
            $delimiter = $this->detectDelimiter($firstLine);

            $headers = null;
            $rowNumber = 0;

            while (($cells = fgetcsv($handle, 0, $delimiter, '"', '\\')) !== false) {
                $rowNumber++;

                if ($cells === [null] || $cells === []) {
                    continue;
                }

                if ($headers === null) {
                    $headers = $this->normalizeHeaders($cells);

                    continue;
                }

                $data = $this->combine($headers, $cells);

                if ($data !== []) {
                    // +1: la fila 1 del archivo es la cabecera, así el número coincide con el editor.
                    yield ['row' => $rowNumber, 'data' => $data];
                }
            }

            if ($headers === null) {
                throw new InvalidArgumentException('El archivo no tiene cabecera con columnas reconocibles.');
            }
        } finally {
            fclose($handle);
        }
    }

    /** @return Generator<int, array{row: int, data: array<string, mixed>}> */
    private function jsonRows(): Generator
    {
        $raw = file_get_contents($this->path);
        if ($raw === false) {
            throw new RuntimeException("No se pudo leer el archivo: {$this->path}");
        }

        try {
            $decoded = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $exception) {
            throw new InvalidArgumentException('El JSON no es válido: '.$exception->getMessage(), 0, $exception);
        }

        if (is_array($decoded) && isset($decoded['data']) && is_array($decoded['data'])) {
            $decoded = $decoded['data'];
        }

        if (! is_array($decoded)) {
            throw new InvalidArgumentException('El JSON debe ser una lista de objetos o {"data": [...]}.');
        }

        $index = 0;
        foreach ($decoded as $item) {
            $index++;

            if (! is_array($item)) {
                continue;
            }

            $normalized = [];
            foreach ($item as $key => $value) {
                $canonical = self::canonicalKey((string) $key);
                if ($canonical !== null) {
                    $normalized[$canonical] = $this->cleanValue($value);
                }
            }

            if ($normalized !== []) {
                yield ['row' => $index, 'data' => $normalized];
            }
        }
    }

    /** @param list<string|null> $cells */
    private function normalizeHeaders(array $cells): array
    {
        $headers = [];
        foreach ($cells as $cell) {
            $headers[] = self::canonicalKey((string) $cell);
        }

        return $headers;
    }

    /**
     * @param  list<string|null>  $headers
     * @param  list<string|null>  $cells
     * @return array<string, mixed>
     */
    private function combine(array $headers, array $cells): array
    {
        $data = [];
        foreach ($headers as $index => $key) {
            if ($key === null) {
                continue;
            }

            $data[$key] = $this->cleanValue($cells[$index] ?? null);
        }

        // Una fila sin ningún valor útil se descarta.
        if (array_filter($data, static fn ($value): bool => $value !== null && $value !== '') === []) {
            return [];
        }

        return $data;
    }

    public static function canonicalKey(string $header): ?string
    {
        $key = strtolower(trim($header));
        $key = strtr($key, ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ñ' => 'n', 'ü' => 'u']);
        $key = (string) preg_replace('/[^a-z0-9]+/', '_', $key);
        $key = trim($key, '_');

        if ($key === '') {
            return null;
        }

        return self::ALIASES[$key] ?? null;
    }

    private function cleanValue(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $string = trim((string) $value);

        return $string === '' ? null : $string;
    }

    private function detectDelimiter(string $line): string
    {
        $candidates = [',' => substr_count($line, ','), ';' => substr_count($line, ';'), "\t" => substr_count($line, "\t")];
        arsort($candidates);

        $delimiter = (string) array_key_first($candidates);

        return $candidates[$delimiter] > 0 ? $delimiter : ',';
    }
}
