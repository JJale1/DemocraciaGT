<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Trazabilidad legal del dato público.
 *
 * `source_url`      → de dónde salió el dato (enlace a la fuente oficial verificable).
 * `last_verified_at` → ya existía; se usa como fecha de la última verificación.
 * `is_published`    → el perfil es publicable (datos de interés público importados).
 * `consent_given`   → el consentimiento no es del candidato: el dato ya es público,
 *                     por eso se marca `true` al importarlo desde fuentes abiertas.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('candidate_profiles', function (Blueprint $table): void {
            $table->string('source_url', 500)->nullable()->after('plan_url');
            $table->string('source_name', 100)->nullable()->after('source_url');
            $table->boolean('is_published')->default(false)->after('source_name');
            $table->boolean('consent_given')->default(false)->after('is_published');

            $table->index('is_published', 'candidate_profiles_is_published_index');
        });

        // Los perfiles que ya existían sí se estaban mostrando: se marcan como publicados
        // para no romper fichas visibles al aplicar la migración.
        DB::table('candidate_profiles')->update([
            'is_published' => true,
            'consent_given' => true,
        ]);
    }

    public function down(): void
    {
        Schema::table('candidate_profiles', function (Blueprint $table): void {
            $table->dropIndex('candidate_profiles_is_published_index');
            $table->dropColumn(['source_url', 'source_name', 'is_published', 'consent_given']);
        });
    }
};
