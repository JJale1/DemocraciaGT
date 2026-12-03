<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\PartyScope;
use Database\Factories\PoliticalPartyFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class PoliticalParty extends Model
{
    /** @use HasFactory<PoliticalPartyFactory> */
    use HasFactory, SoftDeletes;

    protected $table = 'political_parties';

    protected $fillable = [
        'name',
        'acronym',
        'color_hex',
        'logo_path',
        'website',
        'ideology',
        'scope',
        'is_active',
        'founded_on',
        'dissolved_on',
        'description',
        'tse_status',
        'tse_register_number',
        'secretary_general',
        'headquarters',
        'source_url',
        'profile_payload',
        'last_verified_at',
    ];

    protected $casts = [
        'scope' => PartyScope::class,
        'is_active' => 'boolean',
        'founded_on' => 'date',
        'dissolved_on' => 'date',
        'profile_payload' => 'array',
        'last_verified_at' => 'datetime',
    ];

    /** @return HasMany<Candidate, $this> */
    public function candidates(): HasMany
    {
        return $this->hasMany(Candidate::class);
    }

    /** @param Builder<PoliticalParty> $query */
    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }
}
