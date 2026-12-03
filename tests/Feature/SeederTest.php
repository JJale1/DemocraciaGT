<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Department;
use App\Models\ElectoralConfig;
use App\Models\PoliticalParty;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SeederTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DatabaseSeeder::class);
    }

    public function test_siembra_exactamente_los_22_departamentos(): void
    {
        $this->assertSame(22, Department::count());
        $this->assertSame(22, Department::query()->distinct()->count('iso_code'));
    }

    public function test_todos_los_departamentos_tienen_los_campos_obligatorios(): void
    {
        Department::all()->each(function (Department $department) {
            $this->assertNotEmpty($department->name);
            $this->assertMatchesRegularExpression('/^GT-[A-Z]{2}$/', $department->iso_code);
            $this->assertMatchesRegularExpression('/^[0-9]{2}$/', (string) $department->ine_code);
            $this->assertNotEmpty($department->slug);
            $this->assertTrue($department->is_active);
        });
    }

    public function test_los_departamentos_esperados_estan_presentes(): void
    {
        $expected = [
            'Guatemala', 'El Progreso', 'Sacatepéquez', 'Chimaltenango', 'Escuintla',
            'Santa Rosa', 'Sololá', 'Totonicapán', 'Quetzaltenango', 'Suchitepéquez',
            'Retalhuleu', 'San Marcos', 'Huehuetenango', 'Quiché', 'Baja Verapaz',
            'Alta Verapaz', 'Petén', 'Izabal', 'Zacapa', 'Chiquimula', 'Jalapa', 'Jutiapa',
        ];

        foreach ($expected as $name) {
            $this->assertDatabaseHas('departments', ['name' => $name]);
        }
    }

    public function test_el_seeder_es_idempotente(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->assertSame(22, Department::count());
        $this->assertSame(10, PoliticalParty::count());
        // 7 parámetros originales + 3 claves de veda electoral.
        $this->assertSame(10, ElectoralConfig::count());
    }

    public function test_los_parametros_electorales_se_leen_tipados(): void
    {
        $this->assertTrue(ElectoralConfig::valueOf('process.active'));
        $this->assertSame('2028-2032', ElectoralConfig::valueOf('process.electoral_period'));
        $this->assertSame(120, ElectoralConfig::valueOf('moderation.auto_approve_min_chars'));
        $this->assertSame(['presidente', 'vicepresidente'], ElectoralConfig::valueOf('runoff.positions'));
    }
}
