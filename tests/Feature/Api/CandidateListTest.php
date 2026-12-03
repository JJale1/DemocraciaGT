<?php

declare(strict_types=1);

namespace Tests\Feature\Api;

use App\Enums\CandidateOffice;
use App\Models\Candidate;
use App\Models\Department;
use App\Models\Municipality;
use App\Models\PoliticalParty;
use App\Models\Review;

class CandidateListTest extends ApiTestCase
{
    public function test_el_listado_esta_paginado_y_ordenado_por_nombre(): void
    {
        Candidate::factory()->create(['full_name' => 'Carlos Méndez', 'slug' => 'carlos-mendez']);
        Candidate::factory()->create(['full_name' => 'Ana Gómez', 'slug' => 'ana-gomez']);
        Candidate::factory()->create(['full_name' => 'Beatriz Ruiz', 'slug' => 'beatriz-ruiz']);

        $this->getJson('/api/v1/candidates?per_page=2')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.full_name', 'Ana Gómez')
            ->assertJsonPath('data.1.full_name', 'Beatriz Ruiz')
            ->assertJsonPath('meta.current_page', 1)
            ->assertJsonPath('meta.last_page', 2)
            ->assertJsonPath('meta.per_page', 2)
            ->assertJsonPath('meta.total', 3);

        $this->getJson('/api/v1/candidates?per_page=2&page=2')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.full_name', 'Carlos Méndez')
            ->assertJsonPath('meta.current_page', 2);
    }

    public function test_per_page_por_defecto_es_15(): void
    {
        Candidate::factory()->count(17)->create();

        $this->getJson('/api/v1/candidates')
            ->assertOk()
            ->assertJsonCount(15, 'data')
            ->assertJsonPath('meta.per_page', 15)
            ->assertJsonPath('meta.total', 17)
            ->assertJsonPath('meta.last_page', 2);
    }

    public function test_una_pagina_fuera_de_rango_devuelve_lista_vacia(): void
    {
        Candidate::factory()->count(3)->create();

        $this->getJson('/api/v1/candidates?page=99')
            ->assertOk()
            ->assertJsonCount(0, 'data')
            ->assertJsonPath('meta.current_page', 99)
            ->assertJsonPath('meta.total', 3)
            ->assertJsonPath('meta.last_page', 1);
    }

    public function test_per_page_por_encima_de_50_es_rechazado(): void
    {
        $this->getJson('/api/v1/candidates?per_page=100')
            ->assertStatus(422)
            ->assertJsonValidationErrors(['per_page']);

        $this->getJson('/api/v1/candidates?per_page=0')
            ->assertStatus(422)
            ->assertJsonValidationErrors(['per_page']);
    }

    public function test_filtra_por_nombre_ignorando_mayusculas_y_acentos(): void
    {
        Candidate::factory()->create(['full_name' => 'Ana Gómez', 'slug' => 'ana-gomez']);
        Candidate::factory()->create(['full_name' => 'Bruno Díaz', 'slug' => 'bruno-diaz']);

        $response = $this->getJson('/api/v1/candidates?search=gómez');

        $response->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.full_name', 'Ana Gómez');

        $this->getJson('/api/v1/candidates?search=BRUNO')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.full_name', 'Bruno Díaz');
    }

    public function test_filtra_por_nombre_de_partido_o_siglas(): void
    {
        $semilla = PoliticalParty::factory()->create([
            'name' => 'Movimiento Semilla',
            'acronym' => 'SEMILLA',
        ]);
        $otro = PoliticalParty::factory()->create(['name' => 'Partido Cabal', 'acronym' => 'CABAL']);

        Candidate::factory()->create([
            'full_name' => 'Ana Gómez',
            'slug' => 'ana-gomez',
            'political_party_id' => $semilla->getKey(),
        ]);
        Candidate::factory()->create([
            'full_name' => 'Bruno Díaz',
            'slug' => 'bruno-diaz',
            'political_party_id' => $otro->getKey(),
        ]);

        $this->getJson('/api/v1/candidates?search=semilla')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.full_name', 'Ana Gómez');

        $this->getJson('/api/v1/candidates?search=SEMILLA')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.party.acronym', 'SEMILLA');
    }

