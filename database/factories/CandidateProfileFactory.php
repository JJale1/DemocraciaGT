<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Candidate;
use App\Models\CandidateProfile;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CandidateProfile>
 */
class CandidateProfileFactory extends Factory
{
    protected $model = CandidateProfile::class;

    public function definition(): array
    {
        return [
            'candidate_id' => Candidate::factory(),
            'biography' => $this->faker->paragraphs(2, true),
            'government_plan' => $this->faker->paragraphs(3, true),
            'plan_url' => $this->faker->url(),
            'birth_date' => $this->faker->dateTimeBetween('-70 years', '-25 years')->format('Y-m-d'),
            'declared_age' => $this->faker->numberBetween(25, 75),
            'education' => $this->faker->sentence(),
            'profession' => $this->faker->jobTitle(),
            'trajectory' => $this->faker->paragraph(),
            'social_networks' => ['x' => 'https://x.com/ejemplo', 'facebook' => 'https://facebook.com/ejemplo'],
            'photo_path' => null,
            'verification_sources' => [['url' => $this->faker->url(), 'publisher' => $this->faker->company()]],
            'last_verified_at' => now(),
        ];
    }
}
