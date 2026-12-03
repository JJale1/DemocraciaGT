<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\CandidateOffice;
use App\Enums\ReviewStatus;
use App\Models\Candidate;
use App\Models\CandidateProfile;
use App\Models\Department;
use App\Models\Municipality;
use App\Models\PoliticalParty;
use App\Models\Review;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RelationshipsTest extends TestCase
{
    use RefreshDatabase;

    public function test_un_departamento_tiene_municipios_y_candidatos(): void
    {
        $department = Department::factory()->create();
        $municipality = Municipality::factory()->forDepartment($department)->create();
        $candidate = Candidate::factory()->district($department)->create();

        $this->assertTrue($department->municipalities->contains($municipality));
        $this->assertTrue($department->candidates->contains($candidate));
        $this->assertTrue($municipality->department->is($department));
    }

    public function test_un_candidato_carga_partido_geografia_y_perfil(): void
    {
        $municipality = Municipality::factory()->create();
        $party = PoliticalParty::factory()->create();
        $candidate = Candidate::factory()
            ->municipal($municipality)
            ->create(['political_party_id' => $party->id]);
        $profile = CandidateProfile::factory()->create(['candidate_id' => $candidate->id]);

        $candidate->refresh();

        $this->assertTrue($candidate->party->is($party));
        $this->assertTrue($candidate->department->is($municipality->department));
        $this->assertTrue($candidate->municipality->is($municipality));
        $this->assertTrue($candidate->profile->is($profile));
        $this->assertSame(CandidateOffice::Alcalde, $candidate->office);
    }

    public function test_la_formula_titular_suplente_se_resuelve_en_ambos_sentidos(): void
    {
        $titular = Candidate::factory()->national(CandidateOffice::Presidente)->create();
        $suplente = Candidate::factory()->suplenteOf($titular)->create();

        $this->assertTrue($suplente->titular->is($titular));
        $this->assertTrue($titular->suplente->is($suplente));
    }

    public function test_un_candidato_recibe_resenas_y_su_calificacion_promedio(): void
    {
        $municipality = Municipality::factory()->create();
        $candidate = Candidate::factory()->municipal($municipality)->create();

        Review::factory()->count(3)->create([
            'candidate_id' => $candidate->id,
            'rating' => 4,
        ]);

        $this->assertCount(3, $candidate->fresh()->reviews);
        $this->assertEquals(4.0, (float) $candidate->reviews()->avg('rating'));
    }

    public function test_la_moderacion_cambia_el_estado_y_registra_al_moderador(): void
    {
        $review = Review::factory()->create();
        $moderator = User::factory()->moderator()->create();

        $review->approve($moderator);

        $this->assertSame(ReviewStatus::Approved, $review->fresh()->status);
        $this->assertSame($moderator->id, $review->fresh()->moderated_by_id);
        $this->assertNotNull($review->fresh()->moderated_at);
        $this->assertCount(1, Review::approved()->get());
    }

    public function test_una_resena_rechazada_guarda_su_motivo(): void
    {
        $review = Review::factory()->create();
        $moderator = User::factory()->moderator()->create();

        $review->reject($moderator, ['spam']);

        $review = $review->fresh();
        $this->assertSame(ReviewStatus::Rejected, $review->status);
        $this->assertTrue($review->flag_spam);
        $this->assertNotNull($review->moderated_at);
    }

    public function test_rechazar_sin_motivo_ni_nota_falla_en_dominio(): void
    {
        $review = Review::factory()->create();

        $this->expectException(\InvalidArgumentException::class);

        $review->reject(User::factory()->moderator()->create(), []);
    }

    public function test_el_soft_delete_de_un_departamento_lo_oculta_sin_borrarlo(): void
    {
        $department = Department::factory()->create();
        $department->delete();

        $this->assertSoftDeleted('departments', ['id' => $department->id]);
        $this->assertSame(0, Department::count());
        $this->assertSame(1, Department::withTrashed()->count());
    }

    public function test_borrar_un_candidato_arrastra_su_perfil_y_sus_resenas(): void
    {
        $municipality = Municipality::factory()->create();
        $candidate = Candidate::factory()->municipal($municipality)->create();
        CandidateProfile::factory()->create(['candidate_id' => $candidate->id]);
        Review::factory()->create(['candidate_id' => $candidate->id]);

        $candidate->forceDelete();

        $this->assertSame(0, CandidateProfile::count());
        $this->assertSame(0, Review::withTrashed()->count());
    }
}
