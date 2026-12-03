<?php

declare(strict_types=1);

namespace App\Services\Import;

use App\Enums\CandidateOffice;
use App\Enums\CandidateStatus;
use App\Models\Candidate;
use App\Models\CandidateProfile;
use App\Models\Department;
use App\Models\PoliticalParty;
use App\Support\PartyMatcher;
use Illuminate\Support\Str;
use Throwable;

/**
 * Carga los diputados en funciones del Congreso de la República (dataset
 * OpenSanctions `gt_congress`) como candidaturas + perfil base.
 *
 * Cada entidad se procesa de forma aislada: si algo falla (nombre ausente, fecha
 * de nacimiento imposible, distrito que no corresponde a ningún departamento…)
 * se registra el error en `import_logs` y se continúa con la siguiente, igual que
 * en la importación de Gobernantes.info.
 *
 * Reglas del módulo:
 *  - `candidate_profiles.is_active = true`: son personas que ejercen el cargo hoy.
 *  - `is_published = true` y `consent_given = true`: dato público de interés
 *    público, no un consentimiento del diputado.
 *  - `source_url` guarda **la URL exacta** de la que salió el dato (el CV del
 *    diputado en congreso.gob.gt si el dataset lo trae, y si no la página del
 *    dataset en OpenSanctions).
 *  - El partido se contrasta con `political_parties`; si no existe se da de alta
 *    (salvo los independientes, que se dejan en `NULL`).
 */
final class DiputadosImporter
{
    /** Nombres que significan "sin partido" (se importan como independientes). */
    private const INDEPENDENT = ['independiente', 'independent', 'sin partido', 'no partidario'];

    /** @var array<string, Department>|null */
    private ?array $departmentCache = null;

    /** @var array<string, PoliticalParty>|null */
    private ?array $partyCache = null;

    /** @var array<string, int> */
    private array $totals = [
        'rows' => 0,
        'candidates_created' => 0,
        'candidates_updated' => 0,
        'profiles_created' => 0,
        'profiles_updated' => 0,
        'parties_created' => 0,
        'independents' => 0,
        'warnings' => 0,
        'errors' => 0,
    ];

    /** @var list<string> Partidos creados durante esta ejecución (resumen). */
    private array $createdParties = [];

