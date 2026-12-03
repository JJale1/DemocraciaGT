<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Trazabilidad operativa de las importaciones: una fila por ejecución (batch) y
 * una por incidencia (log), sin abortar el proceso por una fila defectuosa.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('import_batches', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('command', 100);
            $table->string('file', 500);
            $table->string('source_name', 100)->nullable();
            $table->boolean('dry_run')->default(false);
            $table->jsonb('totals')->default('{}');
            $table->timestampsTz();
        });

        Schema::create('import_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('import_batch_id')
                ->constrained('import_batches')
                ->cascadeOnDelete()
                ->cascadeOnUpdate();
            $table->unsignedInteger('row_number')->nullable();
            $table->enum('level', ['info', 'warning', 'error'])->default('info');
            $table->text('message');
            $table->jsonb('payload')->nullable();
            $table->timestampsTz();

            $table->index(['import_batch_id', 'level'], 'import_logs_batch_level_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('import_logs');
        Schema::dropIfExists('import_batches');
    }
};
