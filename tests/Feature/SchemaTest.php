<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Candidate;
use App\Models\Department;
use App\Models\ElectoralConfig;
use App\Models\Municipality;
use App\Models\PoliticalParty;
use App\Models\Review;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class SchemaTest extends TestCase
{
    use RefreshDatabase;

    public function test_las_siete_tablas_del_esquema_existen(): void
    {
        foreach ([
            'departments',
            'municipalities',
            'political_parties',
            'candidates',
            'candidate_profiles',
            'reviews',
            'electoral_configs',
        ] as $table) {
            $this->assertTrue(Schema::hasTable($table), "Falta la tabla {$table}");
        }
    }

    public function test_las_columnas_clave_estan_presentes(): void
    {
        $expectations = [
            'departments' => ['name', 'iso_code', 'ine_code', 'slug', 'sort_order', 'latitude', 'longitude', 'is_active', 'deleted_at'],
            'municipalities' => ['department_id', 'name', 'slug', 'sort_order', 'is_active', 'deleted_at'],
            'political_parties' => ['name', 'acronym', 'color_hex', 'scope', 'is_active', 'founded_on', 'deleted_at'],
            'candidates' => ['political_party_id', 'department_id', 'municipality_id', 'office', 'candidate_role', 'titular_candidate_id', 'full_name', 'slug', 'electoral_period', 'status', 'deleted_at'],
            'candidate_profiles' => ['candidate_id', 'biography', 'government_plan', 'birth_date', 'social_networks', 'verification_sources'],
            'reviews' => ['user_id', 'candidate_id', 'rating', 'body', 'status', 'moderated_by_id', 'moderated_at', 'helpful_count', 'deleted_at'],
            'electoral_configs' => ['key', 'config_group', 'data_type', 'value', 'is_public', 'is_active'],
        ];

        foreach ($expectations as $table => $columns) {
            foreach ($columns as $column) {
                $this->assertTrue(
                    Schema::hasColumn($table, $column),
                    "Falta la columna {$table}.{$column}",
                );
            }
        }
    }

    public function test_el_rating_de_una_resena_esta_acotado_entre_1_y_5(): void
    {
        $municipality = \App\Models\Municipality::factory()->create();
        $candidate = \App\Models\Candidate::factory()->municipal($municipality)->create();

        $this->expectException(\Illuminate\Database\QueryException::class);

        \App\Models\Review::create([
            'user_id' => \App\Models\User::factory()->create()->id,
            'candidate_id' => $candidate->id,
            'rating' => 6,
            'body' => 'Una reseña con suficiente longitud.',
        ]);
    }

    public function test_un_candidato_municipal_puede_no_tener_departamento_ni_municipio_para_importaciones(): void
    {
        // La constraint se relajó para permitir importaciones de OpenSanctions sin datos geográficos
        // Se crea un alcalde sin departamento ni municipio (permitido por la constraint relajada)
        $candidate = \App\Models\Candidate::factory()->create([
            'office' => 'alcalde',
            'department_id' => null,
            'municipality_id' => null,
            'candidate_role' => 'titular',
        ]);
        $this->assertNotNull($candidate->id);
        $this->assertNull($candidate->department_id);
        $this->assertNull($candidate->municipality_id);
        $this->assertSame('alcalde', $candidate->office->value);
        $this->assertSame('titular', $candidate->candidate_role->value);
    }

    public function test_el_periodo_electoral_debe_abarcar_cuatro_anios(): void
    {
        $this->expectException(\Illuminate\Database\QueryException::class);

        \App\Models\Candidate::factory()->create(['electoral_period' => '2028-2033']);
    }

    public function test_un_suplente_debe_apuntar_a_su_titular_y_no_a_si_mismo(): void
    {
        $this->expectException(\Illuminate\Database\QueryException::class);

        \App\Models\Candidate::factory()->create([
            'office' => 'presidente',
            'candidate_role' => 'suplente',
            'titular_candidate_id' => null,
        ]);
    }

    public function test_no_se_permiten_dos_resenas_vigentes_del_mismo_usuario_al_mismo_candidato(): void
    {
        $municipality = \App\Models\Municipality::factory()->create();
        $candidate = \App\Models\Candidate::factory()->municipal($municipality)->create();
        $user = \App\Models\User::factory()->create();

        \App\Models\Review::create([
            'user_id' => $user->id,
            'candidate_id' => $candidate->id,
            'rating' => 4,
            'body' => 'Primera reseña del ciudadano.',
        ]);

        $this->expectException(\Illuminate\Database\QueryException::class);

        \App\Models\Review::create([
            'user_id' => $user->id,
            'candidate_id' => $candidate->id,
            'rating' => 2,
            'body' => 'Segunda reseña del mismo ciudadano.',
        ]);
    }

    public function test_el_tipo_declarado_de_una_config_debe_coincidir_con_el_valor(): void
    {
        $this->expectException(\Illuminate\Database\QueryException::class);

        \App\Models\ElectoralConfig::create([
            'key' => 'election.test',
            'config_group' => 'schedule',
            'data_type' => 'boolean',
            'value' => 'no-es-booleano',
            'is_public' => true,
        ]);
    }

    public function test_el_color_de_un_partido_debe_ser_hexadecimal(): void
    {
        $this->expectException(\Illuminate\Database\QueryException::class);

        \App\Models\PoliticalParty::factory()->create(['color_hex' => 'azul']);
    }
}
