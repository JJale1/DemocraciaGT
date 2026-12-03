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
        Schema::create('departments', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100);
            $table->string('iso_code', 5);
            $table->string('ine_code', 4)->nullable();
            $table->string('slug', 100);
            $table->smallInteger('sort_order')->default(0);
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();
            $table->softDeletesTz();

            $table->index(['is_active', 'name'], 'departments_is_active_name_index');
        });

        DB::statement(
            "ALTER TABLE departments
             ADD CONSTRAINT departments_iso_code_format
             CHECK (iso_code ~ '^GT-[A-Z]{2}$')"
        );

        DB::statement(
            "ALTER TABLE departments
             ADD CONSTRAINT departments_ine_code_format
             CHECK (ine_code IS NULL OR ine_code ~ '^[0-9]{2}$')"
        );

        // La unicidad se limita a las filas vigentes: un registro dado de baja no
        // debe bloquear la recreación de su nombre/slug (soft delete reversible).
        DB::statement(
            'CREATE UNIQUE INDEX departments_name_unique
             ON departments (name) WHERE deleted_at IS NULL'
        );

        DB::statement(
            'CREATE UNIQUE INDEX departments_iso_code_unique
             ON departments (iso_code) WHERE deleted_at IS NULL'
        );

        DB::statement(
            'CREATE UNIQUE INDEX departments_slug_unique
             ON departments (slug) WHERE deleted_at IS NULL'
        );

        DB::statement(
            'CREATE UNIQUE INDEX departments_ine_code_unique
             ON departments (ine_code)
             WHERE ine_code IS NOT NULL AND deleted_at IS NULL'
        );
    }

    public function down(): void
    {
        foreach ([
            'departments_name_unique',
            'departments_iso_code_unique',
            'departments_slug_unique',
            'departments_ine_code_unique',
        ] as $index) {
            DB::statement("DROP INDEX IF EXISTS {$index}");
        }

        Schema::dropIfExists('departments');
    }
};
