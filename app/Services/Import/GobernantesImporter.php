<?php

declare(strict_types=1);

namespace App\Services\Import;

use App\Enums\CandidateOffice;
use App\Enums\CandidateStatus;
use App\Models\Candidate;
use App\Models\CandidateProfile;
use App\Models\Department;
use App\Models\Municipality;
use App\Models\PoliticalParty;
use Illuminate\Support\Str;
use Throwable;

/**
 * Upsert de candidaturas y perfiles desde el formato de Gobernantes.info.
 *
 * Cada fila se procesa de forma aislada: si una falla (departamento inexistente,
 * cargo no reconocido, datos incoherentes) se registra el error y se continúa con
 * la siguiente, de modo que una importación de miles de filas nunca se pierde por
 * un único registro defectuoso.
 */
final class GobernantesImporter
{
    /** Cargos aceptados (alias → enum). */
    private const OFFICE_ALIASES = [
        'presidente' => CandidateOffice::Presidente,
        'presidenta' => CandidateOffice::Presidente,
        'presidente_de_la_republica' => CandidateOffice::Presidente,
        'presidenta_de_la_republica' => CandidateOffice::Presidente,
        'presidente_y_vicepresidente' => CandidateOffice::Presidente,
        'vicepresidente' => CandidateOffice::Vicepresidente,
        'vicepresidenta' => CandidateOffice::Vicepresidente,
        'diputado_distrital' => CandidateOffice::DiputadoDistrital,
        'diputada_distrital' => CandidateOffice::DiputadoDistrital,
        'diputado_por_distrito' => CandidateOffice::DiputadoDistrital,
        'diputado_distrito' => CandidateOffice::DiputadoDistrital,
        'diputado_lista_nacional' => CandidateOffice::DiputadoListaNacional,
        'diputada_lista_nacional' => CandidateOffice::DiputadoListaNacional,
        'diputado_por_lista_nacional' => CandidateOffice::DiputadoListaNacional,
        'listado_nacional' => CandidateOffice::DiputadoListaNacional,
        'lista_nacional' => CandidateOffice::DiputadoListaNacional,
        'alcalde' => CandidateOffice::Alcalde,
        'alcaldesa' => CandidateOffice::Alcalde,
        'intendente' => CandidateOffice::Alcalde,
        'sindico' => CandidateOffice::Sindico,
        'sindica' => CandidateOffice::Sindico,
        'sindico_municipal' => CandidateOffice::Sindico,
        'concejal' => CandidateOffice::Concejal,
        'concejala' => CandidateOffice::Concejal,
        'regidor' => CandidateOffice::Concejal,
        'regidora' => CandidateOffice::Concejal,
    ];

    /** @var list<Department>|null */
    private ?array $departmentCache = null;

    /** @var array<string, int> */
    private array $totals = [
        'rows' => 0,
        'candidates_created' => 0,
        'candidates_updated' => 0,
        'profiles_created' => 0,
        'profiles_updated' => 0,
        'parties_created' => 0,
        'municipalities_created' => 0,
        'warnings' => 0,
        'errors' => 0,
    ];

    public function __construct(
        private readonly ImportLogSink $logs,
        private readonly bool $dryRun = false,
        private readonly string $sourceName = 'Gobernantes.info',
        private readonly string $defaultPeriod = '2028-2032',
    ) {}

    /**
     * @param  iterable<int, array{row: int, data: array<string, mixed>}>  $rows
     * @return array<string, int>
     */
    public function import(iterable $rows): array
    {
        foreach ($rows as $entry) {
            $this->totals['rows']++;
            $rowNumber = $entry['row'];

            try {
                $this->importRow($entry['data'], $rowNumber);
            } catch (Throwable $exception) {
                $this->totals['errors']++;
                $this->logs->log($rowNumber, 'error', 'No se pudo importar la fila: '.$exception->getMessage(), [
                    'exception' => $exception::class,
                    'data' => $entry['data'],
                ]);
            }
        }

        return $this->totals;
    }

