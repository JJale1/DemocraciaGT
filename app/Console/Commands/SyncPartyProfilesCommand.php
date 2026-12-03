<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\PoliticalParty;
use App\Services\PartyProfile\DatosMcpClient;
use App\Services\PartyProfile\PartyProfileNormalizer;
use App\Support\PartyMatcher;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Storage;
use JsonException;
use RuntimeException;
use Throwable;

/**
 * Enriquece `political_parties` con el perfil oficial del partido en el registro
 * del TSE, usando la herramienta `party_profile` del servidor MCP de datosmcp:
 * registro y estado en el TSE, secretaría general, sede, afiliados a lo largo del
 * tiempo, diputados en el Congreso y candidatos registrados desde enero de 2027.
 *
 * Sirve además de validación cruzada: los partidos que no aparezcan en la fuente
 * oficial quedan listados como "sin verificación oficial" y los que la fuente
 * trae pero no están en el catálogo se reportan para darlos de alta.
 *
 * Dos formas de ejecutarlo:
 *
 *   ./scripts/artisan sync:party-profiles                      # en vivo (DATOSMCP_API_KEY)
 *   ./scripts/artisan sync:party-profiles --file=perfiles.json # sin red (JSON exportado)
 *
 * Formato de `--file`: `[{ "name": "…", "acronym": "…", "profile": { … } }]`
 * (también se acepta `{"data": [...]}` o `{"parties": [...]}`, y perfiles sueltos
 * que lleven `name`/`acronym` en su propio objeto).
 */
final class SyncPartyProfilesCommand extends Command
{
    protected $signature = 'sync:party-profiles
        {--file= : Archivo JSON con los perfiles (modo sin red / datos de muestra)}
        {--party= : Sólo este partido (nombre, sigla o id)}
        {--limit= : Máximo de partidos a consultar en vivo (cada llamada tiene costo)}
        {--server= : Servidor MCP (por defecto config("services.datosmcp.url"))}
        {--tool= : Herramienta MCP (por defecto config("services.datosmcp.tool"))}
        {--deactivate-cancelled : Baja el partido (is_active=false) si la fuente lo da por cancelado}
        {--dry-run : Consulta y muestra los cambios sin escribir en la base de datos}
        {--report : Guarda un JSON con el resumen en storage/app/imports}';

    protected $description = 'Sincroniza political_parties con el perfil oficial del TSE vía la herramienta party_profile (MCP datosmcp)';

    /** @var list<string> */
    private array $errors = [];

    /** @var list<string> */
    private array $unverified = [];

    /** @var list<string> */
    private array $officialOnly = [];

    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $parties = $this->parties();

        if ($parties->isEmpty()) {
            $this->components->warn('No hay partidos que sincronizar con los filtros indicados.');

            return self::SUCCESS;
        }

        $file = $this->option('file');
        $file = is_string($file) && $file !== '' ? $file : null;

        $client = null;
        $entries = null;

        if ($file !== null) {
            try {
                $entries = $this->loadEntries($file);
            } catch (RuntimeException $exception) {
                $this->components->error($exception->getMessage());

                return self::FAILURE;
            }

            $this->components->info(sprintf(
                '%s %s (%d perfiles en el archivo)',
                $dryRun ? 'Sincronizando en modo DRY-RUN desde' : 'Sincronizando desde',
                $file,
                count($entries),
            ));
        } else {
            $server = (string) ($this->option('server') ?: config('services.datosmcp.url'));
            $tool = (string) ($this->option('tool') ?: config('services.datosmcp.tool'));

            $client = new DatosMcpClient(
                serverUrl: $server,
                apiKey: $this->apiKey(),
                timeout: 30,
            );

            $this->components->info(sprintf('Sincronizando con %s (herramienta %s)', $server, $tool));
        }

        $normalizer = new PartyProfileNormalizer;
        $totals = ['consulted' => 0, 'updated' => 0, 'simulated' => 0, 'unverified' => 0, 'errors' => 0, 'cancelled' => 0];
        $updated = [];

        foreach ($parties as $party) {
            $totals['consulted']++;

            try {
                if ($file !== null) {
                    $entry = $this->findEntry($entries, $party);

                    if ($entry === null) {
                        $totals['unverified']++;
                        $this->unverified[] = sprintf('%s (%s)', $party->name, $party->acronym);

                        continue;
                    }

                    $payload = $entry['profile'];
                } else {
                    /** @var DatosMcpClient $client */
                    $payload = $client->call($tool, $client->argumentsFor($tool, [
                        'name' => $party->name,
                        'acronym' => $party->acronym,
                    ]));
                }
            } catch (Throwable $exception) {
                $totals['errors']++;
                $this->errors[] = sprintf('%s: %s', $party->name, $exception->getMessage());

                continue;
            }

            $attributes = $normalizer->attributes($payload);

            if (! $attributes['is_active']) {
                $totals['cancelled']++;
            }

            if ($dryRun) {
                $totals['simulated']++;
                $updated[] = $this->summaryLine($party, $attributes, true);

                continue;
            }

            $foundedOn = $party->founded_on;
            if (($attributes['founded_on'] ?? null) !== null) {
                $foundedOn = $this->date((string) $attributes['founded_on']) ?? $party->founded_on;
            }

            $party->forceFill([
                'tse_status' => $attributes['tse_status'],
                'tse_register_number' => $attributes['tse_register_number'],
                'secretary_general' => $attributes['secretary_general'],
                'headquarters' => $attributes['headquarters'],
                'website' => $attributes['website'] ?? $party->website,
                'source_url' => $attributes['source_url'],
                'description' => $attributes['description'] ?? $party->description,
                'founded_on' => $foundedOn,
                'is_active' => $this->option('deactivate-cancelled') && ! $attributes['is_active']
                    ? false
                    : $party->is_active,
                'profile_payload' => is_array($payload) ? $payload : ['raw' => $payload],
                'last_verified_at' => now(),
            ])->save();

            $totals['updated']++;
            $updated[] = $this->summaryLine($party, $attributes, false);
        }

