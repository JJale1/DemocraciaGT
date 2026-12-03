<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Candidate;
use App\Models\CandidateProfile;
use App\Models\ImportBatch;
use App\Models\PoliticalParty;
use App\Services\Import\DatabaseLogSink;
use App\Services\Import\ImportLogSink;
use Illuminate\Console\Command;
use Illuminate\Support\Str;
use Throwable;

final class ImportOpenSanctionsDiputadosCommand extends Command
{
    protected $signature = 'import:opensanctions-diputados
        {file : Ruta al archivo targets.simple.csv de OpenSanctions}
        {--dry-run : Simula la importacion sin escribir en la base de datos}
        {--source=OpenSanctions : Nombre de la fuente para trazabilidad}
        {--period=2024-2028 : Periodo legislativo por defecto}';

    protected $description = 'Importa diputados de Guatemala desde OpenSanctions (targets.simple.csv) con upsert idempotente';

    public function handle(): int
    {
        $file = (string) $this->argument('file');
        $path = str_starts_with($file, '/') ? $file : base_path($file);
        $dryRun = (bool) $this->option('dry-run');
        $sourceName = (string) $this->option('source');
        $period = (string) $this->option('period');

        if (! is_file($path) || ! is_readable($path)) {
            $this->components->error("Archivo no encontrado o no legible: {$path}");
            return self::FAILURE;
        }

        $message = sprintf(
            'Importando diputados de OpenSanctions desde %s%s (fuente: %s, periodo: %s)',
            $path,
            $dryRun ? ' [DRY-RUN]' : '',
            $sourceName,
            $period,
        );
        $this->components->info($message);

        $batch = $dryRun ? null : ImportBatch::query()->create([
            'uuid' => (string) Str::uuid(),
            'command' => 'import:opensanctions-diputados',
            'file' => $file,
            'source_name' => $sourceName,
            'dry_run' => false,
            'totals' => [],
        ]);

        $sink = $dryRun
            ? new class implements \App\Services\Import\ImportLogSink {
                public function log(?int $rowNumber, string $level, string $message, array $payload = []): void {}
            }
            : new DatabaseLogSink($batch);

        $totals = [
            'rows' => 0,
            'candidates_created' => 0,
            'candidates_updated' => 0,
            'profiles_created' => 0,
            'profiles_updated' => 0,
            'parties_created' => 0,
            'warnings' => 0,
            'errors' => 0,
        ];

        try {
            $handle = fopen($file, 'r');
            if (! $handle) {
                throw new \RuntimeException("No se pudo abrir el archivo: {$file}");
            }

            $headers = fgetcsv($handle);
            if ($headers === false) {
                throw new \RuntimeException('El archivo CSV no tiene cabeceras.');
            }

            $headerMap = [];
            foreach ($headers as $index => $header) {
                $headerMap[$header] = $index;
            }

            $programFilters = ['EU-GTM', 'SECO-GUATEMALA', 'CA-SEMA', 'GB-AC', 'US-CORRUPT-353', 'US-NARCO', 'US-TCO', 'US-GLOMAG', 'INTERPOL-RN'];
            $countryFilter = 'gt';

            while (($row = fgetcsv($handle)) !== false) {
                $totals['rows']++;
                $rowNumber = $totals['rows'];

                $schema = $row[$headerMap['schema'] ?? 1] ?? '';
                $countries = $row[$headerMap['countries'] ?? 5] ?? '';
                $programs = $row[$headerMap['program_ids'] ?? 11] ?? '';

                if ($schema !== 'Person') continue;
                if (! str_contains($countries, $countryFilter)) continue;

                $hasProgram = false;
                foreach ($programFilters as $pf) {
                    if (str_contains($programs, $pf)) {
                        $hasProgram = true;
                        break;
                    }
                }
                if (!$hasProgram) continue;

                try {
                    $this->importDeputado($row, $headerMap, $sink, $totals, $rowNumber, $sourceName, $period, $dryRun);
                } catch (Throwable $exception) {
                    $totals['errors']++;
                    $sink->log($rowNumber, 'error', 'No se pudo importar: ' . $exception->getMessage(), [
                        'exception' => $exception::class,
                    ]);
                }
            }

            fclose($handle);
        } catch (Throwable $exception) {
            $this->components->error($exception->getMessage());
            $sink->log(null, 'error', 'Importacion abortada: ' . $exception->getMessage());
            if ($batch !== null) {
                $batch->update(['totals' => $this->totalsWith($batch, ['errors' => 1])]);
            }
            return self::FAILURE;
        }

        if ($batch !== null) {
            $batch->update(['totals' => $totals]);
        }

        $this->renderSummary($totals, $batch);

        return self::SUCCESS;
    }

