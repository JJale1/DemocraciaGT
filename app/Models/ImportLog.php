<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Incidencia de una fila durante la importación (el proceso nunca se aborta por una fila).
 */
class ImportLog extends Model
{
    protected $table = 'import_logs';

    protected $fillable = [
        'import_batch_id',
        'row_number',
        'level',
        'message',
        'payload',
    ];

    protected $casts = [
        'row_number' => 'integer',
        'payload' => 'array',
    ];

    /** @return BelongsTo<ImportBatch, $this> */
    public function batch(): BelongsTo
    {
        return $this->belongsTo(ImportBatch::class, 'import_batch_id');
    }
}
