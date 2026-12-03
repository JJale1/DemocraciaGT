<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * La moderación de reseñas ciudadanas exige un rol explícito: sin él, cualquier
 * usuario autenticado podría aprobar su propia reseña o rechazar la de un rival.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // `after()` es no-op en PostgreSQL: el orden físico de columnas no se controla.
            $table->enum('role', ['citizen', 'moderator', 'admin'])->default('citizen');

            $table->index('role', 'users_role_index');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // PostgreSQL elimina el índice dependiente junto con la columna.
            $table->dropColumn('role');
        });
    }
};