    private function importDeputado(
        array $row,
        array $headerMap,
        \App\Services\Import\ImportLogSink $sink,
        array &$totals,
        int $rowNumber,
        string $sourceName,
        string $period,
        bool $dryRun
    ): void {
        $openSanctionsId = $this->string($row[$headerMap['id'] ?? 0] ?? null);
        $name = $this->string($row[$headerMap['name'] ?? 2] ?? null);
        $birthDate = $this->string($row[$headerMap['birth_date'] ?? 4] ?? null);
        $addresses = $row[$headerMap['addresses'] ?? 6] ?? '';
        $identifiers = $row[$headerMap['identifiers'] ?? 7] ?? '';
        $emails = $row[$headerMap['emails'] ?? 10] ?? '';

        if ($name === null) {
            $this->logError($totals, $sink, $rowNumber, 'Sin nombre', []);
            return;
        }

        $programIds = $this->string($row[$headerMap['program_ids'] ?? 11] ?? null) ?? '';
        $party = $this->resolveParty($programIds, $totals, $rowNumber, $dryRun);

        $openSanctionsIdNormalized = strtolower($openSanctionsId);
        $candidate = Candidate::withTrashed()->whereRaw('lower(open_sanctions_id) = ?', [$openSanctionsIdNormalized])->first();
        $slug = Str::slug($name . '-' . $openSanctionsId);

        $attributes = [
            'open_sanctions_id' => $openSanctionsId,
            'political_party_id' => $party?->id,
            'department_id' => null,
            'municipality_id' => null,
            'office' => 'diputado_distrital',
            'candidate_role' => 'titular',
            'full_name' => $name,
            'ballot_name' => Str::limit($name, 40),
            'electoral_period' => $period,
            'status' => 'inscribed',
            'slug' => Str::slug($name . '-' . $openSanctionsId),
        ];

        if ($dryRun) {
            $totals[$candidate === null ? 'candidates_created' : 'candidates_updated']++;
        } else {
            if ($candidate === null) {
                $candidate = Candidate::create([...$attributes, 'slug' => Str::slug($name . '-' . $openSanctionsId)]);
                $totals['candidates_created']++;
            } else {
                $candidate->fill($attributes)->save();
                $totals['candidates_updated']++;
            }
        }

        $profile = CandidateProfile::query()->firstOrNew(['candidate_id' => $candidate->getKey()]);

        $profileData = [
            'biography' => $this->extractBiography($addresses, $identifiers, $emails),
            'government_plan' => null,
            'trajectory' => $this->extractTrajectory($addresses),
            'profession' => 'Diputado al Congreso de la Republica',
            'education' => null,
            'birth_date' => $birthDate,
            'social_networks' => ['email' => $emails],
            'source_url' => "https://opensanctions.org/entities/{$openSanctionsId}/",
            'source_name' => $sourceName,
            'is_published' => true,
            'consent_given' => true,
            'last_verified_at' => now(),
        ];

        if ($dryRun) {
            $totals[$profile->exists ? 'profiles_updated' : 'profiles_created']++;
        } else {
            $existed = $profile->exists;
            $profile->fill($profileData);
            if (! $existed) {
                $profile->candidate_id = $candidate->getKey();
            }
            $profile->save();
            $totals[$existed ? 'profiles_updated' : 'profiles_created']++;
        }

        $totals['rows']++;
    }

