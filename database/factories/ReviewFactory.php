<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\ReviewStatus;
use App\Models\Candidate;
use App\Models\Review;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Review>
 */
class ReviewFactory extends Factory
{
    protected $model = Review::class;

    /** Reseña aprobada: el estado y la auditoría se fijan con forceFill. */
    public function approved(?User $moderator = null): static
    {
        $moderator ??= User::factory()->moderator()->create();

        return $this->afterMaking(fn (Review $review) => $review->forceFill([
            'status' => ReviewStatus::Approved,
            'moderated_by_id' => $moderator->getKey(),
            'moderated_at' => now(),
        ]));
    }

    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'candidate_id' => Candidate::factory(),
            'rating' => $this->faker->numberBetween(1, 5),
            'title' => $this->faker->sentence(5),
            'body' => $this->faker->paragraphs(2, true),
        ];
    }
}
