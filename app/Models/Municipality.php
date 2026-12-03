<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\MunicipalityFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Municipality extends Model
{
    /** @use HasFactory<MunicipalityFactory> */
    use HasFactory, SoftDeletes;

    protected $table = 'municipalities';

    protected $fillable = [
        'department_id',
        'name',
        'ine_code',
        'slug',
        'sort_order',
        'latitude',
        'longitude',
        'is_active',
    ];

    protected $casts = [
        'department_id' => 'integer',
        'sort_order' => 'integer',
        'latitude' => 'decimal:7',
        'longitude' => 'decimal:7',
        'is_active' => 'boolean',
    ];

    /** @return BelongsTo<Department, $this> */
    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    /** @return HasMany<Candidate, $this> */
    public function candidates(): HasMany
    {
        return $this->hasMany(Candidate::class);
    }

    /** @param Builder<Municipality> $query */
    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }
}
