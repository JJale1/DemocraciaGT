<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Department;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Department>
 */
class DepartmentFactory extends Factory
{
    protected $model = Department::class;

    public function definition(): array
    {
        $name = $this->faker->unique()->state();
        $letters = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ';
        $code = $letters[random_int(0, 25)].$letters[random_int(0, 25)];

        return [
            'name' => $name,
            'iso_code' => 'GT-'.$code,
            'ine_code' => null,
            'slug' => Str::slug($name),
            'sort_order' => $this->faker->numberBetween(1, 30) * 10,
            'latitude' => $this->faker->latitude(13.7, 17.8),
            'longitude' => $this->faker->longitude(-92.3, -88.2),
            'is_active' => true,
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn () => ['is_active' => false]);
    }
}
