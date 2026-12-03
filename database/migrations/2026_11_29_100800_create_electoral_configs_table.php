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
        Schema::create('electoral_configs', function (Blueprint $table) {
            $table->id();
            $table->string('key', 150)->unique();
            $table->string('config_group', 50)->default('general');
            $table->enum('data_type', ['string', 'integer', 'decimal', 'boolean', 'date', 'json'])
                ->default('string');
            $table->jsonb('value');
            $table->text('description')->nullable();
            // fail-closed: un parámetro nuevo NO se publica salvo que se marque explícitamente
            $table->boolean('is_public')->default(false);
            $table->boolean('is_active')->default(true);
            $table->foreignId('updated_by_id')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete()
                ->cascadeOnUpdate();
            $table->timestampsTz();

            $table->index(['config_group', 'is_active'], 'electoral_configs_config_group_is_active_index');
            $table->index('updated_by_id', 'electoral_configs_updated_by_id_index');
        });

        DB::statement(
            "ALTER TABLE electoral_configs
             ADD CONSTRAINT electoral_configs_key_format
             CHECK (key ~ '^[a-z0-9_]+(\\.[a-z0-9_]+)*$')"
        );

        DB::statement(
            "ALTER TABLE electoral_configs
             ADD CONSTRAINT electoral_configs_value_type
             CHECK (
                 data_type = 'json'
                 OR (data_type IN ('string', 'date') AND jsonb_typeof(value) = 'string')
                 OR (data_type IN ('integer', 'decimal') AND jsonb_typeof(value) = 'number')
                 OR (data_type = 'boolean' AND jsonb_typeof(value) = 'boolean')
             )"
        );

        // La clave que gobierna todas las consultas por período no puede quedar
        // como string libre: un espacio o un guion largo romperían el filtro.
        DB::statement(
            "ALTER TABLE electoral_configs
             ADD CONSTRAINT electoral_configs_period_format
             CHECK (
                 key <> 'process.electoral_period'
                 OR CASE WHEN jsonb_typeof(value) = 'string'
                         THEN (value #>> '{}') ~ '^[0-9]{4}-[0-9]{4}$'
                         ELSE false
                    END
             )"
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('electoral_configs');
    }
};
