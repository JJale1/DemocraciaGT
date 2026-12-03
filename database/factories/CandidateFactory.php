<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\CandidateOffice;
use App\Enums\CandidateRole;
use App\Enums\CandidateStatus;
use App\Models\Candidate;
use App\Models\Department;
use App\Models\Municipality;
use App\Models\PoliticalParty;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Candidate>
 */
class CandidateFactory extends Factory
{
    protected $model = Candidate::class;

    public function definition(): array
    {
        $fullName = $this->faker->unique()->name();

        return [
            'political_party_id' => PoliticalParty::factory(),
            'department_id' => null,
            'municipality_id' => null,
            'office' => CandidateOffice::Presidente,
            'candidate_role' => CandidateRole::Titular,
            'titular_candidate_id' => null,
            'full_name' => $fullName,
            'ballot_name' => Str::limit($fullName, 40),
            'slug' => Str::slug($fullName).'-'.$this->faker->unique()->numberBetween(1000, 9999),
            'ballot_number' => $this->faker->numberBetween(1, 25),
            'list_position' => null,
            'electoral_period' => '2028-2032',
        ];
    }

    /** Candidatura nacional (presidente, vicepresidente, diputado lista nacional). */
    public function national(CandidateOffice $office = CandidateOffice::Presidente): static
    {
        return $this->state(fn () => [
            'office' => $office,
            'department_id' => null,
            'municipality_id' => null,
        ]);
    }

    /** Candidatura distrital (requiere departamento, no municipio). */
    public function district(?Department $department = null): static
    {
        return $this->state(fn () => [
            'office' => CandidateOffice::DiputadoDistrital,
            'department_id' => $department?->getKey() ?? Department::factory(),
            'municipality_id' => null,
        ]);
    }

    /** Candidatura municipal (requiere departamento y municipio coherentes). */
    public function municipal(
        ?Municipality $municipality = null,
        CandidateOffice $office = CandidateOffice::Alcalde,
    ): static {
        return $this->state(function () use ($municipality, $office) {
            $municipality ??= Municipality::factory()->create();

            return [
                'office' => $office,
                'department_id' => $municipality->department_id,
                'municipality_id' => $municipality->getKey(),
            ];
        });
    }

    /** El estado no es asignable en masa: se fija con forceFill al construir el modelo. */
    public function withStatus(CandidateStatus $status): static
    {
        return $this->afterMaking(fn (Candidate $candidate) => $candidate->forceFill(['status' => $status]));
    }

    public function inscribed(): static
    {
        return $this->withStatus(CandidateStatus::Inscribed);
    }

    public function elected(): static
    {
        return $this->withStatus(CandidateStatus::Elected);
    }

    public function suplenteOf(Candidate $titular): static
    {
        return $this->state(fn () => [
            'candidate_role' => CandidateRole::Suplente,
            'titular_candidate_id' => $titular->getKey(),
            'office' => $titular->office,
            'department_id' => $titular->department_id,
            'municipality_id' => $titular->municipality_id,
            'political_party_id' => $titular->political_party_id,
        ]);
    }
}
