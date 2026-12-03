<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Enriquecimiento del catálogo de partidos con el perfil oficial (TSE) obtenido
 * a través de la herramienta `party_profile` del servidor MCP de datosmcp.
 *
 * Campos derivados del perfil oficial ( sólo se rellenan si la fuente los trae ):
 *
 * `tse_status`         → estado en el TSE (vigente, cancelado, en proceso…).
 * `tse_register_number`→ número de registro/partida del partido en el TSE.
 * `secretary_general`  → secretaría general declarada en el registro.
 * `headquarters`       → domicilio / sede declarado en el registro.
 * `source_url`         → enlace a la fuente oficial del perfil.
 * `profile_payload`    → respuesta cruda del MCP, para auditoría y reproceso.
 * `last_verified_at`   → cuándo se contrastó por última vez contra la fuente.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('political_parties', function (Blueprint $table): void {
            $table->string('tse_status', 60)->nullable()->after('description');
            $table->string('tse_register_number', 60)->nullable()->after('tse_status');
            $table->string('secretary_general', 150)->nullable()->after('tse_register_number');
            $table->string('headquarters', 255)->nullable()->after('secretary_general');
            $table->string('source_url', 500)->nullable()->after('headquarters');
            $table->jsonb('profile_payload')->nullable()->after('source_url');
            $table->timestampTz('last_verified_at')->nullable()->after('profile_payload');
        });
    }

    public function down(): void
    {
        Schema::table('political_parties', function (Blueprint $table): void {
            $table->dropColumn([
                'tse_status',
                'tse_register_number',
                'secretary_general',
                'headquarters',
                'source_url',
                'profile_payload',
                'last_verified_at',
            ]);
        });
    }
};
