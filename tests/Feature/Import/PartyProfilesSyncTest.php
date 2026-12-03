<?php

declare(strict_types=1);

namespace Tests\Feature\Import;

use App\Models\PoliticalParty;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

final class PartyProfilesSyncTest extends TestCase
{
    use RefreshDatabase;

    private string $filePath;

    protected function setUp(): void
    {
        parent::setUp();

        $this->filePath = storage_path('framework/testing/party-profiles-'.uniqid().'.json');
        File::ensureDirectoryExists(dirname($this->filePath));
    }

    protected function tearDown(): void
    {
        File::delete($this->filePath);
        parent::tearDown();
    }

    /** @param list<array<string, mixed>> $entries */
    private function writeProfiles(array $entries): void
    {
        File::put($this->filePath, json_encode(['data' => $entries], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
    }

    public function test_aplica_el_perfil_oficial_a_los_partidos_del_catalogo(): void
    {
        PoliticalParty::factory()->create([
            'name' => 'Unidad Nacional de la Esperanza',
            'acronym' => 'UNE',
        ]);

        $this->writeProfiles([[
            'name' => 'Unidad Nacional de la Esperanza',
            'acronym' => 'UNE',
            'profile' => [
                'party' => 'Unidad Nacional de la Esperanza',
                'tse' => ['register_number' => 'FIN 0004', 'status' => 'Vigente', 'registered_on' => '2001-09-05'],
                'secretary_general' => 'Secretario de Prueba',
                'headquarters' => '12 calle 3-43, zona 1',
                'website' => 'https://une.org.gt',
                'source_url' => 'https://www.tse.org.gt/informes',
                'summary' => 'Partido inscrito ante el TSE desde 2001.',
            ],
        ]]);

        $this->artisan('sync:party-profiles', ['--file' => $this->filePath])
            ->assertExitCode(0);

        $party = PoliticalParty::query()->where('acronym', 'UNE')->firstOrFail();
        $this->assertSame('Vigente', $party->tse_status);
        $this->assertSame('FIN 0004', $party->tse_register_number);
        $this->assertSame('Secretario de Prueba', $party->secretary_general);
        $this->assertSame('12 calle 3-43, zona 1', $party->headquarters);
        $this->assertSame('https://www.tse.org.gt/informes', $party->source_url);
        $this->assertNotNull($party->last_verified_at);
        $this->assertIsArray($party->profile_payload);
        $this->assertStringContainsString('FIN 0004', (string) $party->description);
    }

    public function test_los_partidos_sin_respaldo_oficial_quedan_sin_verificar(): void
    {
        PoliticalParty::factory()->create(['name' => 'Partido Sin Registro', 'acronym' => 'SINREG']);

        $this->writeProfiles([[
            'name' => 'Otro Partido Distinto',
            'acronym' => 'OTRO',
            'profile' => ['tse' => ['status' => 'Vigente']],
        ]]);

        $this->artisan('sync:party-profiles', ['--file' => $this->filePath])
            ->expectsOutputToContain('Sin verificación oficial')
            ->assertExitCode(0);

        $party = PoliticalParty::query()->where('acronym', 'SINREG')->firstOrFail();
        $this->assertNull($party->tse_status);
        $this->assertNull($party->last_verified_at);
    }

    public function test_los_partidos_solo_oficiales_se_reportan_sin_darse_de_alta(): void
    {
        // El catálogo debe tener al menos un partido para que la sincronización
        // llegue a leer el archivo (si está vacía se sale antes de consultar).
        PoliticalParty::factory()->create(['name' => 'Partido Del Catálogo', 'acronym' => 'CAT']);

        $this->writeProfiles([[
            'name' => 'Partido Fantasma del Futuro',
            'acronym' => 'PF',
            'profile' => ['tse' => ['register_number' => 'FIN 0999', 'status' => 'En trámite']],
        ]]);

        $this->artisan('sync:party-profiles', ['--file' => $this->filePath])
            ->expectsOutputToContain('Partido Fantasma del Futuro')
            ->assertExitCode(0);

        $this->assertSame(1, PoliticalParty::query()->count(), 'La sincronización no da de alta partidos: sólo valida');
        $this->assertNull(PoliticalParty::query()->where('acronym', 'PF')->first()?->tse_status);
    }

    public function test_dry_run_no_escribe_en_la_base_de_datos(): void
    {
        PoliticalParty::factory()->create(['name' => 'Movimiento Semilla', 'acronym' => 'SEMILLA']);

        $this->writeProfiles([[
            'name' => 'Movimiento Semilla',
            'acronym' => 'SEMILLA',
            'profile' => ['tse' => ['register_number' => 'FIN 0032', 'status' => 'Vigente']],
        ]]);

        $this->artisan('sync:party-profiles', ['--file' => $this->filePath, '--dry-run' => true])
            ->assertExitCode(0);

        $party = PoliticalParty::query()->where('acronym', 'SEMILLA')->firstOrFail();
        $this->assertNull($party->tse_status);
        $this->assertNull($party->last_verified_at);
    }

    public function test_deactivate_cancelled_da_de_baja_a_lo_que_la_fuente_cancela(): void
    {
        PoliticalParty::factory()->create(['name' => 'Partido Cancelado', 'acronym' => 'CANCEL']);

        $this->writeProfiles([[
            'name' => 'Partido Cancelado',
            'acronym' => 'CANCEL',
            'profile' => ['tse' => ['register_number' => 'FIN 0100', 'status' => 'Cancelado por el TSE']],
        ]]);

        $this->artisan('sync:party-profiles', ['--file' => $this->filePath, '--deactivate-cancelled' => true])
            ->assertExitCode(0);

        $party = PoliticalParty::query()->where('acronym', 'CANCEL')->firstOrFail();
        $this->assertFalse($party->is_active);
        $this->assertSame('Cancelado por el TSE', $party->tse_status);
    }

    public function test_un_archivo_invalido_devuelve_codigo_de_error(): void
    {
        PoliticalParty::factory()->create(['name' => 'Partido Del Catálogo', 'acronym' => 'CAT']);
        File::put($this->filePath, '{esto no es json');

        $this->artisan('sync:party-profiles', ['--file' => $this->filePath])->assertExitCode(1);
    }

    public function test_el_archivo_inexistente_devuelve_codigo_de_error(): void
    {
        PoliticalParty::factory()->create(['name' => 'Partido Del Catálogo', 'acronym' => 'CAT']);

        $this->artisan('sync:party-profiles', ['--file' => 'no-existe.json'])->assertExitCode(1);
    }

    public function test_el_filtro_party_acota_la_sincronizacion(): void
    {
        PoliticalParty::factory()->create(['name' => 'Unidad Nacional de la Esperanza', 'acronym' => 'UNE']);
        PoliticalParty::factory()->create(['name' => 'Todos', 'acronym' => 'TODOS']);

        $this->writeProfiles([
            [
                'name' => 'Unidad Nacional de la Esperanza',
                'acronym' => 'UNE',
                'profile' => ['tse' => ['register_number' => 'FIN 0004', 'status' => 'Vigente']],
            ],
            [
                'name' => 'Todos',
                'acronym' => 'TODOS',
                'profile' => ['tse' => ['register_number' => 'FIN 0049', 'status' => 'Vigente']],
            ],
        ]);

        $this->artisan('sync:party-profiles', ['--file' => $this->filePath, '--party' => 'UNE'])
            ->assertExitCode(0);

        $this->assertSame('FIN 0004', PoliticalParty::query()->where('acronym', 'UNE')->firstOrFail()->tse_register_number);
        $this->assertNull(PoliticalParty::query()->where('acronym', 'TODOS')->firstOrFail()->tse_status);
    }
}
