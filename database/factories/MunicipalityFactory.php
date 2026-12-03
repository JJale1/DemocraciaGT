<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Department;
use App\Models\Municipality;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Municipality>
 */
class MunicipalityFactory extends Factory
{
    protected $model = Municipality::class;

    public function definition(): array
    {
        $name = $this->faker->unique()->city();

        return [
            'department_id' => Department::factory(),
            'name' => $name,
            'ine_code' => null,
            'slug' => Str::slug($name).'-'.$this->faker->unique()->numberBetween(1000, 9999),
            'sort_order' => $this->faker->numberBetween(1, 40) * 10,
            'latitude' => $this->faker->latitude(13.7, 17.8),
            'longitude' => $this->faker->longitude(-92.3, -88.2),
            'is_active' => true,
        ];
    }

    public function forDepartment(Department $department): static
    {
        return $this->state(fn () => ['department_id' => $department->getKey()]);
    }
}
