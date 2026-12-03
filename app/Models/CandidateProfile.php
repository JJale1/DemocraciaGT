<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\CandidateProfileFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CandidateProfile extends Model
{
    /** @use HasFactory<CandidateProfileFactory> */
    use HasFactory;

    protected $table = 'candidate_profiles';

    protected $fillable = [
        'candidate_id',
        'biography',
        'government_plan',
        'plan_url',
        'birth_date',
        'declared_age',
        'education',
        'profession',
        'trajectory',
        'social_networks',
        'photo_path',
        'verification_sources',
        'verification_notes',
        'last_verified_at',
        'source_url',
        'source_name',
        'is_published',
        'consent_given',
        'is_active',
    ];

    /**
     * Los metadatos de verificación son internos: exponerlos permitiría que la UI
     * muestre un sello de "verificado" sobre datos no comprobados. `verification_notes`
     * es literalmente el cuaderno de curación del equipo y nunca sale de la API
     * (`source_url`/`last_verified_at` sí, son la trazabilidad pública del dato).
     */
    protected $hidden = [
        'verification_sources',
        'verification_notes',
        'last_verified_at',
        'source_url',
        'source_name',
        'is_published',
        'consent_given',
    ];

    protected $casts = [
        'candidate_id' => 'integer',
        'birth_date' => 'date',
        'declared_age' => 'integer',
        'social_networks' => 'array',
        'verification_sources' => 'array',
        'last_verified_at' => 'datetime',
        'is_published' => 'boolean',
        'consent_given' => 'boolean',
        'is_active' => 'boolean',
    ];

    /** @return BelongsTo<Candidate, $this> */
    public function candidate(): BelongsTo
    {
        return $this->belongsTo(Candidate::class);
    }

    /**
     * Marca el perfil como publicado con su trazabilidad legal: datos de interés
     * público extraídos de una fuente abierta (no autogestionados por el candidato).
     */
    public function publishFrom(?string $sourceUrl, ?string $sourceName = null): static
    {
        $this->forceFill([
            'source_url' => $sourceUrl,
            'source_name' => $sourceName,
            'is_published' => true,
            'consent_given' => true,
            'last_verified_at' => now(),
        ])->save();

        return $this;
    }

    /** Edad calculada desde la fecha de nacimiento (la declarada es sólo un snapshot). */
    public function age(): ?int
    {
        return $this->birth_date?->age;
    }
}
