<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * La self-FK se añade en su propia migración porque PostgreSQL no permite
 * referenciar la propia tabla dentro del mismo CREATE TABLE de forma portable,
 * y porque necesita los checks de coherencia rol ↔ FK en la misma transacción.
 *
 * ON DELETE RESTRICT: el suplente es una candidatura con identidad y reseñas
 * propias; borrar al titular no debe arrastrarlo en silencio.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement(
            'ALTER TABLE candidates
             ADD CONSTRAINT candidates_titular_candidate_id_foreign
             FOREIGN KEY (titular_candidate_id)
             REFERENCES candidates (id)
             ON DELETE RESTRICT ON UPDATE CASCADE'
        );

        DB::statement(
            'ALTER TABLE candidates
             ADD CONSTRAINT candidates_no_self_reference
             CHECK (titular_candidate_id IS NULL OR titular_candidate_id <> id)'
        );

        DB::statement(
            "ALTER TABLE candidates
             ADD CONSTRAINT candidates_role_fk_coherence
             CHECK (
                 (candidate_role = 'titular' AND titular_candidate_id IS NULL)
                 OR (candidate_role = 'suplente' AND titular_candidate_id IS NOT NULL)
             )"
        );

        // Un titular puede tener como máximo un suplente. Este índice parcial también
        // cubre el chequeo de la self-FK: el índice plano sería coste de escritura sin uso.
        DB::statement(
            'CREATE UNIQUE INDEX candidates_titular_unique
             ON candidates (titular_candidate_id)
             WHERE titular_candidate_id IS NOT NULL'
        );
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS candidates_titular_unique');
        DB::statement('ALTER TABLE candidates DROP CONSTRAINT IF EXISTS candidates_role_fk_coherence');
        DB::statement('ALTER TABLE candidates DROP CONSTRAINT IF EXISTS candidates_no_self_reference');
        DB::statement('ALTER TABLE candidates DROP CONSTRAINT IF EXISTS candidates_titular_candidate_id_foreign');
    }
};