        // Partidos que la fuente trae y nosotros no: candidatos a dar de alta.
        if ($file !== null) {
            foreach ($entries as $entry) {
                if ($entry['name'] === null) {
                    continue;
                }

                if (PartyMatcher::match($entry['name'], $parties) === null) {
                    $this->officialOnly[] = $entry['name'].($entry['acronym'] !== null ? ' ('.$entry['acronym'].')' : '');
                }
            }
        }

        $this->renderSummary($totals, $updated, $dryRun);

        if ($this->option('report')) {
            $this->writeReport($totals, $dryRun);
        }

        // Se sigue adelante con el resto aunque falle un partido: el resumen
        // termina en error sólo si no se pudo consultar ninguno.
        if ($totals['consulted'] > 0 && $totals['errors'] === $totals['consulted']) {
            return self::FAILURE;
        }

        return self::SUCCESS;
    }

    /** @return Collection<int, PoliticalParty> */
    private function parties(): Collection
    {
        $query = PoliticalParty::query()->orderBy('name');

        $filter = $this->option('party');
        if (is_string($filter) && $filter !== '') {
            $query->where(function ($nested) use ($filter): void {
                $nested->where('name', 'ilike', '%'.$filter.'%')
                    ->orWhere('acronym', 'ilike', '%'.$filter.'%');

                if (ctype_digit($filter)) {
                    $nested->orWhereKey((int) $filter);
                }
            });
        }

        $limit = (int) $this->option('limit');
        if ($limit > 0) {
            $query->limit($limit);
        }

        return $query->get();
    }

    private function apiKey(): ?string
    {
        $key = config('services.datosmcp.key');

        if (! is_string($key) || $key === '') {
            // Se puede inyectar sin tocar .env (CI, ejecución puntual).
            $key = getenv('DATOSMCP_API_KEY');
        }

        return is_string($key) && $key !== '' ? $key : null;
    }

    /**
     * @return list<array{name: ?string, acronym: ?string, profile: array<string, mixed>|string}>
     */
    private function loadEntries(string $file): array
    {
        $path = str_starts_with($file, '/') ? $file : base_path($file);

        if (! is_file($path) || ! is_readable($path)) {
            throw new RuntimeException("No se puede leer el archivo: {$path}");
        }

        $raw = file_get_contents($path);
        if ($raw === false) {
            throw new RuntimeException("No se pudo leer el archivo: {$path}");
        }

        try {
            $decoded = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new RuntimeException('El JSON no es válido: '.$exception->getMessage(), 0, $exception);
        }

        foreach (['data', 'parties', 'profiles'] as $wrapper) {
            if (isset($decoded[$wrapper]) && is_array($decoded[$wrapper])) {
                $decoded = $decoded[$wrapper];

                break;
            }
        }

        if (! is_array($decoded)) {
            throw new RuntimeException('El JSON debe ser una lista de perfiles o {"data": [...]}.');
        }

        $entries = [];

        foreach ($decoded as $item) {
            if (! is_array($item)) {
                continue;
            }

            $profile = isset($item['profile']) && is_array($item['profile']) ? $item['profile'] : $item;

            $entries[] = [
                'name' => $this->text($item['name'] ?? $item['partido'] ?? $profile['name'] ?? $profile['partido'] ?? null),
                'acronym' => $this->text($item['acronym'] ?? $item['siglas'] ?? $profile['acronym'] ?? $profile['siglas'] ?? null),
                'profile' => $profile,
            ];
        }

        if ($entries === []) {
            throw new RuntimeException('El archivo no contiene ningún perfil reconocible.');
        }

        return $entries;
    }

    /**
     * @param  list<array{name: ?string, acronym: ?string, profile: array<string, mixed>|string}>  $entries
     * @return array{name: ?string, acronym: ?string, profile: array<string, mixed>|string}|null
     */
    private function findEntry(array $entries, PoliticalParty $party): ?array
    {
        $name = PartyMatcher::normalize($party->name);
        $acronym = PartyMatcher::normalize($party->acronym);

        foreach ($entries as $entry) {
            foreach ([$entry['name'], $entry['acronym']] as $candidate) {
                if ($candidate === null) {
                    continue;
                }

                $normalized = PartyMatcher::normalize($candidate);
                if ($normalized === $name || $normalized === $acronym) {
                    return $entry;
                }
            }
        }

        $tokens = PartyMatcher::tokens($name);

        foreach ($entries as $entry) {
            foreach ([$entry['name'], $entry['acronym']] as $candidate) {
                if ($candidate === null) {
                    continue;
                }

                $other = PartyMatcher::tokens(PartyMatcher::normalize($candidate));
                if (PartyMatcher::isSubset($tokens, $other) || PartyMatcher::isSubset($other, $tokens)) {
                    return $entry;
                }
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function summaryLine(PoliticalParty $party, array $attributes, bool $dryRun): string
    {
        $bits = [];

        if (($attributes['tse_status'] ?? null) !== null) {
            $bits[] = 'estado '.$attributes['tse_status'];
        }
        if (($attributes['tse_register_number'] ?? null) !== null) {
            $bits[] = 'registro '.$attributes['tse_register_number'];
        }
        if (($attributes['secretary_general'] ?? null) !== null) {
            $bits[] = 'secretaría '.$attributes['secretary_general'];
        }

        return sprintf(
            '%s (%s)%s: %s',
            $party->name,
            $party->acronym,
            $dryRun ? ' [dry-run]' : '',
            $bits === [] ? 'sin campos oficiales' : implode(' · ', $bits),
        );
    }

    /** @param array<string, int> $totals */
    private function renderSummary(array $totals, array $updated, bool $dryRun): void
    {
        $this->newLine();
        $this->table(
            ['Métrica', 'Valor'],
            [
                ['Partidos consultados', $totals['consulted']],
                ['Perfiles aplicados', $totals['updated']],
                ['Simulados (dry-run)', $totals['simulated']],
                ['Sin verificación oficial', $totals['unverified']],
                ['Cancelados por la fuente', $totals['cancelled']],
                ['Errores de consulta', $totals['errors']],
            ],
        );

        if ($updated !== []) {
            $this->newLine();
            $this->components->info('Cambios:'.($dryRun ? ' (dry-run, no se escribieron)' : ''));
            foreach ($updated as $line) {
                $this->line('  · '.$line);
            }
        }

        if ($this->unverified !== []) {
            $this->newLine();
            $this->components->warn('Partidos sin verificación oficial en la fuente (revísalos contra el TSE):');
            foreach ($this->unverified as $line) {
                $this->line('  · '.$line);
            }
        }

        if ($this->officialOnly !== []) {
            $this->newLine();
            $this->components->warn('Partidos que la fuente registra y no están en nuestro catálogo:');
            foreach ($this->officialOnly as $line) {
                $this->line('  · '.$line);
            }
        }

        if ($this->errors !== []) {
            $this->newLine();
            $this->components->error('Errores (se continuó con el resto de partidos):');
            foreach ($this->errors as $line) {
                $this->line('  · '.$line);
            }
        }

        if ($totals['errors'] === 0 && $totals['unverified'] === 0) {
            $this->components->info('Sincronización completada: todos los partidos tienen respaldo oficial.');
        } elseif ($totals['errors'] === 0) {
            $this->components->info('Sincronización completada con partidos sin respaldo oficial (ver lista).');
        } else {
            $this->components->warn(sprintf(
                'Sincronización completada con %d errores (los demás partidos sí se actualizaron).',
                $totals['errors'],
            ));
        }
    }

    /** @param array<string, int> $totals */
    private function writeReport(array $totals, bool $dryRun): void
    {
        $payload = [
            'tool' => (string) ($this->option('tool') ?: config('services.datosmcp.tool')),
            'dry_run' => $dryRun,
            'synced_at' => now()->toIso8601String(),
            'totals' => $totals,
            'unverified' => $this->unverified,
            'official_only' => $this->officialOnly,
            'errors' => $this->errors,
        ];

        $name = 'imports/party-profiles-'.now()->format('Ymd-His').'.json';
        Storage::disk('local')->put($name, json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

        $this->line('Reporte: storage/app/'.$name);
    }

    private function text(mixed $value): ?string
    {
        if (! is_string($value) && ! is_numeric($value)) {
            return null;
        }

        $string = trim((string) $value);

        return $string === '' ? null : $string;
    }

    private function date(string $value): ?string
    {
        if (preg_match('/^(\d{4})(?:-(\d{2}))?(?:-(\d{2}))?$/', $value, $matches) !== 1) {
            return null;
        }

        $year = (int) $matches[1];
        $month = isset($matches[2]) && $matches[2] !== '' ? (int) $matches[2] : 1;
        $day = isset($matches[3]) && $matches[3] !== '' ? (int) $matches[3] : 1;

        if (! checkdate($month, $day, $year) || $year < 1900) {
            return null;
        }

        return sprintf('%04d-%02d-%02d', $year, $month, $day);
    }
}
