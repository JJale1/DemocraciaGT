<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\CandidateStatus;
use App\Enums\ReviewStatus;
use App\Models\Candidate;
use App\Models\CandidateProfile;
use App\Models\Department;
use App\Models\Municipality;
use App\Models\PoliticalParty;
use App\Models\Review;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Datos de demostración para desarrollo local (NO se ejecuta con `db:seed`).
 *
 *   ./scripts/artisan db:seed --class=DemoContentSeeder
 *
 * Crea municipios, candidaturas con perfil y reseñas aprobadas, de modo que la app
 * Flutter tenga datos reales que mostrar contra la API.
 */
class DemoContentSeeder extends Seeder
{
    /** @var list<array{name: string, department: string, candidates: list<array<string, mixed>>}> */
    private const MUNICIPALITIES = [
        [
            'name' => 'Mixco',
            'department' => 'GT-GU',
            'candidates' => [
                ['name' => 'Carlos Mendoza', 'party' => 'SEMILLA', 'ballot' => 3, 'votes' => [5, 4, 4, 5, 4]],
                ['name' => 'Ana Lucía Ordóñez', 'party' => 'VAMOS', 'ballot' => 7, 'votes' => [4, 3, 4, 4, 5]],
            ],
        ],
        [
            'name' => 'Quetzaltenango',
            'department' => 'GT-QZ',
            'candidates' => [
                ['name' => 'María López', 'party' => 'UNE', 'ballot' => 2, 'votes' => [5, 5, 4, 4, 5]],
                ['name' => 'José Ramírez', 'party' => 'CABAL', 'ballot' => 5, 'votes' => [3, 4, 3, 3, 4]],
            ],
        ],
        [
            'name' => 'Cobán',
            'department' => 'GT-AV',
            'candidates' => [
                ['name' => 'Rosa Chub', 'party' => 'TODOS', 'ballot' => 1, 'votes' => [4, 4, 5, 4, 4]],
            ],
        ],
    ];

    /** @var list<array{name: string, party: string, office: string, period: string}> */
    private const NATIONAL_CANDIDATES = [
        ['name' => 'Elena Castillo', 'party' => 'VALOR', 'office' => 'presidente', 'period' => '2028-2032'],
        ['name' => 'Diego Arriaga', 'party' => 'CREO', 'office' => 'vicepresidente', 'period' => '2028-2032'],
    ];

    public function run(): void
    {
        DB::transaction(function (): void {
            $reviewers = collect(range(1, 8))->map(
                fn (int $i) => User::query()->firstOrCreate(
                    ['email' => "ciudadano{$i}@democracia.gt"],
                    ['name' => "Ciudadano {$i}", 'password' => bcrypt('password')],
                ),
            );

            foreach (self::MUNICIPALITIES as $group) {
                $department = Department::query()->where('iso_code', $group['department'])->firstOrFail();
                $municipality = Municipality::query()->firstOrCreate(
                    ['department_id' => $department->id, 'slug' => Str::slug($group['name'])],
                    ['name' => $group['name'], 'sort_order' => 10, 'is_active' => true],
                );

                foreach ($group['candidates'] as $index => $data) {
                    $candidate = $this->createCandidate(
                        name: $data['name'],
                        partyAcronym: $data['party'],
                        office: 'alcalde',
                        period: '2028-2032',
                        departmentId: $department->id,
                        municipalityId: $municipality->id,
                        ballotNumber: $data['ballot'],
                        ballotPosition: $index + 1,
                        votes: $data['votes'],
                        reviewers: $reviewers,
                    );

                    $this->command?->info("Candidato demo: {$candidate->full_name} ({$municipality->name})");
                }
            }

            foreach (self::NATIONAL_CANDIDATES as $data) {
                $candidate = $this->createCandidate(
                    name: $data['name'],
                    partyAcronym: $data['party'],
                    office: $data['office'],
                    period: $data['period'],
                    departmentId: null,
                    municipalityId: null,
                    ballotNumber: 1,
                    ballotPosition: null,
                    votes: [4, 5, 4],
                    reviewers: $reviewers,
                );

                $this->command?->info("Candidato demo: {$candidate->full_name} ({$data['office']})");
            }
        });
    }

    /**
     * @param  list<int>  $votes
     * @param  Collection<int, User>  $reviewers
     */
    private function createCandidate(
        string $name,
        string $partyAcronym,
        string $office,
        string $period,
        ?int $departmentId,
        ?int $municipalityId,
        int $ballotNumber,
        ?int $ballotPosition,
        array $votes,
        $reviewers,
    ): Candidate {
        $party = PoliticalParty::query()->where('acronym', $partyAcronym)->firstOrFail();

        $candidate = Candidate::query()->firstOrCreate(
            ['slug' => Str::slug($name)],
            [
                'political_party_id' => $party->id,
                'department_id' => $departmentId,
                'municipality_id' => $municipalityId,
                'office' => $office,
                'candidate_role' => 'titular',
                'full_name' => $name,
                'ballot_name' => Str::limit($name, 40),
                'ballot_number' => $ballotNumber,
                'list_position' => $ballotPosition,
                'electoral_period' => $period,
            ],
        );

        if ($candidate->status !== CandidateStatus::Inscribed) {
            $candidate->transitionStatus(CandidateStatus::Inscribed);
        }

        CandidateProfile::query()->firstOrCreate(
            ['candidate_id' => $candidate->id],
            [
                'biography' => "{$name} es una figura pública guatemalteca con trayectoria en la gestión "
                    .'municipal y participación comunitaria.',
                'government_plan' => "Plan de trabajo:\nAgua potable y saneamiento para las colonias.\n"
                    ."Transporte público seguro.\nTransparencia en la ejecución presupuestaria.",
                'trajectory' => "Concejal municipal 2016-2020\n\nCoordinador de comités comunitarios 2012-2015",
                'profession' => 'Administración pública',
                'education' => 'Universidad de San Carlos de Guatemala',
                'social_networks' => ['facebook' => 'https://facebook.com/ejemplo'],
                'verification_sources' => [['publisher' => 'TSE', 'url' => 'https://www.tse.org.gt']],
                'last_verified_at' => now(),
            ],
        );

        foreach ($votes as $position => $rating) {
            $reviewer = $reviewers->get($position % $reviewers->count());
            $review = Review::query()->firstOrCreate(
                ['user_id' => $reviewer->id, 'candidate_id' => $candidate->id],
                [
                    'rating' => $rating,
                    'title' => 'Opinión ciudadana',
                    'body' => 'Su trabajo en el municipio ha sido constante y con comunicación abierta.',
                ],
            );

            if ($review->status !== ReviewStatus::Approved) {
                $moderator = User::query()->firstOrCreate(
                    ['email' => 'moderador@democracia.gt'],
                    ['name' => 'Moderación DemocraciaGT', 'password' => bcrypt('password'), 'role' => 'moderator'],
                );
                $review->approve($moderator);
            }
        }

        return $candidate;
    }
}