    /** @param array<string, mixed> $data */
    private function importRow(array $data, int $rowNumber): void
    {
        $name = $this->string($data['name'] ?? null);
        if ($name === null) {
            $this->fail($rowNumber, 'La fila no tiene nombre de candidatura.', $data);

            return;
        }

        $office = $this->office($data['office'] ?? null);
        if ($office === null) {
            $this->fail($rowNumber, sprintf('Cargo no reconocido: "%s".', (string) ($data['office'] ?? '')), $data);

            return;
        }

        $period = $this->period($data['period'] ?? null);
        if ($period === null) {
            $this->fail($rowNumber, sprintf('Período electoral inválido: "%s".', (string) ($data['period'] ?? '')), $data);

            return;
        }

        $department = $this->department($data['department'] ?? null);
        $municipality = null;

        // Coherencia geografía ↔ cargo (la base tiene un CHECK que lo exige).
        if ($office->isMunicipal()) {
            if ($department === null) {
                $this->fail($rowNumber, sprintf('El cargo %s requiere un departamento válido.', $office->value), $data);

                return;
            }

            $municipality = $this->municipality($department, $data['municipality'] ?? null, $rowNumber);
            if ($municipality === null) {
                $this->fail($rowNumber, 'El cargo municipal requiere un municipio (no se indicó o no se pudo crear).', $data);

                return;
            }
        } elseif ($office->isDistrict()) {
            if ($department === null) {
                $this->fail($rowNumber, sprintf('El cargo %s requiere un departamento válido.', $office->value), $data);

                return;
            }
        } else {
            // Cargos nacionales: sin geografía.
            if ($department !== null) {
                $this->warn($rowNumber, 'Se ignora el departamento: el cargo es nacional.', ['department' => $department->name]);
                $department = null;
            }
        }

        // Sin partido = candidatura independiente (la columna admite NULL).
        $party = $this->party($data, $rowNumber);

        $sourceUrl = $this->sourceUrl($data['source_url'] ?? null, $rowNumber);

        $candidate = $this->upsertCandidate(
            name: $name,
            office: $office,
            period: $period,
            partyId: $party?->getKey(),
            departmentId: $department?->getKey(),
            municipalityId: $municipality?->getKey(),
            ballotNumber: $this->smallInt($data['ballot_number'] ?? null),
            listPosition: $this->smallInt($data['list_position'] ?? null),
            rowNumber: $rowNumber,
        );

        $this->upsertProfile($candidate, $data, $sourceUrl, $rowNumber);

        $this->logs->log($rowNumber, 'info', sprintf(
            'Candidatura procesada: %s (%s, %s).',
            $candidate->full_name,
            $office->label(),
            $party?->acronym ?? 'independiente',
        ), ['slug' => $candidate->slug]);
    }

    private function upsertCandidate(
        string $name,
        CandidateOffice $office,
        string $period,
        ?int $partyId,
        ?int $departmentId,
        ?int $municipalityId,
        ?int $ballotNumber,
        ?int $listPosition,
        int $rowNumber,
    ): Candidate {
        $candidate = Candidate::withTrashed()
            ->where('full_name', $name)
            ->where('office', $office->value)
            ->where('electoral_period', $period)
            ->first();

        $attributes = [
            'political_party_id' => $partyId,
            'department_id' => $departmentId,
            'municipality_id' => $municipalityId,
            'office' => $office,
            'candidate_role' => 'titular',
            'full_name' => $name,
            'ballot_name' => Str::limit($name, 40, ''),
            'electoral_period' => $period,
            'ballot_number' => $ballotNumber,
            'list_position' => $listPosition,
        ];

        if ($this->dryRun) {
            return $candidate ?? new Candidate([...$attributes, 'slug' => $this->slugFor($name, $office, $period)]);
        }

        if ($candidate === null) {
            $candidate = new Candidate([...$attributes, 'slug' => $this->slugFor($name, $office, $period)]);
            $candidate->save();
            $this->totals['candidates_created']++;
        } else {
            if ($candidate->trashed()) {
                $candidate->restore();
            }

            $candidate->fill($attributes)->save();
            $this->totals['candidates_updated']++;
        }

        if ($candidate->status !== CandidateStatus::Inscribed) {
            // Datos oficiales de candidaturas: se publican como inscritas cuando el
            // estado actual permite la transición (precandidatura → inscripción).
            if ($candidate->status === CandidateStatus::Precandidate) {
                $candidate->transitionStatus(CandidateStatus::Inscribed);
            } else {
                $this->warn($rowNumber, sprintf(
                    'La candidatura queda en estado %s (no se fuerza la inscripción).',
                    $candidate->status->value,
                ));
            }
        }

        return $candidate;
    }

