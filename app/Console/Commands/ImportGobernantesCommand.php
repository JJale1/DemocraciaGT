<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\ImportBatch;
use App\Services\Import\DatabaseLogSink;
use App\Services\Import\GobernantesFileReader;
use App\Services\Import\GobernantesImporter;
use App\Services\Import\ImportLogSink;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Importa candidaturas desde el formato de la plataforma Gobernantes.info
 * (CSV o JSON) con upsert de partidos, municipios, candidaturas y perfiles.
 *
 * El nombre público es `import:gobernantes-gt` (sección Guatemala 2027 de
 * Gobernantes.info, licencia CC-BY-SA); `import:gobernantes` queda como alias
 * para no romper la tubería existente.
 *
 * Ejemplos:
 *   ./scripts/artisan import:gobernantes-gt database/samples/gobernantes_sample.csv
 *   ./scripts/artisan import:gobernantes-gt datos.json --dry-run
 *   ./scripts/artisan import:gobernantes-gt datos.csv --source="TSE Guatemala"
 */
final class ImportGobernantesCommand extends Command
{
    protected $signature = 'import:gobernantes-gt
        {file : Ruta del archivo CSV o JSON}
        {--dry-run : Valida y simula la importación sin escribir en la base de datos}
        {--source=Gobernantes.info : Nombre de la fuente que se guarda en cada perfil}
        {--period=2028-2032 : Período electoral por defecto si la fila no lo indica}
        {--report : Guarda un JSON con el resumen en storage/app/imports}';

    protected $description = 'Importa candidaturas y perfiles (upsert) desde un CSV/JSON de Gobernantes.info (GT)';

    /** Alias histórico de la tubería de importación. */
    public function __construct()
    {
        parent::__construct();
        $this->setAliases(['import:gobernantes']);
    }

    public function handle(): int
    {
        $file = (string) $this->argument('file');
        $path = str_starts_with($file, '/') ? $file : base_path($file);
        $dryRun = (bool) $this->option('dry-run');
        $sourceName = (string) $this->option('source');
        $period = (string) $this->option('period');

        $this->components->info(sprintf(
            'Importando %s%s (fuente: %s, período por defecto: %s)',
            $path,
            $dryRun ? ' [DRY-RUN]' : '',
            $sourceName,
            $period,
        ));

        $batch = $dryRun ? null : ImportBatch::query()->create([
            'uuid' => (string) Str::uuid(),
            'command' => 'import:gobernantes-gt',
            'file' => $file,
            'source_name' => $sourceName,
            'dry_run' => false,
            'totals' => [],
        ]);

        $sink = $this->logSink($batch);

        try {
            $reader = new GobernantesFileReader($path);
            $importer = new GobernantesImporter($sink, $dryRun, $sourceName, $period);
            $totals = $importer->import($reader->rows());
        } catch (Throwable $exception) {
            $this->components->error($exception->getMessage());
            $sink->log(null, 'error', 'Importación abortada: '.$exception->getMessage());

            if ($batch !== null) {
                $batch->update(['totals' => $this->totalsWith($batch, ['errors' => 1])]);
            }

            return self::FAILURE;
        }

        if ($batch !== null) {
            $batch->update(['totals' => $totals]);
        }

        $this->renderSummary($totals, $batch);

        if ($this->option('report')) {
            $this->writeReport($totals, $path, $sourceName, $dryRun);
        }

        return $totals['errors'] > 0 ? self::SUCCESS : self::SUCCESS;
    }

    private function logSink(?ImportBatch $batch): ImportLogSink
    {
        if ($batch === null) {
            return new class implements ImportLogSink
            {
                public function log(?int $rowNumber, string $level, string $message, array $payload = []): void
                {
                    // En dry-run no se escribe nada: las incidencias se muestran en el resumen.
                }
            };
        }

        return new DatabaseLogSink($batch);
    }

    /** @param array<string, int> $totals */
    private function renderSummary(array $totals, ?ImportBatch $batch): void
    {
        $this->newLine();
        $this->table(
            ['Métrica', 'Valor'],
            [
                ['Filas leídas', $totals['rows']],
                ['Candidaturas creadas', $totals['candidates_created']],
                ['Candidaturas actualizadas', $totals['candidates_updated']],
                ['Perfiles creados', $totals['profiles_created']],
                ['Perfiles actualizados', $totals['profiles_updated']],
                ['Partidos creados', $totals['parties_created']],
                ['Municipios creados', $totals['municipalities_created']],
                ['Avisos', $totals['warnings']],
                ['Errores', $totals['errors']],
            ],
        );

        if ($batch !== null) {
            $this->line(sprintf('Lote: %s (id %d)', $batch->uuid, $batch->getKey()));

            $errors = $batch->logs()->where('level', 'error')->orderBy('row_number')->limit(20)->get();
            if ($errors->isNotEmpty()) {
                $this->newLine();
                $this->components->warn('Incidencias (se continúa con el resto de filas):');
                foreach ($errors as $error) {
                    $this->line(sprintf('  · fila %s: %s', $error->row_number ?? '—', $error->message));
                }
            }
        }

        if ($totals['errors'] === 0) {
            $this->components->info('Importación completada sin errores.');
        } else {
            $this->components->warn(sprintf(
                'Importación completada con %d errores (las filas válidas se importaron).',
                $totals['errors'],
            ));
        }
    }

    /** @param array<string, int> $totals */
    private function writeReport(array $totals, string $path, string $sourceName, bool $dryRun): void
    {
        $payload = [
            'file' => $path,
            'source' => $sourceName,
            'dry_run' => $dryRun,
            'imported_at' => now()->toIso8601String(),
            'totals' => $totals,
        ];

        $name = 'imports/gobernantes-'.now()->format('Ymd-His').'.json';
        Storage::disk('local')->put($name, json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

        $this->line('Reporte: storage/app/'.$name);
    }

    /**
     * @param  array<string, int>  $extra
     * @return array<string, int>
     */
    private function totalsWith(?ImportBatch $batch, array $extra): array
    {
        return [...(array) ($batch?->totals ?? []), ...$extra];
    }
}
