<?php

declare(strict_types=1);

namespace Tests\Feature\Api;

use App\Models\Candidate;
use App\Models\Review;
use App\Models\User;

class ReviewTest extends ApiTestCase
{
    public function test_un_ciudadano_autenticado_crea_una_resena_pendiente(): void
    {
        $user = User::factory()->create();
        $candidate = Candidate::factory()->create();

        $response = $this->withHeaders($this->bearer($this->tokenFor($user)))
            ->postJson('/api/v1/reviews', [
                'candidate_id' => $candidate->getKey(),
                'rating' => 4,
                'title' => 'Buena gestión',
                'body' => 'Su gestión municipal fue transparente.',
            ]);

        $response->assertCreated()
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.rating', 4)
            ->assertJsonPath('data.title', 'Buena gestión')
            ->assertJsonStructure(['data' => ['id', 'rating', 'title', 'body', 'status', 'created_at']]);

        $this->assertArrayNotHasKey('user_id', $response->json('data'));
        $this->assertDatabaseHas('reviews', [
            'user_id' => $user->getKey(),
            'candidate_id' => $candidate->getKey(),
            'rating' => 4,
            'status' => 'pending',
        ]);
    }

    public function test_no_se_puede_publicar_una_segunda_resena_vigente_para_el_mismo_candidato(): void
    {
        $user = User::factory()->create();
        $candidate = Candidate::factory()->create();

        Review::factory()->create([
            'user_id' => $user->getKey(),
            'candidate_id' => $candidate->getKey(),
        ]);

        $response = $this->withHeaders($this->bearer($this->tokenFor($user)))
            ->postJson('/api/v1/reviews', [
                'candidate_id' => $candidate->getKey(),
                'rating' => 5,
                'body' => 'Una segunda opinión sobre el mismo candidato.',
            ]);

        $response->assertStatus(422)->assertJsonValidationErrors(['candidate_id']);
        $this->assertStringContainsString('Ya has publicado', (string) $response->json('errors.candidate_id.0'));
        $this->assertDatabaseCount('reviews', 1);
    }

    public function test_una_resena_eliminada_no_bloquea_una_nueva(): void
    {
        $user = User::factory()->create();
        $candidate = Candidate::factory()->create();

        Review::factory()->create([
            'user_id' => $user->getKey(),
            'candidate_id' => $candidate->getKey(),
        ])->delete();

        $this->withHeaders($this->bearer($this->tokenFor($user)))
            ->postJson('/api/v1/reviews', [
                'candidate_id' => $candidate->getKey(),
                'rating' => 5,
                'body' => 'Reescribo mi opinión tras el debate.',
            ])
            ->assertCreated();
    }

    public function test_el_rating_fuera_de_rango_se_rechaza(): void
    {
        $user = User::factory()->create();
        $candidate = Candidate::factory()->create();

        foreach ([0, 6] as $rating) {
            $this->withHeaders($this->bearer($this->tokenFor($user)))
                ->postJson('/api/v1/reviews', [
                    'candidate_id' => $candidate->getKey(),
                    'rating' => $rating,
                    'body' => 'Un cuerpo suficientemente largo.',
                ])
                ->assertStatus(422)
                ->assertJsonValidationErrors(['rating']);
        }

        $this->assertDatabaseCount('reviews', 0);
    }