    /** @param array<string, mixed> $data */
    private function upsertProfile(Candidate $candidate, array $data, ?string $sourceUrl, int $rowNumber): void
    {
        $profile = CandidateProfile::query()->firstOrNew(['candidate_id' => $candidate->getKey()]);

        $attributes = [
            'biography' => $this->string($data['biography'] ?? null),
            'government_plan' => $this->string($data['government_plan'] ?? null),
            'trajectory' => $this->string($data['trajectory'] ?? null),
            'profession' => $this->string($data['profession'] ?? null),
            'education' => $this->string($data['education'] ?? null),
            'source_url' => $sourceUrl,
            'source_name' => $this->sourceName,
            'is_published' => true,
            'consent_given' => true,
            'last_verified_at' => now(),
        ];

        if ($this->dryRun) {
            $this->totals[$profile->exists ? 'profiles_updated' : 'profiles_created']++;

            return;
        }

        $existed = $profile->exists;
        $profile->fill($attributes);

        if (! $existed) {
            $profile->candidate_id = $candidate->getKey();
        }

        $profile->save();
        $this->totals[$existed ? 'profiles_updated' : 'profiles_created']++;

        if ($sourceUrl === null) {
            $this->warn($rowNumber, 'El perfil se publica sin `source_url` (sin botón de fuente oficial).');
        }
    }

    private function party(array $data, int $rowNumber): ?PoliticalParty
    {
        $name = $this->string($data['party'] ?? null);
        $acronym = $this->string($data['party_acronym'] ?? null);

        if ($name === null && $acronym === null) {
            $this->warn($rowNumber, 'Sin partido: se importa como candidatura independiente.');

            return null;
        }

        $query = PoliticalParty::withTrashed();
        $party = null;

        if ($acronym !== null) {
            $party = (clone $query)->whereRaw('lower(acronym) = ?', [mb_strtolower($acronym)])->first();
        }

        if ($party === null && $name !== null) {
            $party = (clone $query)->whereRaw('lower(name) = ?', [mb_strtolower($name)])->first();
        }

        if ($party !== null) {
            if ($party->trashed() && ! $this->dryRun) {
                $party->restore();
            }

            return $party;
        }

        // El CSV trae un partido que no existe: se crea (upsert) para no perder la fila.
        $acronym = $acronym ?? Str::upper(Str::substr((string) preg_replace('/[^A-Za-zÁÉÍÓÚÑ]/', '', (string) $name), 0, 6));
        $color = $this->color($data['party_color'] ?? null, $rowNumber);

        if ($this->dryRun) {
            $this->totals['parties_created']++;

            return new PoliticalParty([
                'name' => $name ?? $acronym,
                'acronym' => $acronym,
                'color_hex' => $color,
                'scope' => 'national',
                'is_active' => true,
            ]);
        }

        $party = PoliticalParty::query()->create([
            'name' => $name ?? $acronym,
            'acronym' => $acronym,
            'color_hex' => $color,
            'scope' => 'national',
            'is_active' => true,
        ]);

        $this->totals['parties_created']++;
        $this->logs->log($rowNumber, 'info', sprintf('Partido creado: %s (%s).', $party->name, $party->acronym));

        return $party;
    }

    private function department(mixed $value): ?Department
    {
        $raw = $this->string($value);
        if ($raw === null) {
            return null;
        }

        $normalized = $this->normalize($raw);
        $this->departmentCache ??= Department::query()->get()->all();

        foreach ($this->departmentCache as $department) {
            if ($this->normalize($department->name) === $normalized
                || $this->normalize((string) $department->slug) === $normalized
                || $this->normalize((string) $department->iso_code) === $normalized) {
                return $department;
            }
        }

        return null;
    }