    public function test_search_escapa_los_comodines_de_like(): void
    {
        Candidate::factory()->count(3)->create();

        // Sin escape, `%` funcionaría como comodín y devolvería los 3 candidatos.
        $this->getJson('/api/v1/candidates?search=%25')
            ->assertOk()
            ->assertJsonPath('meta.total', 0);

        $this->getJson('/api/v1/candidates?search=_')
            ->assertOk()
            ->assertJsonPath('meta.total', 0);
    }

    public function test_filtra_por_cargo(): void
    {
        Candidate::factory()->municipal(null, CandidateOffice::Alcalde)->create([
            'full_name' => 'Ana Alcaldesa',
        ]);
        Candidate::factory()->create(['full_name' => 'Bruno Presidente']);

        $this->getJson('/api/v1/candidates?office=alcalde')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.full_name', 'Ana Alcaldesa')
            ->assertJsonPath('data.0.office', 'alcalde');

        $this->getJson('/api/v1/candidates?office=gobernador')
            ->assertStatus(422)
            ->assertJsonValidationErrors(['office']);
    }

    public function test_filtra_por_departamento_partido_y_periodo(): void
    {
        $guatemala = Department::factory()->create(['name' => 'Guatemala', 'slug' => 'guatemala']);
        $quetzaltenango = Department::factory()->create(['name' => 'Quetzaltenango', 'slug' => 'quetzaltenango']);
        $partido = PoliticalParty::factory()->create(['name' => 'Valor', 'acronym' => 'VALOR']);
        $otroPartido = PoliticalParty::factory()->create(['name' => 'Todos', 'acronym' => 'TODOS']);

        $objetivo = Candidate::factory()->district($guatemala)->create([
            'full_name' => 'Ana Distrital',
            'political_party_id' => $partido->getKey(),
        ]);
        Candidate::factory()->district($quetzaltenango)->create([
            'full_name' => 'Bruno Distrital',
            'political_party_id' => $partido->getKey(),
        ]);
        Candidate::factory()->district($guatemala)->create([
            'full_name' => 'Carla Distrital',
            'political_party_id' => $otroPartido->getKey(),
        ]);
        Candidate::factory()->district($guatemala)->create([
            'full_name' => 'Diego Distrital',
            'political_party_id' => $partido->getKey(),
            'electoral_period' => '2032-2036',
        ]);

        $this->getJson('/api/v1/candidates?department_id='.$guatemala->getKey())
            ->assertOk()
            ->assertJsonPath('meta.total', 3);

        $this->getJson('/api/v1/candidates?department_id='.$guatemala->getKey().'&party_id='.$partido->getKey())
            ->assertOk()
            ->assertJsonCount(2, 'data');

        $this->getJson('/api/v1/candidates?period=2032-2036')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.full_name', 'Diego Distrital');

        $this->getJson('/api/v1/candidates?period=2032-2036&department_id='.$guatemala->getKey())
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $this->assertSame(2, Candidate::where('department_id', $guatemala->getKey())
            ->where('electoral_period', '2028-2032')
            ->count());

        $this->assertNotNull($objetivo->getKey());
    }

    public function test_filtra_por_departamento_inexistente_devuelve_422(): void
    {
        $this->getJson('/api/v1/candidates?department_id=999999')
            ->assertStatus(422)
            ->assertJsonValidationErrors(['department_id']);

        $this->getJson('/api/v1/candidates?period=2032')
            ->assertStatus(422)
            ->assertJsonValidationErrors(['period']);
    }