    public function __construct(
        private readonly ImportLogSink $logs,
        private readonly bool $dryRun = false,
        private readonly string $office = 'auto',
        private readonly string $period = '2024-2028',
        private readonly CandidateStatus $status = CandidateStatus::Elected,
        private readonly string $sourceName = 'OpenSanctions · Congreso de la República',
        private readonly string $sourcePage = OpenSanctionsDataset::DATASET_URL,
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

    /** @return list<string> */
    public function createdParties(): array
    {
        return $this->createdParties;
    }

    /** @param array<string, mixed> $data */
    private function importRow(array $data, int $rowNumber): void
    {
        $name = $this->string($data['name'] ?? null);
        if ($name === null) {
            $this->fail($rowNumber, 'La entidad no tiene nombre.', $data);

            return;
        }

        $office = $this->office($data, $rowNumber);
        if ($office === null) {
            return;
        }

        $department = null;
        if ($office->isDistrict()) {
            $department = $this->department($data['district'] ?? null);

            if ($department === null) {
                $this->fail($rowNumber, sprintf(
                    'El distrito "%s" no corresponde a ningún departamento de Guatemala; la fila se omite.',
                    (string) ($data['district'] ?? ''),
                ), $data);

                return;
            }
        }

        $party = $this->party($data['party'] ?? null, $rowNumber);

        $candidate = $this->upsertCandidate(
            name: $name,
            office: $office,
            partyId: $party?->getKey(),
            departmentId: $department?->getKey(),
            rowNumber: $rowNumber,
        );

        $this->applyStatus($candidate, $rowNumber);
        $this->upsertProfile($candidate, $data, $rowNumber);

        $this->logs->log($rowNumber, 'info', sprintf(
            'Diputación procesada: %s (%s, %s).',
            $candidate->full_name,
            $office->label(),
            $party?->acronym ?? 'independiente',
        ), ['slug' => $candidate->slug, 'opensanctions_id' => $this->string($data['id'] ?? null)]);
    }

    /**
     * Decide el cargo: `--office` fijo o `auto` (distrito cuando el dataset lo trae
     * y coincide con un departamento; lista nacional en caso contrario).
     *
     * @param  array<string, mixed>  $data
     */
    private function office(array $data, int $rowNumber): ?CandidateOffice
    {
        if ($this->office === 'auto') {
            $district = $this->string($data['district'] ?? null);
            if ($district !== null && $this->department($district) !== null) {
                return CandidateOffice::DiputadoDistrital;
            }

            if ($district !== null) {
                $this->warn($rowNumber, sprintf(
                    'Distrito "%s" fuera del catálogo: se importa como diputado de lista nacional.',
                    $district,
                ));
            }

            return CandidateOffice::DiputadoListaNacional;
        }

        return CandidateOffice::tryFrom($this->office)
            ?? $this->officeFail($rowNumber);
    }

    private function officeFail(int $rowNumber): ?CandidateOffice
    {
        $this->fail($rowNumber, sprintf('Cargo no reconocido: "%s".', $this->office));

        return null;
    }

    private function upsertCandidate(
        string $name,
        CandidateOffice $office,
        ?int $partyId,
        ?int $departmentId,
        int $rowNumber,
    ): Candidate {
        $candidate = Candidate::withTrashed()
            ->where('full_name', $name)
            ->where('office', $office->value)
            ->where('electoral_period', $this->period)
            ->first();

        $attributes = [
            'political_party_id' => $partyId,
            'department_id' => $departmentId,
            'municipality_id' => null,
            'office' => $office,
            'candidate_role' => 'titular',
            'full_name' => $name,
            'ballot_name' => Str::limit($name, 40, ''),
            'electoral_period' => $this->period,
            'ballot_number' => null,
            'list_position' => null,
        ];

        if ($this->dryRun) {
            $this->totals[$candidate === null ? 'candidates_created' : 'candidates_updated']++;

            return $candidate ?? new Candidate([...$attributes, 'slug' => $this->slugFor($name)]);
        }

        if ($candidate === null) {
            $candidate = new Candidate([...$attributes, 'slug' => $this->slugFor($name)]);
            $candidate->save();
            $this->totals['candidates_created']++;
        } else {
            if ($candidate->trashed()) {
                $candidate->restore();
            }

            $candidate->fill($attributes)->save();
            $this->totals['candidates_updated']++;
        }

        return $candidate;
    }

    /**
     * Un diputado en funciones está `elected`. La transición se hace por los
     * pasos permitidos (precandidatura → inscripción → electo) para respetar el
     * calendario electoral; si el estado actual no permite avanzar se deja como
     * está y se avisa.
     */
    private function applyStatus(Candidate $candidate, int $rowNumber): void
    {
        if ($this->dryRun || $candidate->status === $this->status) {
            return;
        }

        while ($candidate->status !== $this->status) {
            $next = $this->nextStep($candidate->status, $this->status);

            if ($next === null) {
                $this->warn($rowNumber, sprintf(
                    'La candidatura de %s queda en estado %s (no se fuerza el paso a %s).',
                    $candidate->full_name,
                    $candidate->status->label(),
                    $this->status->label(),
                ));

                return;
            }

            $candidate->transitionStatus($next);
        }
    }

    private function nextStep(CandidateStatus $from, CandidateStatus $to): ?CandidateStatus
    {
        if ($from === $to) {
            return null;
        }

        // Único salto permitido: precandidatura → electo se hace vía inscripción.
        if ($from === CandidateStatus::Precandidate && $to === CandidateStatus::Elected) {
            return CandidateStatus::Inscribed;
        }

        $allowed = match ($from) {
            CandidateStatus::Precandidate => [CandidateStatus::Inscribed, CandidateStatus::Withdrawn],
            CandidateStatus::Inscribed => [CandidateStatus::Withdrawn, CandidateStatus::Disqualified, CandidateStatus::Elected],
            default => [],
        };

        return in_array($to, $allowed, true) ? $to : null;
    }

    /** @param array<string, mixed> $data */
    private function upsertProfile(Candidate $candidate, array $data, int $rowNumber): void
    {
        $profile = CandidateProfile::query()->firstOrNew(['candidate_id' => $candidate->getKey()]);

        $birthDate = $this->birthDate($data['birth_date'] ?? null, $rowNumber);
        $sourceUrl = $this->sourceUrl($data['source_url'] ?? null);
        $biography = $profile->biography ?? $this->biography($candidate, $data);

        $attributes = [
            'birth_date' => $birthDate,
            'biography' => $biography,
            'source_url' => $sourceUrl ?? $this->sourcePage,
            'source_name' => $this->sourceName,
            'is_published' => true,
            'consent_given' => true,
            'is_active' => true,
            'last_verified_at' => now(),
            'verification_notes' => $this->notes($data),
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
            $this->warn($rowNumber, 'Sin URL propia en el dataset: se usa la página del conjunto de datos como fuente.');
        }
    }

    /** @param array<string, mixed> $data */
    private function biography(Candidate $candidate, array $data): ?string
    {
        $parts = [sprintf(
            'Diputada(o) en funciones del Congreso de la República de Guatemala (periodo %s).',
            $this->period,
        )];

        $party = $this->string($data['party'] ?? null);
        if ($party !== null && strtolower($party) !== 'independiente') {
            $parts[] = 'Partido declarado: '.$party.'.';
        }

        $district = $this->string($data['district'] ?? null);
        if ($district !== null) {
            $parts[] = 'Distrito: '.$district.'.';
        }

        return implode(' ', $parts);
    }

    /** @param array<string, mixed> $data */
    private function notes(array $data): string
    {
        $bits = [
            'Importado de OpenSanctions (dataset gt_congress).',
        ];

        if ($id = $this->string($data['id'] ?? null)) {
            $bits[] = 'Entidad: '.$id.'.';
        }

        if ($dataset = $this->string($data['dataset'] ?? null)) {
            $bits[] = 'Conjunto: '.$dataset.'.';
        }

        $bits[] = 'Revisado el '.now()->toDateString().'.';

        return implode(' ', $bits);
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

    private function party(mixed $value, int $rowNumber): ?PoliticalParty
    {
        $name = $this->string($value);

        if ($name === null) {
            $this->warn($rowNumber, 'Sin partido declarado en la fuente: se importa como independiente.');

            return null;
        }

        if (in_array($this->normalize($name), self::INDEPENDENT, true)) {
            $this->totals['independents']++;

            return null;
        }

        $existing = PartyMatcher::match($name, $this->partyCache ??= PoliticalParty::withTrashed()->get()->all());
        if ($existing !== null) {
            if ($existing->trashed() && ! $this->dryRun) {
                $existing->restore();
            }

            return $existing;
        }

        if ($this->dryRun) {
            $this->totals['parties_created']++;
            $this->createdParties[] = $name;

            $party = new PoliticalParty(['name' => $name, 'acronym' => $this->acronym($name)]);
            $this->partyCache[] = $party;

            return $party;
        }

        $party = PoliticalParty::query()->create([
            'name' => $name,
            'acronym' => $this->uniqueAcronym($name),
            'scope' => 'national',
            'is_active' => true,
            'description' => 'Alta automática desde el dataset OpenSanctions gt_congress; pendiente de contraste con el registro del TSE.',
        ]);

        // Se agrega al caché: sin esto, una segunda fila con el mismo partido
        // nuevo volvería a intentar el INSERT y chocaría con el índice único.
        $this->partyCache[] = $party;

        $this->totals['parties_created']++;
        $this->createdParties[] = $name;
        $this->logs->log($rowNumber, 'info', sprintf('Partido creado: %s (%s).', $party->name, $party->acronym));

        return $party;
    }

    /** Siglas por defecto a partir del nombre ("Partido Cabal" → "PC"). */
    private function acronym(string $name): string
    {
        $skip = ['de', 'del', 'la', 'el', 'los', 'las', 'y', 'por', 'con', 'una', 'un', 'para', 'en'];
        $words = preg_split('/\s+/', $this->normalize($name)) ?: [];
        $initials = '';

        foreach ($words as $word) {
            if (! in_array($word, $skip, true) && $word !== '') {
                $initials .= mb_strtoupper(mb_substr($word, 0, 1));
            }
        }

        if ($initials === '') {
            $initials = mb_strtoupper(mb_substr((string) preg_replace('/[^a-z]/', '', $this->normalize($name)), 0, 6));
        }

        return mb_substr($initials, 0, 20);
    }

    private function uniqueAcronym(string $name): string
    {
        $base = $this->acronym($name);
        $acronym = $base;
        $suffix = 2;

        while (PoliticalParty::withTrashed()->where('acronym', $acronym)->exists()) {
            $acronym = mb_substr($base, 0, 17).'-'.$suffix;
            $suffix++;
        }

        return $acronym;
    }

    private function slugFor(string $name): string
    {
        $base = Str::limit(Str::slug($name), 200, '');
        $slug = $base === '' ? 'diputado' : $base;
        $suffix = 2;

        while (Candidate::withTrashed()->where('slug', $slug)->exists()) {
            $slug = $base.'-'.$suffix;
            $suffix++;
        }

        return $slug;
    }

    private function birthDate(mixed $value, int $rowNumber): ?string
    {
        $raw = $this->string($value);
        if ($raw === null) {
            return null;
        }

        // FollowTheMoney publica fechas parciales: 1973, 1973-05, 1973-05-12.
        if (preg_match('/^(\d{4})(?:-(\d{2}))?(?:-(\d{2}))?$/', $raw, $matches) === 1) {
            $year = (int) $matches[1];
            $month = isset($matches[2]) && $matches[2] !== '' ? (int) $matches[2] : 1;
            $day = isset($matches[3]) && $matches[3] !== '' ? (int) $matches[3] : 1;

            if (! checkdate($month, $day, $year)) {
                $this->warn($rowNumber, sprintf('Fecha de nacimiento inválida, se omite: "%s".', $raw));

                return null;
            }

            $date = sprintf('%04d-%02d-%02d', $year, $month, $day);

            if ($year < 1900 || strtotime($date) > time()) {
                $this->warn($rowNumber, sprintf('Fecha de nacimiento no plausible, se omite: "%s".', $raw));

                return null;
            }

            return $date;
        }

        $this->warn($rowNumber, sprintf('Fecha de nacimiento con formato desconocido, se omite: "%s".', $raw));

        return null;
    }

    private function sourceUrl(mixed $value): ?string
    {
        $raw = $this->string($value);
        if ($raw === null) {
            return null;
        }

        if (filter_var($raw, FILTER_VALIDATE_URL) === false) {
            return null;
        }

        return Str::limit($raw, 500, '');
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

    private function string(mixed $value): ?string
    {
        if (! is_string($value) && ! is_numeric($value)) {
            return null;
        }

        $string = trim((string) $value);

        return $string === '' ? null : $string;
    }
}
