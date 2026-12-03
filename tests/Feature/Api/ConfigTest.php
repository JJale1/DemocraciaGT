<?php

declare(strict_types=1);

namespace Tests\Feature\Api;

use Database\Seeders\ElectoralConfigSeeder;

class ConfigTest extends ApiTestCase
{
    public function test_expone_el_proceso_electoral_y_la_veda(): void
    {
        $this->seed(ElectoralConfigSeeder::class);

        $this->getJson('/api/v1/config')
            ->assertOk()
            ->assertJsonPath('data.electoral_period', '2028-2032')
            ->assertJsonPath('data.election_date', '2027-06-27')
            ->assertJsonPath('data.runoff_enabled', true)
            ->assertJsonPath('data.runoff_date', '2027-08-22')
            ->assertJsonPath('data.veda.active', false)
            ->assertJsonPath(
                'data.veda.message',
                'Por veda electoral, el índice de popularidad no está disponible hasta después de las elecciones.',
            )
            ->assertJsonPath(
                'data.veda.legal_reference',
                'Art. 223 Ley Electoral y de Partidos Políticos',
            )
            ->assertJsonStructure([
                'data' => [
                    'electoral_period',
                    'election_date',
                    'runoff_enabled',
                    'runoff_date',
                    'veda' => ['active', 'message', 'legal_reference'],
                ],
            ]);
    }

    public function test_el_endpoint_es_publico(): void
    {
        $this->getJson('/api/v1/config')->assertOk();
    }

    public function test_no_expone_parametros_internos(): void
    {
        $this->seed(ElectoralConfigSeeder::class);

        $response = $this->getJson('/api/v1/config');

        // `moderation.auto_approve_min_chars` es privado y no debe filtrarse.
        $response->assertJsonMissingPath('data.moderation');
        $this->assertStringNotContainsString('auto_approve_min_chars', $response->getContent());
    }

    public function test_sin_parametros_sembrados_devuelve_null_en_lugar_de_fallar(): void
    {
        $this->getJson('/api/v1/config')
            ->assertOk()
            ->assertJsonPath('data.electoral_period', null)
            ->assertJsonPath('data.election_date', null)
            ->assertJsonPath('data.runoff_enabled', false)
            ->assertJsonPath('data.runoff_date', null)
            ->assertJsonPath('data.veda.active', false)
            ->assertJsonPath('data.veda.message', null)
            ->assertJsonPath('data.veda.legal_reference', null);
    }
}