    public function test_el_payload_de_cada_candidato_tiene_la_forma_del_contrato(): void
    {
        $department = Department::factory()->create(['name' => 'Guatemala', 'slug' => 'guatemala']);
        $municipality = Municipality::factory()->forDepartment($department)->create([
            'name' => 'Mixco',
            'slug' => 'mixco',
        ]);
        $party = PoliticalParty::factory()->create([
            'name' => 'Movimiento Semilla',
            'acronym' => 'SEMILLA',
            'color_hex' => '#16A34A',
        ]);
        $candidate = Candidate::factory()->municipal($municipality, CandidateOffice::Alcalde)->create([
            'full_name' => 'Ana Gómez',
            'ballot_name' => 'Ana G.',
            'slug' => 'ana-gomez',
            'political_party_id' => $party->getKey(),
        ]);

        Review::factory()->approved()->create(['candidate_id' => $candidate->getKey(), 'rating' => 5]);
        Review::factory()->approved()->create(['candidate_id' => $candidate->getKey(), 'rating' => 3]);

        $response = $this->getJson('/api/v1/candidates');

        $response->assertOk()
            ->assertJsonStructure([
                'data' => [[
                    'id',
                    'slug',
                    'full_name',
                    'ballot_name',
                    'office',
                    'office_label',
                    'electoral_period',
                    'party' => ['id', 'name', 'acronym', 'color_hex'],
                    'department' => ['id', 'name', 'slug'],
                    'municipality' => ['id', 'name', 'slug'],
                    'rating' => ['average', 'count'],
                    'reviews_count',
                    'veda',
                ]],
                'meta' => ['current_page', 'last_page', 'per_page', 'total'],
            ])
            ->assertJsonPath('data.0.slug', 'ana-gomez')
            ->assertJsonPath('data.0.office', 'alcalde')
            ->assertJsonPath('data.0.office_label', 'Alcalde')
            ->assertJsonPath('data.0.electoral_period', '2028-2032')
            ->assertJsonPath('data.0.party.acronym', 'SEMILLA')
            ->assertJsonPath('data.0.department.name', 'Guatemala')
            ->assertJsonPath('data.0.municipality.name', 'Mixco')
            ->assertJsonPath('data.0.rating.count', 2)
            ->assertJsonPath('data.0.reviews_count', 2)
            ->assertJsonPath('data.0.veda', false);

        // JSON no distingue 4 de 4.0: el contrato es "número", no "número con decimal".
        $this->assertSame(4.0, (float) $response->json('data.0.rating.average'));
    }

    public function test_el_rating_solo_considera_resenas_aprobadas(): void
    {
        $candidate = Candidate::factory()->create(['slug' => 'ana-gomez']);

        Review::factory()->approved()->create(['candidate_id' => $candidate->getKey(), 'rating' => 5]);
        Review::factory()->approved()->create(['candidate_id' => $candidate->getKey(), 'rating' => 4]);
        Review::factory()->approved()->create(['candidate_id' => $candidate->getKey(), 'rating' => 4]);
        Review::factory()->create(['candidate_id' => $candidate->getKey(), 'rating' => 1]);

        $this->getJson('/api/v1/candidates')
            ->assertOk()
            ->assertJsonPath('data.0.rating.average', 4.33)
            ->assertJsonPath('data.0.rating.count', 3)
            ->assertJsonPath('data.0.reviews_count', 3);
    }

    public function test_un_candidato_sin_resenas_devuelve_rating_nulo_y_party_nulo_si_no_tiene_partido(): void
    {
        Candidate::factory()->create([
            'full_name' => 'Ana Independiente',
            'slug' => 'ana-independiente',
            'political_party_id' => null,
        ]);

        $this->getJson('/api/v1/candidates')
            ->assertOk()
            ->assertJsonPath('data.0.party', null)
            ->assertJsonPath('data.0.rating.average', null)
            ->assertJsonPath('data.0.rating.count', 0)
            ->assertJsonPath('data.0.reviews_count', 0);
    }

    public function test_no_lista_candidaturas_eliminadas(): void
    {
        Candidate::factory()->create(['full_name' => 'Ana Gómez', 'slug' => 'ana-gomez']);
        Candidate::factory()->create(['full_name' => 'Bruno Díaz', 'slug' => 'bruno-diaz'])->delete();

        $this->getJson('/api/v1/candidates')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.full_name', 'Ana Gómez');
    }
}
