<?php

declare(strict_types=1);

namespace Tests\Feature\Api;

use App\Models\Department;

final class DepartmentTest extends ApiTestCase
{
    public function test_devuelve_los_departamentos_activos_ordenados(): void
    {
        Department::factory()->create(['name' => 'Zacapa', 'iso_code' => 'GT-ZA', 'slug' => 'zacapa', 'sort_order' => 20]);
        Department::factory()->create(['name' => 'Alta Verapaz', 'iso_code' => 'GT-AV', 'slug' => 'alta-verapaz', 'sort_order' => 10]);

        $response = $this->getJson('/api/v1/departments');

        $response->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.name', 'Alta Verapaz')
            ->assertJsonPath('data.0.iso_code', 'GT-AV')
            ->assertJsonStructure(['data' => [['id', 'name', 'slug', 'iso_code', 'ine_code']]]);
    }

    public function test_omite_los_departamentos_inactivos(): void
    {
        Department::factory()->create(['name' => 'Petén', 'iso_code' => 'GT-PE', 'slug' => 'peten', 'is_active' => false]);
        Department::factory()->create(['name' => 'Izabal', 'iso_code' => 'GT-IZ', 'slug' => 'izabal']);

        $this->getJson('/api/v1/departments')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Izabal');
    }
}
