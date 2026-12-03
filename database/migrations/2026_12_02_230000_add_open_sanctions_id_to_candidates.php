<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('candidates', function (Blueprint $table): void {
            $table->string('open_sanctions_id', 50)->nullable()->unique()->after('id');
            $table->index('open_sanctions_id', 'candidates_open_sanctions_id_index');
        });
    }

    public function down(): void
    {
        Schema::table('candidates', function (Blueprint $table): void {
            $table->dropIndex('candidates_open_sanctions_id_index');
            $table->dropColumn('open_sanctions_id');
        });
    }
};
