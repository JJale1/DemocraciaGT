<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\DepartmentFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Departamento de Guatemala (22 en total).
 *
 * @property int $id
 * @property string $name
 * @property string $iso_code
 * @property string|null $ine_code
 * @property string $slug
 */
class Department extends Model
{
    /** @use HasFactory<DepartmentFactory> */
    use HasFactory, SoftDeletes;

    protected $table = 'departments';

    protected $fillable = [
        'name',
        'iso_code',
        'ine_code',
        'slug',
        'sort_order',
        'latitude',
        'longitude',
        'is_active',
    ];

    protected $casts = [
        'sort_order' => 'integer',
        'latitude' => 'decimal:7',
        'longitude' => 'decimal:7',
        'is_active' => 'boolean',
    ];

    /** @return HasMany<Municipality, $this> */
    public function municipalities(): HasMany
    {
        return $this->hasMany(Municipality::class);
    }

    /** @return HasMany<Candidate, $this> */
    public function candidates(): HasMany
    {
        return $this->hasMany(Candidate::class);
    }

    /** @param Builder<Department> $query */
    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }
}
