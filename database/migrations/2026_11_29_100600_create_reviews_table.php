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
        Schema::create('reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')
                ->constrained('users')
                ->cascadeOnDelete()
                ->cascadeOnUpdate();
            $table->foreignId('candidate_id')
                ->constrained('candidates')
                ->cascadeOnDelete()
                ->cascadeOnUpdate();

            $table->smallInteger('rating');
            $table->string('title', 150)->nullable();
            $table->text('body');

            $table->enum('status', ['pending', 'approved', 'rejected'])->default('pending');
            $table->boolean('flag_spam')->default(false);
            $table->boolean('flag_offensive')->default(false);
            $table->boolean('flag_off_topic')->default(false);
            $table->boolean('flag_personal_data')->default(false);
            $table->boolean('flag_duplicate')->default(false);
            $table->text('moderation_note')->nullable();
            $table->foreignId('moderated_by_id')
                ->nullable()
                ->constrained('users')
                ->restrictOnDelete()
                ->cascadeOnUpdate();
            $table->timestampTz('moderated_at')->nullable();

            $table->integer('helpful_count')->default(0);
            $table->integer('not_helpful_count')->default(0);

            $table->timestampsTz();
            $table->softDeletesTz();

            // `user_id` y `moderated_by_id` necesitan índice propio para el chequeo de FK.
            $table->index('user_id', 'reviews_user_id_index');
            $table->index('moderated_by_id', 'reviews_moderated_by_id_index');
        });

        DB::statement(
            'ALTER TABLE reviews
             ADD CONSTRAINT reviews_rating_range
             CHECK (rating BETWEEN 1 AND 5)'
        );

        DB::statement(
            'ALTER TABLE reviews
             ADD CONSTRAINT reviews_body_min_length
             CHECK (char_length(btrim(body)) >= 10)'
        );

        DB::statement(
            "ALTER TABLE reviews
             ADD CONSTRAINT reviews_rejection_justified
             CHECK (
                 status <> 'rejected'
                 OR flag_spam OR flag_offensive OR flag_off_topic OR flag_personal_data OR flag_duplicate
                 OR moderation_note IS NOT NULL
             )"
        );

        DB::statement(
            "ALTER TABLE reviews
             ADD CONSTRAINT reviews_moderation_timestamp
             CHECK (status = 'pending' OR moderated_at IS NOT NULL)"
        );

        DB::statement(
            'ALTER TABLE reviews
             ADD CONSTRAINT reviews_counters_non_negative
             CHECK (helpful_count >= 0 AND not_helpful_count >= 0)'
        );

        // Nadie modera su propia reseña, y toda reseña moderada tiene moderador.
        DB::statement(
            'ALTER TABLE reviews
             ADD CONSTRAINT reviews_no_self_moderation
             CHECK (moderated_by_id IS NULL OR moderated_by_id <> user_id)'
        );

        DB::statement(
            "ALTER TABLE reviews
             ADD CONSTRAINT reviews_moderation_has_moderator
             CHECK (status = 'pending' OR moderated_by_id IS NOT NULL)"
        );

        // Feed público: sólo reseñas aprobadas y vigentes, orden por fecha descendente.
        DB::statement(
            "CREATE INDEX reviews_candidate_feed_index
             ON reviews (candidate_id, created_at DESC, id)
             WHERE status = 'approved' AND deleted_at IS NULL"
        );

        // Cola de moderación: sólo pendientes y vigentes.
        DB::statement(
            "CREATE INDEX reviews_moderation_queue_index
             ON reviews (created_at, id)
             WHERE status = 'pending' AND deleted_at IS NULL"
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('reviews');
    }
};
