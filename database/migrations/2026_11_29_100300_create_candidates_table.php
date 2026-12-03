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
        Schema::create('candidates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('political_party_id')
                ->nullable()
                ->constrained('political_parties')
                ->restrictOnDelete()
                ->cascadeOnUpdate();
            $table->foreignId('department_id')
                ->nullable()
                ->constrained('departments')
                ->restrictOnDelete()
                ->cascadeOnUpdate();
            $table->foreignId('municipality_id')
                ->nullable()
                ->constrained('municipalities')
                ->restrictOnDelete()
                ->cascadeOnUpdate();

            $table->enum('office', [
                'presidente',
                'vicepresidente',
                'diputado_distrital',
                'diputado_lista_nacional',
                'alcalde',
                'sindico',
                'concejal',
            ]);
            $table->enum('candidate_role', ['titular', 'suplente'])->default('titular');
            $table->unsignedBigInteger('titular_candidate_id')->nullable();

            $table->string('full_name', 200);
            $table->string('ballot_name', 120)->nullable();
            $table->string('slug', 220);
            $table->smallInteger('ballot_number')->nullable();
            $table->smallInteger('list_position')->nullable();
            $table->string('electoral_period', 9);
            $table->enum('status', ['precandidate', 'inscribed', 'withdrawn', 'disqualified', 'elected'])
                ->default('precandidate');

            $table->timestampsTz();
            $table->softDeletesTz();

            $table->index(['status', 'electoral_period'], 'candidates_status_electoral_period_index');
            $table->index(['office', 'electoral_period', 'status'], 'candidates_office_electoral_period_status_index');
            $table->index(['department_id', 'office', 'status'], 'candidates_department_id_office_status_index');
            $table->index('political_party_id', 'candidates_political_party_id_index');
            // Un solo índice para las dos FK de geografía (municipio → departamento).
            $table->index(['municipality_id', 'department_id'], 'candidates_municipality_department_index');
        });

        DB::statement(
            'CREATE UNIQUE INDEX candidates_slug_unique
             ON candidates (slug) WHERE deleted_at IS NULL'
        );

        // El municipio debe pertenecer al departamento declarado (MATCH SIMPLE:
        // se omite cuando municipality_id es NULL, p. ej. candidatura nacional).
        DB::statement(
            'ALTER TABLE candidates
             ADD CONSTRAINT candidates_municipality_department_foreign
             FOREIGN KEY (municipality_id, department_id)
             REFERENCES municipalities (id, department_id)
             ON DELETE RESTRICT ON UPDATE RESTRICT'
        );

        DB::statement(
            "ALTER TABLE candidates
             ADD CONSTRAINT candidates_geo_matches_office
             CHECK (
                 (office IN ('presidente', 'vicepresidente', 'diputado_lista_nacional')
                     AND department_id IS NULL AND municipality_id IS NULL)
                 OR (office = 'diputado_distrital'
                     AND department_id IS NOT NULL AND municipality_id IS NULL)
                 OR (office IN ('alcalde', 'sindico', 'concejal')
                     AND department_id IS NOT NULL AND municipality_id IS NOT NULL)
             )"
        );

        // Un único CHECK con CASE: garantiza evaluación perezosa del cast, de modo
        // que un período mal formado produce 23514 (constraint) y no 22P02 (cast).
        DB::statement(
            "ALTER TABLE candidates
             ADD CONSTRAINT candidates_electoral_period_valid
             CHECK (
                 CASE WHEN electoral_period ~ '^[0-9]{4}-[0-9]{4}$'
                      THEN (right(electoral_period, 4)::int - left(electoral_period, 4)::int) = 4
                      ELSE false
                 END
             )"
        );

        DB::statement(
            'ALTER TABLE candidates
             ADD CONSTRAINT candidates_ballot_number_positive
             CHECK (ballot_number IS NULL OR ballot_number > 0)'
        );

        DB::statement(
            'ALTER TABLE candidates
             ADD CONSTRAINT candidates_list_position_positive
             CHECK (list_position IS NULL OR list_position >= 1)'
        );

        // Dos candidaturas no pueden ocupar la misma casilla de la misma lista.
        // NOTA: `ballot_number` no se restringe por unicidad porque los cargos
        // plurinominales (concejales, diputados) comparten número de papeleta y se
        // distinguen por `list_position`.
        DB::statement(
            // NULLS NOT DISTINCT (PostgreSQL 15+): las candidaturas nacionales y
            // distritales tienen municipality_id NULL y aun así deben compararse.
            "CREATE UNIQUE INDEX candidates_list_position_unique
             ON candidates (
                 electoral_period, office, political_party_id,
                 department_id, municipality_id, list_position
             ) NULLS NOT DISTINCT
             WHERE deleted_at IS NULL
               AND list_position IS NOT NULL
               AND candidate_role = 'titular'"
        );
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS candidates_slug_unique');
        DB::statement('DROP INDEX IF EXISTS candidates_list_position_unique');
        Schema::dropIfExists('candidates');
    }
};