    private function resolveParty(string $programIds, array &$totals, int $rowNumber, bool $dryRun): ?\App\Models\PoliticalParty
    {
        $knownParties = [
            'UNE' => 'Unidad Nacional de la Esperanza',
            'SEMILLA' => 'Movimiento Semilla',
            'VAMOS' => 'Vision con Valores',
            'CABAL' => 'Partido Cabal',
            'VALOR' => 'Valor',
            'CREO' => 'Compromiso, Renovacion y Orden',
            'TODOS' => 'Todos',
            'MI FAMILIA' => 'MI FAMILIA',
            'BIEN' => 'Bienestar Nacional',
            'VOS' => 'Voluntad, Oportunidad y Solidaridad',
            'CABAL' => 'Partido Cabal',
            'WINAQ' => 'Movimiento Politico WINAQ',
            'URNG' => 'Unidad Revolucionaria Nacional Guatemalteca',
            'FCN' => 'Frente de Convergencia Nacional',
            'CREO' => 'Compromiso, Renovacion y Orden',
            'POD' => 'Podemos',
            'PAN' => 'Partido de Avanzada Nacional',
            'PPN' => 'Partido Politico Nosotros',
            'PU' => 'Partido Unionista',
            'VOS' => 'Voluntad, Oportunidad y Solidaridad',
            'URNG' => 'Unidad Revolucionaria Nacional Guatemalteca',
            'VIVA' => 'Vision con Valores',
            'VICTORIA' => 'Victoria',
            'VAMOS' => 'Vamos',
        ];

        $acronym = null;
        foreach ($knownParties as $acr => $name) {
            if (stripos($programIds, $acr) !== false) {
                $acronym = $acr;
                break;
            }
        }

        if ($acronym === null) {
            return null;
        }

        $party = \App\Models\PoliticalParty::query()
            ->whereRaw('lower(acronym) = ?', [strtolower($acronym)])
            ->first();

        if ($party !== null) {
            if ($party->trashed()) {
                $party->restore();
            }
            return $party;
        }

        $fullName = $knownParties[$acronym] ?? $acronym;
        if ($dryRun) {
            return new \App\Models\PoliticalParty(['name' => $fullName, 'acronym' => $acronym, 'is_active' => true]);
        }

        $party = \App\Models\PoliticalParty::query()->create([
            'name' => $fullName,
            'acronym' => $acronym,
            'scope' => 'national',
            'is_active' => true,
        ]);
        $totals['parties_created']++;

        return $party;
    }

    private function extractBiography(string $addresses, string $identifiers, string $emails): string
    {
        $parts = [];
        if ($addresses) $parts[] = "Direccion: {$addresses}";
        if ($identifiers) $parts[] = "Identificadores: {$identifiers}";
        if ($emails) $parts[] = "Contacto: {$emails}";

        return implode("\n", $parts) ?: 'Informacion importada desde OpenSanctions (fuente abierta).';
    }

    private function extractTrajectory(string $addresses): ?string
    {
        return $addresses ? "Direccion registrada: {$addresses}" : null;
    }

    private function string(mixed $value): ?string
    {
        if (! is_string($value) && ! is_numeric($value)) return null;
        $string = trim((string) $value);
        return $string === '' ? null : $string;
    }

    public function logError(array &$totals, \App\Services\Import\ImportLogSink $sink, int $rowNumber, string $message, array $data = []): void
    {
        $totals['errors']++;
        $sink->log($rowNumber, 'error', $message, ['data' => $data]);
    }

    private function renderSummary(array $totals, $batch): void
    {
        $this->newLine();
        $this->table(
            ['Metrica', 'Valor'],
            [
                ['Filas procesadas', $totals['rows']],
                ['Candidaturas creadas', $totals['candidates_created']],
                ['Candidaturas actualizadas', $totals['candidates_updated']],
                ['Perfiles creados', $totals['profiles_created']],
                ['Perfiles actualizados', $totals['profiles_updated']],
                ['Partidos creados', $totals['parties_created']],
                ['Avisos', $totals['warnings']],
                ['Errores', $totals['errors']],
            ],
        );

        if ($batch !== null) {
            $this->line(sprintf('Lote: %s (id %d)', $batch->uuid, $batch->getKey()));
        }

        if ($totals['errors'] > 0) {
            $this->components->warn(sprintf(
                'Importacion completada con %d errores (las filas validas se importaron).',
                $totals['errors'],
            ));
        } else {
            $this->components->info('Importacion completada sin errores.');
        }
    }

    private function totalsWith($batch, array $extra): array
    {
        return [...(array) ($batch?->totals ?? []), ...$extra];
    }
}
