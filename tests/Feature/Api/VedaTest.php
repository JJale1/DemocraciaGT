<?php

declare(strict_types=1);

namespace Tests\Feature\Api;

use App\Models\Candidate;
use App\Models\ElectoralConfig;
use App\Models\Review;
use App\Models\User;
use Database\Seeders\ElectoralConfigSeeder;

/**
 * Veda electoral: durante el período de veda el índice de popularidad no se publica,
 * pero las reseñas siguen siendo visibles.
 */
class VedaTest extends ApiTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(ElectoralConfigSeeder::class);
    }

    private function activarVeda(): void
    {
        ElectoralConfig::query()->where('key', 'veda.active')->firstOrFail()
            ->update(['value' => true]);
    }

    public function test_el_listado_oculta_el_rating_y_marca_la_veda(): void
    {
        $candidate = Candidate::factory()->create(['slug' => 'ana-gomez']);
        Review::factory()->approved()->create(['candidate_id' => $candidate->getKey(), 'rating' => 5]);
        Review::factory()->approved()->create(['candidate_id' => $candidate->getKey(), 'rating' => 3]);

        $this->activarVeda();

        $this->getJson('/api/v1/candidates')
            ->assertOk()
            ->assertJsonPath('data.0.veda', true)
            ->assertJsonPath('data.0.rating.average', null)
            ->assertJsonPath('data.0.rating.count', 0)
            // Las reseñas siguen existiendo: sólo se oculta el índice agregado.
            ->assertJsonPath('data.0.reviews_count', 2);
    }

    public function test_el_detalle_oculta_el_rating_y_mantiene_las_resenas_visibles(): void
    {
        $candidate = Candidate::factory()->create(['slug' => 'ana-gomez']);
        Review::factory()->approved()->create([
            'candidate_id' => $candidate->getKey(),
            'rating' => 5,
            'body' => 'Su gestión fue transparente.',
        ]);
        Review::factory()->approved()->create(['candidate_id' => $candidate->getKey(), 'rating' => 1]);

        $this->activarVeda();

        $response = $this->getJson('/api/v1/candidates/ana-gomez');

        $response->assertOk()
            ->assertJsonPath('data.veda', true)
            ->assertJsonPath('data.rating.average', null)
            ->assertJsonPath('data.rating.count', 0)
            ->assertJsonPath('data.reviews_count', 2)
            ->assertJsonCount(2, 'data.latest_reviews');

        $this->assertNotEmpty($response->json('data.latest_reviews.0.body'));
    }

    public function test_la_configuracion_refleja_la_veda_activa(): void
    {
        $this->activarVeda();

        $this->getJson('/api/v1/config')
            ->assertOk()
            ->assertJsonPath('data.veda.active', true)
            ->assertJsonPath(
                'data.veda.message',
                'Por veda electoral, el índice de popularidad no está disponible hasta después de las elecciones.',
            )
            ->assertJsonPath(
                'data.veda.legal_reference',
                'Art. 223 Ley Electoral y de Partidos Políticos',
            )
            // El resto del proceso electoral no se ve afectado por la veda.
            ->assertJsonPath('data.electoral_period', '2028-2032');
    }

    public function test_sin_veda_el_rating_se_calcula_normalmente(): void
    {
        $candidate = Candidate::factory()->create(['slug' => 'ana-gomez']);
        Review::factory()->approved()->create(['candidate_id' => $candidate->getKey(), 'rating' => 5]);
        Review::factory()->approved()->create(['candidate_id' => $candidate->getKey(), 'rating' => 4]);

        $this->getJson('/api/v1/candidates/ana-gomez')
            ->assertOk()
            ->assertJsonPath('data.veda', false)
            ->assertJsonPath('data.rating.average', 4.5)
            ->assertJsonPath('data.rating.count', 2);
    }

    public function test_las_resenas_se_pueden_publicar_durante_la_veda(): void
    {
        $candidate = Candidate::factory()->create();
        $user = User::factory()->create();

        $this->activarVeda();

        $this->withHeaders($this->bearer($this->tokenFor($user)))
            ->postJson('/api/v1/reviews', [
                'candidate_id' => $candidate->getKey(),
                'rating' => 5,
                'body' => 'Reseña enviada durante la veda electoral.',
            ])
            ->assertCreated();
    }

    public function test_el_seeder_es_idempotente_y_siembra_las_claves_de_veda_tipadas(): void
    {
        $this->seed(ElectoralConfigSeeder::class);

        $this->assertSame(10, ElectoralConfig::count());
        $this->assertFalse(ElectoralConfig::valueOf('veda.active'));
        $this->assertSame(
            'Por veda electoral, el índice de popularidad no está disponible hasta después de las elecciones.',
            ElectoralConfig::valueOf('veda.message'),
        );
        $this->assertSame(
            'Art. 223 Ley Electoral y de Partidos Políticos',
            ElectoralConfig::valueOf('veda.legal_reference'),
        );

        // Las 7 claves previas siguen intactas.
        $this->assertTrue(ElectoralConfig::valueOf('process.active'));
        $this->assertSame('2028-2032', ElectoralConfig::valueOf('process.electoral_period'));
        $this->assertSame(120, ElectoralConfig::valueOf('moderation.auto_approve_min_chars'));

        $this->assertTrue(ElectoralConfig::query()->where('key', 'veda.active')->firstOrFail()->is_public);
    }
}
