<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('municipalities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('department_id')
                ->constrained('departments')
                ->restrictOnDelete()
                ->cascadeOnUpdate();
            $table->string('name', 120);
            $table->string('ine_code', 6)->nullable();
            $table->string('slug', 120);
            $table->smallInteger('sort_order')->default(0);
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();
            $table->softDeletesTz();

            // Soporta la FK compuesta de candidates (municipio coherente con su departamento).
            $table->unique(['id', 'department_id'], 'municipalities_id_department_id_unique');
            $table->index(['department_id', 'sort_order'], 'municipalities_department_id_sort_order_index');
            $table->index('name', 'municipalities_name_index');
        });

        // El slug es único por departamento (hay homónimos reales entre departamentos)
        // y sólo entre filas vigentes, para que el soft delete sea reversible.
        DB::statement(
            'CREATE UNIQUE INDEX municipalities_department_id_slug_unique
             ON municipalities (department_id, slug) WHERE deleted_at IS NULL'
        );

        DB::statement(
            'CREATE UNIQUE INDEX municipalities_ine_code_unique
             ON municipalities (ine_code)
             WHERE ine_code IS NOT NULL AND deleted_at IS NULL'
        );
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS municipalities_department_id_slug_unique');
        DB::statement('DROP INDEX IF EXISTS municipalities_ine_code_unique');
        Schema::dropIfExists('municipalities');
    }
};
