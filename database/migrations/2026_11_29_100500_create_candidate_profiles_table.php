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
        Schema::create('candidate_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('candidate_id')
                ->unique()
                ->constrained('candidates')
                ->cascadeOnDelete()
                ->cascadeOnUpdate();

            $table->text('biography')->nullable();
            $table->text('government_plan')->nullable();
            $table->string('plan_url', 255)->nullable();
            $table->date('birth_date')->nullable();
            $table->smallInteger('declared_age')->nullable();
            $table->text('education')->nullable();
            $table->string('profession', 150)->nullable();
            $table->text('trajectory')->nullable();
            $table->jsonb('social_networks')->default('{}');
            $table->string('photo_path', 255)->nullable();
            $table->jsonb('verification_sources')->default('[]');
            $table->timestampTz('last_verified_at')->nullable();
            $table->timestampsTz();
        });

        DB::statement(
            'ALTER TABLE candidate_profiles
             ADD CONSTRAINT candidate_profiles_declared_age_range
             CHECK (declared_age IS NULL OR declared_age BETWEEN 18 AND 120)'
        );

        DB::statement(
            "ALTER TABLE candidate_profiles
             ADD CONSTRAINT candidate_profiles_birth_date_plausible
             CHECK (birth_date IS NULL OR birth_date > DATE '1900-01-01')"
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('candidate_profiles');
    }
};
