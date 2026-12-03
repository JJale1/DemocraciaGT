<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\CandidateStatus;
use App\Models\ImportBatch;
use App\Services\Import\DatabaseLogSink;
use App\Services\Import\DiputadosImporter;
use App\Services\Import\ImportLogSink;
use App\Services\Import\OpenSanctionsDataset;
use App\Services\Import\OpenSanctionsReader;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Importa los diputados en funciones del Congreso de la República de Guatemala
 * desde el dataset abierto de OpenSanctions (`gt_congress`).
 *
 * El dataset publica dos formatos:
 *   - `targets.nested.json` → nombre, fecha de nacimiento, distrito y partido.
 *   - `targets.simple.csv`  → tabla aplanada (sin partido ni distrito).
 *
 * Si no se pasa `--file`, el comando resuelve el último export desde el índice
 * público del dataset y lo descarga (queda cacheado en
 * `storage/app/private/imports/opensanctions`).
 *
 * Ejemplos:
 *   ./scripts/artisan import:diputados-gt                       # descarga el último export
 *   ./scripts/artisan import:diputados-gt --file=/tmp/gt_congress.json
 *   ./scripts/artisan import:diputados-gt --file=subset.csv --dry-run
 */
final class ImportDiputadosGtCommand extends Command
{
    protected $signature = 'import:diputados-gt
        {--file= : Archivo local (targets.nested.json o targets.simple.csv); si falta, se descarga}
        {--url= : URL directa del artefacto a descargar (sobrescribe el índice)}
        {--format=auto : Formato del archivo: auto | json | csv}
        {--period=2024-2028 : Período electoral del mandato en funciones}
        {--office=auto : Cargo: auto | diputado_lista_nacional | diputado_distrital}
        {--status=elected : Estado inicial de la candidatura}
        {--limit= : Máximo de entidades a importar}
        {--dry-run : Valida y simula la importación sin escribir en la base de datos}
        {--report : Guarda un JSON con el resumen en storage/app/imports}';

    protected $description = 'Importa los diputados en funciones del Congreso de Guatemala (OpenSanctions gt_congress)';

    public function handle(): int
    {
        try {
            $path = $this->resolvePath();
        } catch (RuntimeException $exception) {
            $this->components->error($exception->getMessage());

            return self::FAILURE;
        }

        $status = CandidateStatus::tryFrom((string) $this->option('status'));
        if ($status === null) {
            $this->components->error(sprintf('Estado no reconocido: "%s".', (string) $this->option('status')));

            return self::FAILURE;
        }

        $dryRun = (bool) $this->option('dry-run');
        $office = (string) $this->option('office');
        $period = (string) $this->option('period');

        if (preg_match('/^\d{4}-\d{4}$/', $period) !== 1 || (int) substr($period, 5) - (int) substr($period, 0, 4) !== 4) {
            $this->components->error(sprintf('Período electoral inválido: "%s" (se espera un lapso de cuatro años).', $period));

            return self::FAILURE;
        }

        $this->components->info(sprintf(
            'Importando %s%s (período %s, cargo %s, estado %s)',
            $path,
            $dryRun ? ' [DRY-RUN]' : '',
            $period,
            $office,
            $status->label(),
        ));

        $batch = $dryRun ? null : ImportBatch::query()->create([
            'uuid' => (string) Str::uuid(),
            'command' => 'import:diputados-gt',
            'file' => (string) ($this->option('file') ?? $path),
            'source_name' => 'OpenSanctions gt_congress',
            'dry_run' => false,
            'totals' => [],
        ]);

        $sink = $this->logSink($batch);

        try {
            $reader = new OpenSanctionsReader($path, (string) $this->option('format'));
            $importer = new DiputadosImporter(
                logs: $sink,
                dryRun: $dryRun,
                office: $office,
                period: $period,
                status: $status,
            );

            $totals = $importer->import($this->limited($reader->rows()));
        } catch (Throwable $exception) {
            $this->components->error($exception->getMessage());
            $sink->log(null, 'error', 'Importación abortada: '.$exception->getMessage());

            if ($batch !== null) {
                $batch->update(['totals' => [...(array) ($batch->totals ?? []), 'errors' => 1]]);
            }

            return self::FAILURE;
        }

        if ($batch !== null) {
            $batch->update(['totals' => $totals]);
        }

        $this->renderSummary($totals, $importer->createdParties(), $batch);

        if ($this->option('report')) {
            $this->writeReport($totals, $path, $dryRun);
        }

        return self::SUCCESS;
    }

