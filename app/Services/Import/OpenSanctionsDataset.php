<?php

declare(strict_types=1);

namespace App\Services\Import;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Descarga oficial de OpenSanctions (`gt_congress`, diputados del Congreso de la
 * República de Guatemala).
 *
 * El índice del dataset publica los artefactos con su URL y checksum; el comando
 * resuelve `targets.nested.json` (recomendado: trae partido y distrito) o
 * `targets.simple.csv` a partir de ahí, así que la importación no depende de un
 * enlace de artefacto con fecha concreta.
 *
 * Todo queda cacheado en `storage/app/private/imports/opensanctions` para poder
 * reprocesar sin volver a descargar.
 */
final class OpenSanctionsDataset
{
    /** Índice público del último export del dataset. */
    public const INDEX_URL = 'https://data.opensanctions.org/datasets/latest/gt_congress/index.json';

    /** Página del dataset (fuente citable en `candidate_profiles.source_url`). */
    public const DATASET_URL = 'https://www.opensanctions.org/datasets/gt_congress/';

    /** Formato → artefacto publicado. */
    private const ARTIFACTS = [
        'json' => 'targets.nested.json',
        'csv' => 'targets.simple.csv',
    ];

    /**
     * Devuelve la ruta local de un artefacto (lo descarga si hace falta).
     *
     * @throws RuntimeException si la descarga falla o el artefacto no existe.
     */
    public function localPath(?string $url, string $format): string
    {
        $format = strtolower($format);
        if ($format !== '' && $format !== 'auto' && ! isset(self::ARTIFACTS[$format])) {
            throw new RuntimeException("Formato no soportado: {$format} (json o csv).");
        }

        $artifact = $format === 'auto' || $format === '' ? self::ARTIFACTS['json'] : self::ARTIFACTS[$format];
        $format = str_ends_with($artifact, '.csv') ? 'csv' : 'json';

        $target = $url ?? $this->artifactUrl($artifact, $format);
        $name = 'imports/opensanctions/gt_congress-'.now()->format('Ymd-His').'-'.substr(md5($target), 0, 6).'.'.$format;

        return $this->fetch($target, $name);
    }

    /** Resuelve la URL del artefacto en el índice público del dataset. */
    public function artifactUrl(string $artifact, string $format): string
    {
        try {
            $response = Http::withHeaders(['User-Agent' => 'DemocraciaGT/1.0 (import: diputados-gt)'])
                ->timeout(30)
                ->retry(2, 500, throw: false)
                ->get(self::INDEX_URL);
        } catch (ConnectionException $exception) {
            throw new RuntimeException('Sin conexión con OpenSanctions: '.$exception->getMessage(), 0, $exception);
        }

        if (! $response->successful()) {
            throw new RuntimeException(sprintf('OpenSanctions respondió %d al consultar el índice del dataset.', $response->status()));
        }

        $resources = $response->json('resources');

        foreach (is_array($resources) ? $resources : [] as $resource) {
            if (is_array($resource) && ($resource['name'] ?? null) === $artifact && ! empty($resource['url'])) {
                return (string) $resource['url'];
            }
        }

        // Camino de respaldo documentado por OpenSanctions para el último export.
        return sprintf('https://data.opensanctions.org/artifacts/gt_congress/latest/%s', $artifact);
    }

    private function fetch(string $url, string $destination): string
    {
        $disk = Storage::disk('local');
        if ($disk->exists($destination)) {
            return $disk->path($destination);
        }

        try {
            $response = Http::withHeaders(['User-Agent' => 'DemocraciaGT/1.0 (import: diputados-gt)'])
                ->timeout(60)
                ->retry(2, 1000, throw: false)
                ->get($url);
        } catch (ConnectionException $exception) {
            throw new RuntimeException('No se pudo descargar el dataset: '.$exception->getMessage(), 0, $exception);
        }

        if (! $response->successful()) {
            throw new RuntimeException(sprintf('No se pudo descargar el dataset (HTTP %d): %s', $response->status(), $url));
        }

        $disk->put($destination, $response->body());

        return $disk->path($destination);
    }
}
