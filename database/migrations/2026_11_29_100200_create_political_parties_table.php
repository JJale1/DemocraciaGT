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
        Schema::create('political_parties', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150);
            $table->string('acronym', 20);
            $table->string('color_hex', 7)->nullable();
            $table->string('logo_path', 255)->nullable();
            $table->string('website', 255)->nullable();
            $table->string('ideology', 150)->nullable();
            $table->enum('scope', ['national', 'departmental', 'municipal'])->default('national');
            $table->boolean('is_active')->default(true);
            $table->date('founded_on')->nullable();
            $table->date('dissolved_on')->nullable();
            $table->text('description')->nullable();
            $table->timestampsTz();
            $table->softDeletesTz();

            $table->index(['is_active', 'scope'], 'political_parties_is_active_scope_index');
        });

        DB::statement(
            'CREATE UNIQUE INDEX political_parties_name_unique
             ON political_parties (name) WHERE deleted_at IS NULL'
        );

        DB::statement(
            'CREATE UNIQUE INDEX political_parties_acronym_unique
             ON political_parties (acronym) WHERE deleted_at IS NULL'
        );

        DB::statement(
            "ALTER TABLE political_parties
             ADD CONSTRAINT political_parties_color_hex_format
             CHECK (color_hex IS NULL OR color_hex ~ '^#[0-9A-Fa-f]{6}$')"
        );

        DB::statement(
            'ALTER TABLE political_parties
             ADD CONSTRAINT political_parties_dissolved_after_founded
             CHECK (dissolved_on IS NULL OR founded_on IS NULL OR dissolved_on >= founded_on)'
        );
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS political_parties_name_unique');
        DB::statement('DROP INDEX IF EXISTS political_parties_acronym_unique');
        Schema::dropIfExists('political_parties');
    }
};
