<?php

declare(strict_types=1);

namespace Tests\Feature\Import;

use App\Enums\CandidateOffice;
use App\Enums\CandidateStatus;
use App\Models\Candidate;
use App\Models\CandidateProfile;
use App\Models\ImportBatch;
use App\Models\ImportLog;
use App\Models\PoliticalParty;
use Database\Seeders\DepartmentSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

final class DiputadosGtImportTest extends TestCase
{
    use RefreshDatabase;

    private string $jsonPath;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DepartmentSeeder::class);

        $this->jsonPath = storage_path('framework/testing/diputados-'.uniqid().'.json');
        File::ensureDirectoryExists(dirname($this->jsonPath));
    }

    protected function tearDown(): void
    {
        File::delete($this->jsonPath);
        parent::tearDown();
    }

    /**
     * Escribe un `targets.nested.json` (FollowTheMoney anidado) con las
     * entidades indicadas.
     *
     * @param  list<array<string, mixed>>  $entities
     */
    private function writeNestedJson(array $entities): void
    {
        $lines = array_map(
            static fn (array $entity): string => json_encode($entity, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            $entities,
        );

        File::put($this->jsonPath, implode("\n", $lines)."\n");
    }

    /** @return array<string, mixed> */
    private function entity(string $id, string $name, array $properties = []): array
    {
        return [
            'id' => $id,
            'schema' => 'Person',
            'caption' => $name,
            'properties' => array_merge(['name' => [$name]], $properties),
            'datasets' => ['gt_congress'],
        ];
    }

    public function test_importa_diputados_en_funciones_con_trazabilidad_legal(): void
    {
        $this->writeNestedJson([
            $this->entity('GT-CON-1', 'Diputada de Prueba Uno', [
                'birthDate' => ['1980-05-12'],
                'political' => ['Movimiento Semilla'],
                'sourceUrl' => ['https://congreso.gob.gt/cv/diputada-uno'],
            ]),
            $this->entity('GT-CON-2', 'Diputado de Prueba Dos', [
                'birthDate' => ['1975'],
                'political' => ['Partido Inexistente del Norte'],
            ]),
            $this->entity('GT-CON-3', 'Diputada Independiente Tres', [
                'political' => ['Independiente'],
            ]),
        ]);

        $this->artisan('import:diputados-gt', ['--file' => $this->jsonPath])
            ->assertExitCode(0);

        $one = Candidate::query()->where('full_name', 'Diputada de Prueba Uno')->firstOrFail();
        $this->assertSame(CandidateOffice::DiputadoListaNacional, $one->office, 'Sin distrito en el dataset se usa lista nacional');
        $this->assertSame('2024-2028', $one->electoral_period);
        $this->assertSame(CandidateStatus::Elected, $one->status);

        $profile = $one->profile()->firstOrFail();
        $this->assertTrue($profile->is_active, 'Los diputados en funciones se marcan activos');
        $this->assertTrue($profile->is_published);
        $this->assertTrue($profile->consent_given);
        $this->assertSame('https://congreso.gob.gt/cv/diputada-uno', $profile->source_url, 'Se guarda la URL exacta de la fuente');
        $this->assertSame('1980-05-12', $profile->birth_date?->toDateString());
        $this->assertNotNull($profile->last_verified_at);
        $this->assertStringContainsString('gt_congress', (string) $profile->verification_notes);

        // El partido inexistente se da de alta; el independiente queda en NULL.
        $created = PoliticalParty::query()->where('name', 'Partido Inexistente del Norte')->firstOrFail();
        $this->assertTrue($created->is_active);

        $independent = Candidate::query()->where('full_name', 'Diputada Independiente Tres')->firstOrFail();
        $this->assertNull($independent->political_party_id);
        $this->assertSame('https://www.opensanctions.org/datasets/gt_congress/', $independent->profile()->firstOrFail()->source_url);

        $batch = ImportBatch::query()->latest('id')->firstOrFail();
        $this->assertSame('import:diputados-gt', $batch->command);
        $this->assertSame(3, $batch->totals['candidates_created']);
        $this->assertSame(3, $batch->totals['profiles_created']);
        $this->assertSame(2, $batch->totals['parties_created']);
        $this->assertSame(1, $batch->totals['independents']);
        $this->assertSame(0, $batch->totals['errors']);
    }

    public function test_es_idempotente_y_no_duplica_diputaciones(): void
    {
        $this->writeNestedJson([
            $this->entity('GT-CON-1', 'Diputado Reiterado', ['political' => ['Todos']]),
        ]);

        $this->artisan('import:diputados-gt', ['--file' => $this->jsonPath])->run();
        $this->artisan('import:diputados-gt', ['--file' => $this->jsonPath])->run();

        $this->assertSame(1, Candidate::query()->where('full_name', 'Diputado Reiterado')->count());
        $this->assertSame(1, CandidateProfile::query()->count());

        $batch = ImportBatch::query()->latest('id')->firstOrFail();
        $this->assertSame(1, $batch->totals['candidates_updated']);
        $this->assertSame(0, $batch->totals['candidates_created']);
    }

    public function test_una_entidad_sin_nombre_no_rompe_la_importacion(): void
    {
        $this->writeNestedJson([
            $this->entity('GT-CON-BAD', '', ['birthDate' => ['1980-01-01']]),
            $this->entity('GT-CON-OK', 'Diputado Válido', ['political' => ['Todos']]),
        ]);

        $this->artisan('import:diputados-gt', ['--file' => $this->jsonPath])->assertExitCode(0);

        $this->assertTrue(Candidate::query()->where('full_name', 'Diputado Válido')->exists());
        $this->assertSame(1, Candidate::query()->count());

        $error = ImportLog::query()->where('level', 'error')->firstOrFail();
        $this->assertStringContainsString('nombre', mb_strtolower($error->message));
    }

    public function test_acepta_el_formato_csv_simplicado(): void
    {
        $csvPath = storage_path('framework/testing/diputados-'.uniqid().'.csv');
        File::put($csvPath, implode("\n", [
            'id,schema,name,birth_date,party,district,addresses,sourceurl,dataset',
            'GT-CON-1,Person,Diputado CSV,1980-05-12,Todos,,,https://congreso.gob.gt/cv/csv,gt_congress',
        ])."\n");

        try {
            $this->artisan('import:diputados-gt', ['--file' => $csvPath])->assertExitCode(0);

            $candidate = Candidate::query()->where('full_name', 'Diputado CSV')->firstOrFail();
            $profile = $candidate->profile()->firstOrFail();

            $this->assertSame('Todos', $candidate->party?->name);
            $this->assertSame('1980-05-12', $profile->birth_date?->toDateString());
            $this->assertSame('https://congreso.gob.gt/cv/csv', $profile->source_url);
        } finally {
            File::delete($csvPath);
        }
    }

    public function test_dry_run_no_escribe_en_la_base_de_datos(): void
    {
        $this->writeNestedJson([
            $this->entity('GT-CON-1', 'Diputado Simulado', ['political' => ['Todos']]),
        ]);

        $this->artisan('import:diputados-gt', ['--file' => $this->jsonPath, '--dry-run' => true])
            ->assertExitCode(0);

        $this->assertSame(0, Candidate::query()->count());
        $this->assertSame(0, CandidateProfile::query()->count());
        $this->assertSame(0, ImportBatch::query()->count());
    }

    public function test_el_limite_acota_las_entidades_importadas(): void
    {
        $this->writeNestedJson([
            $this->entity('GT-CON-1', 'Diputado Límite Uno', ['political' => ['Todos']]),
            $this->entity('GT-CON-2', 'Diputado Límite Dos', ['political' => ['Todos']]),
            $this->entity('GT-CON-3', 'Diputado Límite Tres', ['political' => ['Todos']]),
        ]);

        $this->artisan('import:diputados-gt', ['--file' => $this->jsonPath, '--limit' => 2])
            ->assertExitCode(0);

        $this->assertSame(2, Candidate::query()->count());
    }

    public function test_un_periodo_invalido_devuelve_codigo_de_error(): void
    {
        $this->writeNestedJson([$this->entity('GT-CON-1', 'Diputado Periodo', [])]);

        $this->artisan('import:diputados-gt', ['--file' => $this->jsonPath, '--period' => '2024-2029'])
            ->assertExitCode(1);

        $this->assertSame(0, Candidate::query()->count());
    }

    public function test_el_archivo_inexistente_devuelve_codigo_de_error(): void
    {
        $this->artisan('import:diputados-gt', ['--file' => 'no-existe.json'])->assertExitCode(1);
    }
}
