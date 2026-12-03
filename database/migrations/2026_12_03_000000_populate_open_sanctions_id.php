<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Use PDO directly via the database connection
        $pdo = Schema::getConnection()->getPdo();
        
        $stmt = $pdo->query("
            SELECT id, slug 
            FROM candidates 
            WHERE open_sanctions_id IS NULL AND slug IS NOT NULL
        ");
        
        $candidates = $stmt->fetchAll(\PDO::FETCH_OBJ);
        
        $updateStmt = $pdo->prepare("UPDATE candidates SET open_sanctions_id = ? WHERE id = ?");
        
        foreach ($candidates as $candidate) {
            $slug = $candidate->slug;
            // Extract the part after the last hyphen
            $parts = explode('-', $slug);
            $openSanctionsId = $parts[array_key_last($parts)];
            
            // Validate it looks like an OpenSanctions ID (starts with NK- or similar pattern)
            // OpenSanctions IDs typically start with NK- followed by alphanumeric
            if (preg_match('/^NK-[A-Za-z0-9]+$/', $openSanctionsId)) {
                $stmt = $pdo->prepare("UPDATE candidates SET open_sanctions_id = ? WHERE id = ?");
                $stmt->execute([$openSanctionsId, $candidate->id]);
            }
        }
    }

    public function down(): void
    {
        $pdo = Schema::getConnection()->getPdo();
        $pdo->exec("UPDATE candidates SET open_sanctions_id = NULL WHERE open_sanctions_id IS NOT NULL");
    }
};
