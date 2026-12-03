<?php

declare(strict_types=1);

namespace Tests\Feature\Import;

use App\Enums\CandidateOffice;
use App\Models\Candidate;
use App\Models\CandidateProfile;
use App\Models\Department;
use App\Models\ImportBatch;
use App\Models\ImportLog;
use App\Models\Municipality;
use App\Models\PoliticalParty;
use Database\Seeders\DepartmentSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

final class GobernantesImportTest extends TestCase
{
    use RefreshDatabase;

    private string $csvPath;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DepartmentSeeder::class);

        $this->csvPath = storage_path('framework/testing/import-'.uniqid().'.csv');
        File::ensureDirectoryExists(dirname($this->csvPath));
    }

    protected function tearDown(): void
    {
        File::delete($this->csvPath);
        parent::tearDown();
    }

    /** @param list<array<string, string>> $rows */
    private function writeCsv(array $rows, array $headers = ['nombre', 'cargo', 'partido', 'siglas', 'departamento', 'municipio', 'periodo', 'biografia', 'url_fuente']): void
    {
        $handle = fopen($this->csvPath, 'wb');
        fputcsv($handle, $headers);
        foreach ($rows as $row) {
            fputcsv($handle, array_map(static fn (string $h): string => (string) ($row[$h] ?? ''), $headers));
        }
        fclose($handle);
    }

    public function test_importa_candidaturas_y_perfiles_con_trazabilidad_legal(): void
    {
        $this->writeCsv([
            [
                'nombre' => 'Candidatura de Prueba Uno',
                'cargo' => 'Presidente',
                'partido' => 'Partido Nuevo',
                'siglas' => 'PN',
                'periodo' => '2027-2031',
                'biografia' => 'Biografía importada desde una fuente abierta.',
                'url_fuente' => 'https://gobernantes.info/gt/perfil/1',
            ],
            [
                'nombre' => 'Candidatura de Prueba Dos',
                'cargo' => 'Alcalde',
                'partido' => 'Partido Nuevo',
                'siglas' => 'PN',
                'departamento' => 'Guatemala',
                'municipio' => 'Mixco',
                'periodo' => '2027-2031',
                'biografia' => 'Segunda biografía.',
                'url_fuente' => 'https://gobernantes.info/gt/perfil/2',
            ],
        ]);

        $this->artisan('import:gobernantes', ['file' => $this->csvPath])
            ->assertExitCode(0);

        // Partido creado por upsert (no existía).
        $party = PoliticalParty::query()->where('acronym', 'PN')->firstOrFail();

        $president = Candidate::query()->where('full_name', 'Candidatura de Prueba Uno')->firstOrFail();
        $this->assertSame(CandidateOffice::Presidente, $president->office);
        $this->assertSame('2027-2031', $president->electoral_period);
        $this->assertNull($president->department_id, 'Un cargo nacional no lleva departamento');

        $mayor = Candidate::query()->where('full_name', 'Candidatura de Prueba Dos')->firstOrFail();
        $this->assertSame($party->id, $mayor->political_party_id);
        $this->assertSame('Mixco', $mayor->municipality?->name);
        $this->assertSame('Guatemala', $mayor->department?->name);

        $profile = $president->profile()->firstOrFail();
        $this->assertTrue($profile->is_published);
        $this->assertTrue($profile->consent_given);
        $this->assertSame('https://gobernantes.info/gt/perfil/1', $profile->source_url);
        $this->assertSame('Gobernantes.info', $profile->source_name);
        $this->assertNotNull($profile->last_verified_at);
        $this->assertSame('Biografía importada desde una fuente abierta.', $profile->biography);

        $batch = ImportBatch::query()->latest('id')->firstOrFail();
        $this->assertSame(2, $batch->totals['candidates_created']);
        $this->assertSame(2, $batch->totals['profiles_created']);
        $this->assertSame(1, $batch->totals['parties_created']);
        $this->assertSame(0, $batch->totals['errors']);
    }

    public function test_es_idempotente_y_actualiza_lo_existente(): void
    {
        $row = [
            'nombre' => 'Candidatura Reiterada',
            'cargo' => 'Diputado distrital',
            'partido' => 'Movimiento Semilla',
            'siglas' => 'SEMILLA',
            'departamento' => 'Quetzaltenango',
            'periodo' => '2027-2031',
            'biografia' => 'Versión 1 de la biografía.',
            'url_fuente' => 'https://gobernantes.info/gt/perfil/9',
        ];

        $this->writeCsv([$row]);
        $this->artisan('import:gobernantes', ['file' => $this->csvPath])->run();

        $row['biografia'] = 'Versión 2 de la biografía.';
        $this->writeCsv([$row]);
        $this->artisan('import:gobernantes', ['file' => $this->csvPath])->run();

        $this->assertSame(1, Candidate::query()->where('full_name', 'Candidatura Reiterada')->count());
        $this->assertSame(1, CandidateProfile::query()->count());
        $this->assertSame(
            'Versión 2 de la biografía.',
            CandidateProfile::query()->firstOrFail()->biography,
        );
    }

    public function test_una_fila_con_departamento_inexistente_no_rompe_la_importacion(): void
    {
        $this->writeCsv([
            [
                'nombre' => 'Fila Rota',
                'cargo' => 'Alcalde',
                'partido' => 'Movimiento Semilla',
                'siglas' => 'SEMILLA',
                'departamento' => 'Narnia',
                'municipio' => 'Lámpara',
                'periodo' => '2027-2031',
                'biografia' => 'No debería importarse.',
                'url_fuente' => 'https://gobernantes.info/gt/perfil/x',
            ],
            [
                'nombre' => 'Fila Buena',
                'cargo' => 'Presidente',
                'partido' => 'Movimiento Semilla',
                'siglas' => 'SEMILLA',
                'periodo' => '2027-2031',
                'biografia' => 'Sí debería importarse.',
                'url_fuente' => 'https://gobernantes.info/gt/perfil/y',
            ],
        ]);

        $this->artisan('import:gobernantes', ['file' => $this->csvPath])->assertExitCode(0);

        $this->assertFalse(Candidate::query()->where('full_name', 'Fila Rota')->exists());
        $this->assertTrue(Candidate::query()->where('full_name', 'Fila Buena')->exists());

        $error = ImportLog::query()->where('level', 'error')->firstOrFail();
        // La fila 1 del archivo es la cabecera; la primera candidatura es la 2.
        $this->assertSame(2, $error->row_number);
        $this->assertStringContainsString('departamento', mb_strtolower($error->message));
    }

    public function test_un_cargo_desconocido_se_registra_como_error(): void
    {
        $this->writeCsv([[
            'nombre' => 'Cargo Raro',
            'cargo' => 'Embajador plenipotenciario',
            'partido' => 'Movimiento Semilla',
            'siglas' => 'SEMILLA',
            'periodo' => '2027-2031',
            'biografia' => 'x',
            'url_fuente' => 'https://gobernantes.info/gt/perfil/z',
        ]]);

        $this->artisan('import:gobernantes', ['file' => $this->csvPath])->run();

        $this->assertSame(0, Candidate::query()->count());
        $this->assertStringContainsString(
            'Cargo no reconocido',
            ImportLog::query()->where('level', 'error')->value('message'),
        );
    }

    public function test_acepta_json_con_la_misma_estructura(): void
    {
        $path = storage_path('framework/testing/import-'.uniqid().'.json');
        File::put($path, json_encode([
            'data' => [[
                'nombre' => 'Candidatura JSON',
                'cargo' => 'Diputado lista nacional',
                'partido' => 'Visión con Valores',
                'siglas' => 'VAMOS',
                'biografia' => 'Perfil en JSON.',
                'url_fuente' => 'https://gobernantes.info/gt/perfil/json',
            ]],
        ], JSON_THROW_ON_ERROR));

        $this->artisan('import:gobernantes', ['file' => $path])->assertExitCode(0);

        $candidate = Candidate::query()->where('full_name', 'Candidatura JSON')->firstOrFail();
        $this->assertSame(CandidateOffice::DiputadoListaNacional, $candidate->office);
        $this->assertSame('https://gobernantes.info/gt/perfil/json', $candidate->profile->source_url);

        File::delete($path);
    }

    public function test_dry_run_no_escribe_en_la_base_de_datos(): void
    {
        $this->writeCsv([[
            'nombre' => 'Simulación',
            'cargo' => 'Presidente',
            'partido' => 'Movimiento Semilla',
            'siglas' => 'SEMILLA',
            'periodo' => '2027-2031',
            'biografia' => 'No debe persistirse.',
            'url_fuente' => 'https://gobernantes.info/gt/perfil/dry',
        ]]);

        $this->artisan('import:gobernantes', ['file' => $this->csvPath, '--dry-run' => true])
            ->assertExitCode(0);

        $this->assertSame(0, Candidate::query()->count());
        $this->assertSame(0, ImportBatch::query()->count());
    }

    public function test_crea_el_municipio_si_no_existe_pero_el_departamento_debe_existir(): void
    {
        $this->writeCsv([[
            'nombre' => 'Alcaldía Nueva',
            'cargo' => 'Alcalde',
            'partido' => 'Todos',
            'siglas' => 'TODOS',
            'departamento' => 'GT-PE',
            'municipio' => 'San Benito',
            'periodo' => '2027-2031',
            'biografia' => 'Municipio creado por la importación.',
            'url_fuente' => 'https://gobernantes.info/gt/perfil/m',
        ]]);

        $this->artisan('import:gobernantes', ['file' => $this->csvPath])->run();

        $municipality = Municipality::query()->where('name', 'San Benito')->firstOrFail();
        $this->assertSame(Department::query()->where('iso_code', 'GT-PE')->value('id'), $municipality->department_id);
    }

    public function test_el_archivo_inexistente_devuelve_codigo_de_error(): void
    {
        $this->artisan('import:gobernantes', ['file' => 'no-existe.csv'])->assertExitCode(1);
    }
}
