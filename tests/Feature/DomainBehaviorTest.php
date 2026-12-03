<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\CandidateOffice;
use App\Enums\CandidateStatus;
use App\Enums\ReviewStatus;
use App\Enums\UserRole;
use App\Models\Candidate;
use App\Models\CandidateProfile;
use App\Models\Department;
use App\Models\ElectoralConfig;
use App\Models\Municipality;
use App\Models\PoliticalParty;
use App\Models\Review;
use App\Models\User;
use Database\Seeders\DepartmentSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Comportamiento de dominio de los modelos (no sólo el esquema).
 */
class DomainBehaviorTest extends TestCase
{
    use RefreshDatabase;

    public function test_un_ciudadano_no_puede_moderar_resenas(): void
    {
        $review = Review::factory()->create();
        $citizen = User::factory()->create();

        $this->assertFalse($citizen->canModerate());

        $this->expectException(AuthorizationException::class);

        $review->approve($citizen);
    }

    public function test_un_moderador_si_puede_aprobar_y_el_admin_tambien(): void
    {
        $review = Review::factory()->create();
        $moderator = User::factory()->moderator()->create();
        $admin = User::factory()->admin()->create();

        $review->approve($moderator);
        $this->assertSame(UserRole::Moderator, $moderator->role);
        $this->assertTrue($admin->canModerate());
        $this->assertSame(ReviewStatus::Approved, $review->fresh()->status);
    }

    public function test_aprobar_limpia_las_banderas_y_la_nota_de_un_rechazo_previo(): void
    {
        $review = Review::factory()->create();
        $moderator = User::factory()->moderator()->create();

        $review->reject($moderator, ['spam'], 'Duplicada de otra ficha.');
        $review->approve($moderator);
        $review = $review->fresh();

        $this->assertFalse($review->flag_spam);
        $this->assertNull($review->moderation_note);
    }

    public function test_rechazar_con_nota_en_blanco_no_cuenta_como_motivo(): void
    {
        $review = Review::factory()->create();

        $this->expectException(\InvalidArgumentException::class);

        $review->reject(User::factory()->moderator()->create(), [], '   ');
    }

    public function test_solo_se_puede_votar_utilidad_en_resenas_aprobadas(): void
    {
        $pending = Review::factory()->create();

        try {
            $pending->markHelpful();
            $this->fail('Se esperaba DomainException al votar una reseña pendiente.');
        } catch (\DomainException) {
            // comportamiento esperado
        }

        $approved = Review::factory()->approved()->create();
        $approved->markHelpful()->markNotHelpful();

        $this->assertSame(1, $approved->fresh()->helpful_count);
        $this->assertSame(1, $approved->fresh()->not_helpful_count);
    }

    public function test_la_maquina_de_estados_de_la_candidatura_respeta_el_calendario(): void
    {
        $candidate = Candidate::factory()->create();
        $this->assertSame(CandidateStatus::Precandidate, $candidate->status);

        $candidate->transitionStatus(CandidateStatus::Inscribed);
        $candidate->transitionStatus(CandidateStatus::Elected);

        $this->assertSame(CandidateStatus::Elected, $candidate->fresh()->status);

        $this->expectException(\DomainException::class);

        // `elected` es terminal.
        $candidate->transitionStatus(CandidateStatus::Precandidate);
    }

    public function test_scopes_de_candidaturas_y_catalogos(): void
    {
        $department = Department::factory()->create();
        $inscribed = Candidate::factory()->district($department)->inscribed()->create();
        $later = Candidate::factory()->district($department)->create(['electoral_period' => '2032-2036']);

        $this->assertTrue(Candidate::inscribed()->get()->contains($inscribed));
        $this->assertFalse(Candidate::inscribed()->get()->contains($later));
        $this->assertTrue(Candidate::forPeriod('2032-2036')->get()->contains($later));
        $this->assertCount(1, Candidate::forPeriod('2032-2036')->get());
        $this->assertTrue(
            Candidate::ofOffice(CandidateOffice::DiputadoDistrital)->forPeriod('2028-2032')->get()->contains($inscribed)
        );
        $this->assertTrue(Department::active()->get()->contains($department));

        $party = PoliticalParty::factory()->create();
        $this->assertTrue(PoliticalParty::active()->get()->contains($party));
    }

    public function test_el_valor_de_config_se_convierte_segun_su_tipo(): void
    {
        ElectoralConfig::factory()->boolean(true)->create(['key' => 'test.bool']);
        ElectoralConfig::factory()->integer(42)->create(['key' => 'test.int']);

        $this->assertTrue(ElectoralConfig::valueOf('test.bool'));
        $this->assertSame(42, ElectoralConfig::valueOf('test.int'));
        $this->assertSame('por-defecto', ElectoralConfig::valueOf('test.inexistente', 'por-defecto'));
    }

    public function test_los_datos_internos_no_se_serializan(): void
    {
        $review = Review::factory()->approved()->create();
        $payload = $review->fresh()->toArray();

        $this->assertArrayNotHasKey('moderated_by_id', $payload);
        $this->assertArrayNotHasKey('moderation_note', $payload);

        $profile = CandidateProfile::factory()->create();
        $profilePayload = $profile->fresh()->toArray();

        $this->assertArrayNotHasKey('verification_sources', $profilePayload);
        $this->assertArrayNotHasKey('last_verified_at', $profilePayload);
    }

    public function test_la_edad_se_calcula_desde_la_fecha_de_nacimiento(): void
    {
        $profile = CandidateProfile::factory()->create([
            'birth_date' => now()->subYears(50)->startOfYear(),
        ]);

        $this->assertSame(50, $profile->age());
    }

    public function test_un_departamento_borrado_puede_volver_a_crearse_y_sembrarse(): void
    {
        Department::factory()->create(['name' => 'Zacapa', 'iso_code' => 'GT-ZA', 'slug' => 'zacapa'])->delete();

        // El índice único parcial permite recrear el nombre tras el soft delete.
        $recreated = Department::factory()->create([
            'name' => 'Zacapa',
            'iso_code' => 'GT-ZA',
            'slug' => 'zacapa',
        ]);

        $this->assertNotSame(0, $recreated->id);
        $this->assertSame(1, Department::count());
        $this->assertSame(2, Department::withTrashed()->count());
    }

    public function test_el_seeder_recupera_un_departamento_borrado(): void
    {
        $this->seed(DepartmentSeeder::class);
        Department::where('iso_code', 'GT-PE')->firstOrFail()->delete();

        $this->seed(DepartmentSeeder::class);

        $this->assertSame(22, Department::count());
        $this->assertSame(22, Department::withTrashed()->count());
    }

    public function test_el_municipio_debe_pertenecer_al_departamento_declarado(): void
    {
        $municipality = Municipality::factory()->create();
        $otroDepartamento = Department::factory()->create();

        $this->expectException(QueryException::class);

        Candidate::factory()->create([
            'office' => 'alcalde',
            'department_id' => $otroDepartamento->id,
            'municipality_id' => $municipality->id,
            'electoral_period' => '2028-2032',
        ]);
    }
}
