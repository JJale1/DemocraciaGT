<?php

declare(strict_types=1);

namespace Tests\Feature\Api;

use App\Models\PoliticalParty;

class PartyTest extends ApiTestCase
{
    public function test_lista_los_partidos_activos_ordenados_por_nombre(): void
    {
        PoliticalParty::factory()->create(['name' => 'Valor', 'acronym' => 'VALOR', 'color_hex' => '#DC2626']);
        PoliticalParty::factory()->create(['name' => 'Cabal', 'acronym' => 'CABAL', 'color_hex' => '#6D28D9']);
        PoliticalParty::factory()->create(['name' => 'Fuera de juego', 'acronym' => 'OFF', 'is_active' => false]);

        $response = $this->getJson('/api/v1/parties');

        $response->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.name', 'Cabal')
            ->assertJsonPath('data.1.name', 'Valor')
            ->assertJsonStructure(['data' => [['id', 'name', 'acronym', 'color_hex']]]);

        $this->assertSame(
            ['id', 'name', 'acronym', 'color_hex'],
            array_keys($response->json('data.0')),
        );
    }

    public function test_un_partido_sin_color_devuelve_null(): void
    {
        PoliticalParty::factory()->create(['name' => 'Comité Cívico', 'acronym' => 'CC', 'color_hex' => null]);

        $this->getJson('/api/v1/parties')
            ->assertOk()
            ->assertJsonPath('data.0.color_hex', null);
    }

    public function test_no_lista_partidos_eliminados(): void
    {
        PoliticalParty::factory()->create(['name' => 'Vigente', 'acronym' => 'VIG']);
        PoliticalParty::factory()->create(['name' => 'Borrado', 'acronym' => 'DEL'])->delete();

        $this->getJson('/api/v1/parties')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Vigente');
    }

    public function test_el_endpoint_es_publico(): void
    {
        $this->getJson('/api/v1/parties')->assertOk();
    }
}
