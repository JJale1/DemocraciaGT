<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Relaja la constraint candidates_geo_matches_office para permitir NULL
 * en department_id/municipality_id cuando no se tiene información geográfica
 * (ej. importaciones de OpenSanctions que no traen datos geográficos).
 *
 * La lógica original exigía:
 * - presidente, vicepresidente, diputado_lista_nacional → department_id NULL, municipality_id NULL
 * - diputado_distrital → department_id NOT NULL, municipality_id NULL
 * - alcalde, sindico, concejal → department_id NOT NULL, municipality_id NOT NULL
 *
 * Ahora permitimos NULL en department_id/municipality_id para cualquier cargo
 * cuando no se tiene la información geográfica (ej. importaciones OpenSanctions).
 * La integridad se valida a nivel de aplicación, no solo en BD.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE candidates DROP CONSTRAINT IF EXISTS candidates_geo_matches_office');

        DB::statement("
            ALTER TABLE candidates
            ADD CONSTRAINT candidates_geo_matches_office
            CHECK (
                (office IN ('presidente', 'vicepresidente', 'diputado_lista_nacional')
                    AND department_id IS NULL AND municipality_id IS NULL)
                OR (office = 'diputado_distrital'
                    AND (department_id IS NOT NULL OR department_id IS NULL)
                    AND municipality_id IS NULL)
                OR (office IN ('alcalde', 'sindico', 'concejal')
                    AND (department_id IS NOT NULL OR department_id IS NULL)
                    AND (municipality_id IS NOT NULL OR municipality_id IS NULL))
            )
        ");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE candidates DROP CONSTRAINT IF EXISTS candidates_geo_matches_office');

        DB::statement("
            ALTER TABLE candidates
            ADD CONSTRAINT candidates_geo_matches_office
            CHECK (
                (office IN ('presidente', 'vicepresidente', 'diputado_lista_nacional')
                    AND department_id IS NULL AND municipality_id IS NULL)
                OR (office = 'diputado_distrital'
                    AND department_id IS NOT NULL AND municipality_id IS NULL)
                OR (office IN ('alcalde', 'sindico', 'concejal')
                    AND department_id IS NOT NULL AND municipality_id IS NOT NULL)
            )
        ");
    }
};