    private function municipality(Department $department, mixed $value, int $rowNumber): ?Municipality
    {
        $raw = $this->string($value);
        if ($raw === null) {
            return null;
        }

        $normalized = $this->normalize($raw);
        $municipality = Municipality::query()
            ->where('department_id', $department->getKey())
            ->get()
            ->first(fn (Municipality $item): bool => $this->normalize($item->name) === $normalized
                || $this->normalize((string) $item->slug) === $normalized);

        if ($municipality !== null) {
            return $municipality;
        }

        if ($this->dryRun) {
            $this->totals['municipalities_created']++;

            return new Municipality(['name' => $raw, 'department_id' => $department->getKey(), 'slug' => Str::slug($raw)]);
        }

        // La geografía municipal no estaba sembrada: se crea para poder ubicar la candidatura.
        $municipality = Municipality::query()->create([
            'department_id' => $department->getKey(),
            'name' => $raw,
            'slug' => Str::slug($raw),
            'sort_order' => 10,
            'is_active' => true,
        ]);

        $this->totals['municipalities_created']++;
        $this->logs->log($rowNumber, 'info', sprintf('Municipio creado: %s (%s).', $municipality->name, $department->name));

        return $municipality;
    }

    private function office(mixed $value): ?CandidateOffice
    {
        $raw = $this->string($value);
        if ($raw === null) {
            return null;
        }

        $key = (string) preg_replace('/[^a-z0-9]+/', '_', $this->normalize($raw));
        $key = trim($key, '_');

        return self::OFFICE_ALIASES[$key] ?? null;
    }

    private function period(mixed $value): ?string
    {
        $raw = $this->string($value) ?? $this->defaultPeriod;

        if (preg_match('/(\d{4})\D+(\d{4})/', $raw, $matches) === 1) {
            $start = (int) $matches[1];
            $end = (int) $matches[2];

            // La base exige exactamente cuatro años de lapso.
            return $end - $start === 4 ? "{$start}-{$end}" : null;
        }

        return null;
    }

    private function sourceUrl(mixed $value, int $rowNumber): ?string
    {
        $raw = $this->string($value);
        if ($raw === null) {
            return null;
        }

        if (filter_var($raw, FILTER_VALIDATE_URL) === false) {
            $this->warn($rowNumber, sprintf('URL de fuente inválida, se descarta: "%s".', $raw));

            return null;
        }

        return Str::limit($raw, 500, '');
    }

    private function color(mixed $value, int $rowNumber): ?string
    {
        $raw = $this->string($value);
        if ($raw === null) {
            return null;
        }

        if (preg_match('/^#[0-9A-Fa-f]{6}$/', $raw) !== 1) {
            $this->warn($rowNumber, sprintf('Color de partido inválido (#RRGGBB esperado): "%s".', $raw));

            return null;
        }

        return $raw;
    }

    private function slugFor(string $name, CandidateOffice $office, string $period): string
    {
        $base = Str::limit(Str::slug($name.'-'.$office->value.'-'.$period), 200, '');
        $slug = $base;
        $suffix = 2;

        while (Candidate::withTrashed()->where('slug', $slug)->exists()) {
            $slug = $base.'-'.$suffix;
            $suffix++;
        }

        return $slug;
    }

    private function smallInt(mixed $value): ?int
    {
        $raw = $this->string($value);
        if ($raw === null || ! is_numeric($raw)) {
            return null;
        }

        $number = (int) $raw;

        return $number > 0 ? $number : null;
    }

    private function string(mixed $value): ?string
    {
        if (! is_string($value) && ! is_numeric($value)) {
            return null;
        }

        $string = trim((string) $value);

        return $string === '' ? null : $string;
    }

    private function normalize(string $value): string
    {
        $value = strtr(mb_strtolower($value), ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n']);
        $value = (string) preg_replace('/[^a-z0-9]+/', ' ', $value);

        return trim($value);
    }

    /** @param array<string, mixed> $data */
    private function fail(int $rowNumber, string $message, array $data = []): void
    {
        $this->totals['errors']++;
        $this->logs->log($rowNumber, 'error', $message, ['data' => $data]);
    }

    /** @param array<string, mixed> $payload */
    private function warn(int $rowNumber, string $message, array $payload = []): void
    {
        $this->totals['warnings']++;
        $this->logs->log($rowNumber, 'warning', $message, $payload);
    }
}
