<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Ejecución de una importación (trazabilidad operativa).
 */
class ImportBatch extends Model
{
    protected $table = 'import_batches';

    protected $fillable = [
        'uuid',
        'command',
        'file',
        'source_name',
        'dry_run',
        'totals',
    ];

    protected $casts = [
        'dry_run' => 'boolean',
        'totals' => 'array',
    ];

    /** @return HasMany<ImportLog, $this> */
    public function logs(): HasMany
    {
        return $this->hasMany(ImportLog::class);
    }
}
