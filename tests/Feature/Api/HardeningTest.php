<?php

declare(strict_types=1);

namespace Tests\Feature\Api;

use App\Enums\CandidateStatus;
use App\Models\Candidate;
use App\Models\User;

/**
 * Regresiones del endurecimiento de la API detectadas en revisión de código.
 */
final class HardeningTest extends ApiTestCase
{
    public function test_un_invitado_sin_cabecera_accept_recibe_401_json_y_no_un_500(): void
    {
        // Regresión: `redirectGuestsTo(route('login'))` producía 500 en una app API-only.
        $response = $this->withHeaders(['Accept' => '*/*'])->getJson('/api/v1/reviews');

        $this->assertContains($response->status(), [401], 'Sin Accept: application/json debe ser 401');
        $response->assertJsonStructure(['message']);
        $this->assertSame('No autenticado: falta un token válido.', $response->json('message'));
    }

    public function test_el_404_es_json_en_espanol_y_sin_traza(): void
    {
        $response = $this->getJson('/api/v1/candidates/no-existe');

        $response->assertNotFound()
            ->assertExactJson(['message' => 'El recurso solicitado no existe.']);
        $this->assertArrayNotHasKey('trace', $response->json());
    }

    public function test_un_metodo_no_permitido_devuelve_405_en_espanol(): void
    {
        $this->deleteJson('/api/v1/candidates')
            ->assertStatus(405)
            ->assertJsonPath('message', 'Método no permitido para esta ruta.');
    }

    public function test_una_resena_con_body_no_texto_devuelve_422_y_no_500(): void
    {
        $user = User::factory()->create();
        $candidate = Candidate::factory()->national()->create();

        $this->postJson('/api/v1/reviews', [
            'candidate_id' => $candidate->id,
            'rating' => 5,
            'body' => ['no', 'es', 'texto'],
        ], $this->bearer($this->tokenFor($user)))
            ->assertStatus(422)
            ->assertJsonValidationErrors('body');
    }

    public function test_el_catalogo_publico_no_muestra_candidaturas_retiradas_ni_descalificadas(): void
    {
        $inscribed = Candidate::factory()->national()->inscribed()->create();
        $withdrawn = Candidate::factory()->national()->create();
        $withdrawn->transitionStatus(CandidateStatus::Inscribed);
        $withdrawn->transitionStatus(CandidateStatus::Withdrawn);

        $disqualified = Candidate::factory()->national()->create();
        $disqualified->transitionStatus(CandidateStatus::Inscribed);
        $disqualified->transitionStatus(CandidateStatus::Disqualified);

        $response = $this->getJson('/api/v1/candidates');

        $response->assertOk();
        $slugs = collect($response->json('data'))->pluck('slug');

        $this->assertTrue($slugs->contains($inscribed->slug));
        $this->assertFalse($slugs->contains($withdrawn->slug));
        $this->assertFalse($slugs->contains($disqualified->slug));
    }

    public function test_el_listado_expone_el_estado_de_la_candidatura(): void
    {
        Candidate::factory()->national()->inscribed()->create();

        $this->getJson('/api/v1/candidates')
            ->assertOk()
            ->assertJsonPath('data.0.status', 'inscribed')
            ->assertJsonPath('data.0.status_label', 'Inscrito');
    }
}
