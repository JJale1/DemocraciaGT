<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\PartyScope;
use App\Models\PoliticalParty;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<PoliticalParty>
 */
class PoliticalPartyFactory extends Factory
{
    protected $model = PoliticalParty::class;

    public function definition(): array
    {
        return [
            'name' => $this->faker->unique()->company(),
            'acronym' => Str::upper(Str::random(6)),
            'color_hex' => $this->faker->hexColor(),
            'logo_path' => null,
            'website' => $this->faker->url(),
            'ideology' => $this->faker->word(),
            'scope' => PartyScope::National,
            'is_active' => true,
            'founded_on' => $this->faker->dateTimeBetween('-30 years', '-1 year')->format('Y-m-d'),
            'dissolved_on' => null,
            'description' => $this->faker->sentence(),
        ];
    }

    public function departmental(): static
    {
        return $this->state(fn () => ['scope' => PartyScope::Departmental]);
    }
}
