<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * "Una reseña vigente por usuario y candidato". Se usa un índice único parcial
 * en lugar de un UNIQUE clásico para permitir reescribir la reseña después de
 * un soft delete.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement(
            'CREATE UNIQUE INDEX reviews_user_candidate_unique
             ON reviews (user_id, candidate_id)
             WHERE deleted_at IS NULL'
        );
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS reviews_user_candidate_unique');
    }
};
