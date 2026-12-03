<?php

declare(strict_types=1);

namespace Tests\Feature\Api;

use App\Enums\CandidateOffice;
use App\Models\Candidate;
use App\Models\CandidateProfile;
use App\Models\Department;
use App\Models\Municipality;
use App\Models\PoliticalParty;
use App\Models\Review;
use App\Models\User;
use Illuminate\Support\Carbon;

class CandidateDetailTest extends ApiTestCase
{
    public function test_el_detalle_por_slug_incluye_perfil_y_rating(): void
    {
        $department = Department::factory()->create(['name' => 'Guatemala', 'slug' => 'guatemala']);
        $municipality = Municipality::factory()->forDepartment($department)->create([
            'name' => 'Mixco',
            'slug' => 'mixco',
        ]);
        $party = PoliticalParty::factory()->create(['name' => 'Valor', 'acronym' => 'VALOR']);
        $candidate = Candidate::factory()->municipal($municipality, CandidateOffice::Alcalde)->create([
            'full_name' => 'Ana Gómez',
            'slug' => 'ana-gomez',
            'political_party_id' => $party->getKey(),
        ]);

        CandidateProfile::factory()->create([
            'candidate_id' => $candidate->getKey(),
            'biography' => 'Biografía pública.',
            'government_plan' => 'Plan de gobierno.',
            'trajectory' => 'Trayectoria pública.',
            'profession' => 'Abogada',
            'education' => 'Licenciatura en Derecho',
            'social_networks' => ['x' => 'https://x.com/ana'],
            'birth_date' => now()->subYears(40)->startOfYear(),
        ]);

        Review::factory()->approved()->create(['candidate_id' => $candidate->getKey(), 'rating' => 4]);

        $response = $this->getJson('/api/v1/candidates/ana-gomez');

        $response->assertOk()
            ->assertJsonPath('data.slug', 'ana-gomez')
            ->assertJsonPath('data.full_name', 'Ana Gómez')
            ->assertJsonPath('data.office', 'alcalde')
            ->assertJsonPath('data.office_label', 'Alcalde')
            ->assertJsonPath('data.party.acronym', 'VALOR')
            ->assertJsonPath('data.department.name', 'Guatemala')
            ->assertJsonPath('data.municipality.name', 'Mixco')
            ->assertJsonPath('data.rating.count', 1)
            ->assertJsonPath('data.veda', false)
            ->assertJsonPath('data.profile.biography', 'Biografía pública.')
            ->assertJsonPath('data.profile.government_plan', 'Plan de gobierno.')
            ->assertJsonPath('data.profile.trajectory', 'Trayectoria pública.')
            ->assertJsonPath('data.profile.profession', 'Abogada')
            ->assertJsonPath('data.profile.education', 'Licenciatura en Derecho')
            ->assertJsonPath('data.profile.age', 40)
            ->assertJsonPath('data.profile.social_networks.x', 'https://x.com/ana')
            ->assertJsonStructure([
                'data' => ['profile' => [
                    'biography',
                    'government_plan',
                    'trajectory',
                    'profession',
                    'education',
                    'social_networks',
                    'age',
                ], 'latest_reviews'],
            ]);

        $this->assertSame(4.0, (float) $response->json('data.rating.average'));
    }

    public function test_el_detalle_devuelve_como_maximo_3_resenas_aprobadas_de_la_mas_reciente_a_la_mas_antigua(): void
    {
        $candidate = Candidate::factory()->create(['slug' => 'ana-gomez']);

        $historial = [
            ['rating' => 1, 'days_ago' => 4],
            ['rating' => 2, 'days_ago' => 3],
            ['rating' => 3, 'days_ago' => 2],
            ['rating' => 4, 'days_ago' => 1],
        ];

        foreach ($historial as $resena) {
            Review::factory()->approved()->create([
                'candidate_id' => $candidate->getKey(),
                'rating' => $resena['rating'],
                'created_at' => now()->subDays($resena['days_ago']),
            ]);
        }

        // Ni pendientes ni rechazadas se publican en la ficha.
        Review::factory()->create(['candidate_id' => $candidate->getKey(), 'rating' => 1]);
        $rechazada = Review::factory()->create(['candidate_id' => $candidate->getKey(), 'rating' => 2]);
        $rechazada->reject(User::factory()->moderator()->create(), ['spam']);

        $response = $this->getJson('/api/v1/candidates/ana-gomez');

        $response->assertOk()->assertJsonCount(3, 'data.latest_reviews');
        $response->assertJsonPath('data.latest_reviews.0.rating', 4);
        $response->assertJsonPath('data.latest_reviews.1.rating', 3);
        $response->assertJsonPath('data.latest_reviews.2.rating', 2);
    }