    public function test_el_cuerpo_exige_un_minimo_de_diez_caracteres_utiles(): void
    {
        $user = User::factory()->create();
        $candidate = Candidate::factory()->create();

        $this->withHeaders($this->bearer($this->tokenFor($user)))
            ->postJson('/api/v1/reviews', [
                'candidate_id' => $candidate->getKey(),
                'rating' => 3,
                'body' => 'corto',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['body']);

        // 12 espacios superan `min:10` pero no la restricción de la base (btrim).
        $this->withHeaders($this->bearer($this->tokenFor($user)))
            ->postJson('/api/v1/reviews', [
                'candidate_id' => $candidate->getKey(),
                'rating' => 3,
                'body' => str_repeat(' ', 12),
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['body']);
    }

    public function test_el_candidato_debe_existir_y_estar_vigente(): void
    {
        $user = User::factory()->create();
        $deleted = Candidate::factory()->create();
        $deleted->delete();

        $this->withHeaders($this->bearer($this->tokenFor($user)))
            ->postJson('/api/v1/reviews', [
                'candidate_id' => 999999,
                'rating' => 4,
                'body' => 'Un comentario con longitud suficiente.',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['candidate_id']);

        $this->withHeaders($this->bearer($this->tokenFor($user)))
            ->postJson('/api/v1/reviews', [
                'candidate_id' => $deleted->getKey(),
                'rating' => 4,
                'body' => 'Un comentario con longitud suficiente.',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['candidate_id']);
    }

    public function test_el_estado_y_el_autor_no_se_pueden_forzar_desde_la_peticion(): void
    {
        $user = User::factory()->create();
        $otro = User::factory()->create();
        $moderator = User::factory()->moderator()->create();
        $candidate = Candidate::factory()->create();

        $this->withHeaders($this->bearer($this->tokenFor($user)))
            ->postJson('/api/v1/reviews', [
                'candidate_id' => $candidate->getKey(),
                'rating' => 5,
                'body' => 'Intento de publicar una reseña ya aprobada.',
                'status' => 'approved',
                'user_id' => $otro->getKey(),
                'moderated_by_id' => $moderator->getKey(),
                'moderation_note' => 'autoaprobada',
            ])
            ->assertCreated();

        $this->assertDatabaseHas('reviews', [
            'candidate_id' => $candidate->getKey(),
            'user_id' => $user->getKey(),
            'status' => 'pending',
            'moderated_by_id' => null,
        ]);
    }

    public function test_crear_una_resena_requiere_autenticacion(): void
    {
        $candidate = Candidate::factory()->create();

        $this->postJson('/api/v1/reviews', [
            'candidate_id' => $candidate->getKey(),
            'rating' => 5,
            'body' => 'Reseña sin token de acceso.',
        ])->assertUnauthorized();
    }

    public function test_lista_solo_las_resenas_del_usuario_autenticado_con_su_estado(): void
    {
        $user = User::factory()->create();
        $moderator = User::factory()->moderator()->create();
        $pendiente = Review::factory()->create(['user_id' => $user->getKey(), 'rating' => 3]);
        $aprobada = Review::factory()->create(['user_id' => $user->getKey(), 'rating' => 5]);
        $aprobada->approve($moderator);

        Review::factory()->create(['rating' => 1]); // de otro ciudadano

        $response = $this->withHeaders($this->bearer($this->tokenFor($user)))
            ->getJson('/api/v1/reviews');

        $response->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.total', 2)
            ->assertJsonStructure([
                'data' => [[
                    'id',
                    'rating',
                    'title',
                    'body',
                    'status',
                    'created_at',
                    'candidate' => ['id', 'slug', 'full_name'],
                ]],
                'meta' => ['current_page', 'last_page', 'per_page', 'total'],
            ]);

        $estados = array_column($response->json('data'), 'status');
        $this->assertEqualsCanonicalizing(['pending', 'approved'], $estados);

        foreach ($response->json('data') as $item) {
            $this->assertArrayNotHasKey('user_id', $item);
            $this->assertArrayNotHasKey('moderation_note', $item);
            $this->assertArrayNotHasKey('moderated_by_id', $item);
        }

        $this->assertNotNull($pendiente->getKey());
    }

    public function test_el_listado_de_mis_resenas_esta_paginado(): void
    {
        $user = User::factory()->create();

        foreach (Candidate::factory()->count(3)->create() as $candidate) {
            Review::factory()->create([
                'user_id' => $user->getKey(),
                'candidate_id' => $candidate->getKey(),
            ]);
        }

        $this->withHeaders($this->bearer($this->tokenFor($user)))
            ->getJson('/api/v1/reviews?per_page=2')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.per_page', 2)
            ->assertJsonPath('meta.total', 3)
            ->assertJsonPath('meta.last_page', 2);

        $this->withHeaders($this->bearer($this->tokenFor($user)))
            ->getJson('/api/v1/reviews?per_page=100')
            ->assertStatus(422)
            ->assertJsonValidationErrors(['per_page']);
    }

    public function test_un_ciudadano_sin_resenas_recibe_una_lista_vacia(): void
    {
        $user = User::factory()->create();

        $this->withHeaders($this->bearer($this->tokenFor($user)))
            ->getJson('/api/v1/reviews')
            ->assertOk()
            ->assertJsonCount(0, 'data')
            ->assertJsonPath('meta.total', 0)
            ->assertJsonPath('meta.last_page', 1);
    }

    public function test_el_titulo_es_opcional(): void
    {
        $user = User::factory()->create();
        $candidate = Candidate::factory()->create();

        $this->withHeaders($this->bearer($this->tokenFor($user)))
            ->postJson('/api/v1/reviews', [
                'candidate_id' => $candidate->getKey(),
                'rating' => 3,
                'body' => 'Una opinión sin titular pero con contenido suficiente.',
            ])
            ->assertCreated()
            ->assertJsonPath('data.title', null);
    }

    public function test_el_listado_de_mis_resenas_requiere_autenticacion(): void
    {
        $this->getJson('/api/v1/reviews')->assertUnauthorized();
    }
}
