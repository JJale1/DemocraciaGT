<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Trazabilidad legal del dato público (escudo legal), parte 2.
 *
 * `verification_notes` → notas internas del equipo de curación: **jamás** salen
 *                        por la API (sólo sirven para auditoría interna).
 * `is_active`           → el perfil corresponde a alguien que ejerce el cargo hoy
 *                        (p. ej. los diputados en funciones importados de
 *                        OpenSanctions). Se separa de `is_published`, que sólo
 *                        dice si el perfil se muestra en la app.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('candidate_profiles', function (Blueprint $table): void {
            $table->text('verification_notes')->nullable()->after('last_verified_at');
            $table->boolean('is_active')->default(true)->after('consent_given');
        });
    }

    public function down(): void
    {
        Schema::table('candidate_profiles', function (Blueprint $table): void {
            $table->dropColumn(['verification_notes', 'is_active']);
        });
    }
};
