<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\ConfigDataType;
use App\Models\ElectoralConfig;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<ElectoralConfig>
 */
class ElectoralConfigFactory extends Factory
{
    protected $model = ElectoralConfig::class;

    public function definition(): array
    {
        return [
            'key' => Str::lower(Str::random(8)).'.'.Str::lower(Str::random(6)),
            'config_group' => 'general',
            'data_type' => ConfigDataType::String,
            'value' => $this->faker->word(),
            'description' => $this->faker->sentence(),
            'is_public' => true,
            'is_active' => true,
            'updated_by_id' => null,
        ];
    }

    public function boolean(bool $value = true): static
    {
        return $this->state(fn () => ['data_type' => ConfigDataType::Boolean, 'value' => $value]);
    }

    public function integer(int $value = 10): static
    {
        return $this->state(fn () => ['data_type' => ConfigDataType::Integer, 'value' => $value]);
    }
}