    /** @return iterable<int, array{row: int, data: array<string, mixed>}> */
    private function limited(iterable $rows): iterable
    {
        $limit = (int) $this->option('limit');
        if ($limit <= 0) {
            return $rows;
        }

        return (static function (iterable $source, int $max): \Generator {
            foreach ($source as $row) {
                if ($max-- <= 0) {
                    return;
                }

                yield $row;
            }
        })($rows, $limit);
    }

    private function resolvePath(): string
    {
        $file = $this->option('file');

        if (is_string($file) && $file !== '') {
            $path = str_starts_with($file, '/') ? $file : base_path($file);

            if (! is_file($path) || ! is_readable($path)) {
                throw new RuntimeException("No se puede leer el archivo: {$path}");
            }

            return $path;
        }

        $url = $this->option('url');
        $url = is_string($url) && $url !== '' ? $url : null;

        $this->line(sprintf(
            '  <fg=gray>Descargando dataset gt_congress de OpenSanctions%s…</>',
            $url === null ? '' : ' (URL indicada)',
        ));

        $path = (new OpenSanctionsDataset)->localPath($url, (string) $this->option('format'));

        if (! is_file($path)) {
            throw new RuntimeException('La descarga no produjo ningún archivo local.');
        }

        $this->line('  <fg=gray>Archivo: '.$path.'</>');

        return $path;
    }

    private function logSink(?ImportBatch $batch): ImportLogSink
    {
        if ($batch === null) {
            return new class implements ImportLogSink
            {
                public function log(?int $rowNumber, string $level, string $message, array $payload = []): void
                {
                    // En dry-run no se escribe nada: las incidencias se ven en la salida.
                }
            };
        }

        return new DatabaseLogSink($batch);
    }

    /**
     * @param  array<string, int>  $totals
     * @param  list<string>  $createdParties
     */
    private function renderSummary(array $totals, array $createdParties, ?ImportBatch $batch): void
    {
        $this->newLine();
        $this->table(
            ['Métrica', 'Valor'],
            [
                ['Entidades leídas', $totals['rows']],
                ['Diputaciones creadas', $totals['candidates_created']],
                ['Diputaciones actualizadas', $totals['candidates_updated']],
                ['Perfiles creados', $totals['profiles_created']],
                ['Perfiles actualizados', $totals['profiles_updated']],
                ['Partidos creados', $totals['parties_created']],
                ['Independientes (sin partido)', $totals['independents']],
                ['Avisos', $totals['warnings']],
                ['Errores', $totals['errors']],
            ],
        );

        if ($createdParties !== []) {
            $this->newLine();
            $this->components->warn(sprintf(
                'Partidos altados desde el dataset (contrástalos con sync:party-profiles): %s',
                implode(', ', $createdParties),
            ));
        }

        if ($batch !== null) {
            $this->line(sprintf('Lote: %s (id %d)', $batch->uuid, $batch->getKey()));

            $errors = $batch->logs()->where('level', 'error')->orderBy('row_number')->limit(20)->get();
            if ($errors->isNotEmpty()) {
                $this->newLine();
                $this->components->warn('Errores (se continuó con el resto de entidades):');
                foreach ($errors as $error) {
                    $this->line(sprintf('  · fila %s: %s', $error->row_number ?? '—', $error->message));
                }
            }
        }

        if ($totals['errors'] === 0) {
            $this->components->info('Importación completada sin errores.');
        } else {
            $this->components->warn(sprintf(
                'Importación completada con %d errores (las entidades válidas se importaron).',
                $totals['errors'],
            ));
        }
    }

    /** @param array<string, int> $totals */
    private function writeReport(array $totals, string $path, bool $dryRun): void
    {
        $payload = [
            'dataset' => 'gt_congress',
            'source' => OpenSanctionsDataset::DATASET_URL,
            'file' => $path,
            'dry_run' => $dryRun,
            'imported_at' => now()->toIso8601String(),
            'totals' => $totals,
        ];

        $name = 'imports/diputados-gt-'.now()->format('Ymd-His').'.json';
        Storage::disk('local')->put($name, json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

        $this->line('Reporte: storage/app/'.$name);
    }
}