    public function test_las_resenas_publicas_anonimizan_al_autor(): void
    {
        $candidate = Candidate::factory()->create(['slug' => 'ana-gomez']);
        $author = User::factory()->create(['name' => 'Gabriela López', 'email' => 'gabriela@example.gt']);

        Review::factory()->approved()->create([
            'candidate_id' => $candidate->getKey(),
            'user_id' => $author->getKey(),
            'rating' => 5,
            'title' => 'Buena gestión',
            'body' => 'Su gestión municipal fue transparente.',
        ]);

        $response = $this->getJson('/api/v1/candidates/ana-gomez');

        $response->assertOk()
            ->assertJsonPath('data.latest_reviews.0.author_name', 'Ciudadano G.')
            ->assertJsonPath('data.latest_reviews.0.rating', 5)
            ->assertJsonPath('data.latest_reviews.0.title', 'Buena gestión')
            ->assertJsonPath('data.latest_reviews.0.body', 'Su gestión municipal fue transparente.');

        $review = $response->json('data.latest_reviews.0');
        $this->assertArrayHasKey('created_at', $review);
        $this->assertArrayNotHasKey('user_id', $review);

        // La identidad del autor no puede filtrarse ni siquiera en el texto plano.
        $this->assertStringNotContainsString('Gabriela', $response->getContent());
        $this->assertStringNotContainsString('gabriela@example.gt', $response->getContent());
    }

    public function test_el_detalle_no_expone_datos_internos_de_moderacion_ni_de_verificacion(): void
    {
        $candidate = Candidate::factory()->create(['slug' => 'ana-gomez']);
        CandidateProfile::factory()->create([
            'candidate_id' => $candidate->getKey(),
            'verification_sources' => [['url' => 'https://ine.gob.gt/verificacion', 'note' => 'interno']],
            'verification_notes' => 'Notas internas de verificación manual',
            'source_url' => 'https://ine.gob.gt/perfiles/ana-gomez',
            'last_verified_at' => now(),
        ]);

        $moderator = User::factory()->moderator()->create(['email' => 'moderador@example.gt']);
        $review = Review::factory()->create(['candidate_id' => $candidate->getKey()]);
        $review->approve($moderator);
        $review->forceFill(['moderation_note' => 'Nota interna de moderación'])->save();

        $response = $this->getJson('/api/v1/candidates/ana-gomez');

        $response->assertOk()->assertJsonMissingPath('data.profile.verification_sources');
        $response->assertJsonMissingPath('data.profile.verification_notes');

        // La trazabilidad legal sí es pública: la app muestra "Ver fuente oficial".
        // (la API serializa en la zona de la aplicación, con respecto a UTC puede
        // desplazar algunas horas: se compara con tolerancia.)
        $response->assertJsonPath('data.profile.source_url', 'https://ine.gob.gt/perfiles/ana-gomez');
        $verifiedAt = Carbon::parse($response->json('data.profile.last_verified_at'));
        $this->assertLessThan(
            12 * 3600,
            abs(now()->getTimestamp() - $verifiedAt->getTimestamp()),
            'last_verified_at debe corresponder a la verificación recién realizada',
        );

        $payload = $response->getContent();

        foreach (['verification_sources', 'verification_notes', 'Notas internas de verificación manual', 'moderation_note', 'moderated_by_id', 'moderador@example.gt', 'Nota interna de moderación'] as $leak) {
            $this->assertStringNotContainsString($leak, $payload);
        }

        $this->assertArrayNotHasKey('user_id', $response->json('data.latest_reviews.0'));
    }

    public function test_un_candidato_sin_perfil_devuelve_profile_nulo_y_sin_resenas(): void
    {
        Candidate::factory()->create(['slug' => 'ana-gomez']);

        $this->getJson('/api/v1/candidates/ana-gomez')
            ->assertOk()
            ->assertJsonPath('data.profile', null)
            ->assertJsonCount(0, 'data.latest_reviews');
    }

    public function test_un_slug_inexistente_devuelve_404(): void
    {
        $this->getJson('/api/v1/candidates/no-existe')
            ->assertNotFound()
            ->assertJsonStructure(['message']);
    }

    public function test_una_candidatura_eliminada_devuelve_404(): void
    {
        Candidate::factory()->create(['slug' => 'ana-gomez'])->delete();

        $this->getJson('/api/v1/candidates/ana-gomez')->assertNotFound();
    }
}
