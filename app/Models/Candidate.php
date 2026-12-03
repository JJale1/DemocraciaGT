<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\CandidateOffice;
use App\Enums\CandidateRole;
use App\Enums\CandidateStatus;
use Database\Factories\CandidateFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Candidate extends Model
{
    /** @use HasFactory<CandidateFactory> */
    use HasFactory, SoftDeletes;

    protected $table = 'candidates';

    /**
     * `status` queda fuera a propósito: sólo se modifica con transitionStatus()
     * para que no pueda alterarse por mass assignment desde una petición HTTP.
     */
    protected $fillable = [
        'political_party_id',
        'department_id',
        'municipality_id',
        'office',
        'candidate_role',
        'titular_candidate_id',
        'full_name',
        'ballot_name',
        'slug',
        'ballot_number',
        'list_position',
        'electoral_period',
    ];

    /**
     * Espejo del DEFAULT de la base: `status` no es fillable, pero la instancia
     * recién creada debe conocer su estado sin recargar el modelo.
     */
    protected $attributes = [
        'status' => 'precandidate',
        'candidate_role' => 'titular',
    ];

    protected $casts = [
        'political_party_id' => 'integer',
        'department_id' => 'integer',
        'municipality_id' => 'integer',
        'titular_candidate_id' => 'integer',
        'office' => CandidateOffice::class,
        'candidate_role' => CandidateRole::class,
        'status' => CandidateStatus::class,
        'ballot_number' => 'integer',
        'list_position' => 'integer',
    ];

    /** @return BelongsTo<PoliticalParty, $this> */
    public function party(): BelongsTo
    {
        return $this->belongsTo(PoliticalParty::class, 'political_party_id');
    }

    /** @return BelongsTo<Department, $this> */
    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    /** @return BelongsTo<Municipality, $this> */
    public function municipality(): BelongsTo
    {
        return $this->belongsTo(Municipality::class);
    }

    /** @return HasOne<CandidateProfile, $this> */
    public function profile(): HasOne
    {
        return $this->hasOne(CandidateProfile::class);
    }

    /** @return HasMany<Review, $this> */
    public function reviews(): HasMany
    {
        return $this->hasMany(Review::class);
    }

    /** Lado suplente → titular (la FK vive en la fila del suplente). @return BelongsTo<Candidate, $this> */
    public function titular(): BelongsTo
    {
        return $this->belongsTo(self::class, 'titular_candidate_id');
    }

    /** Lado titular → suplente único (garantizado por índice único parcial). @return HasOne<Candidate, $this> */
    public function suplente(): HasOne
    {
        return $this->hasOne(self::class, 'titular_candidate_id');
    }

    /**
     * Transiciones permitidas del calendario electoral. Los estados `withdrawn`,
     * `disqualified` y `elected` son terminales.
     *
     * @var array<string, list<CandidateStatus>>
     */
    private const ALLOWED_TRANSITIONS = [
        'precandidate' => [CandidateStatus::Inscribed, CandidateStatus::Withdrawn],
        'inscribed' => [CandidateStatus::Withdrawn, CandidateStatus::Disqualified, CandidateStatus::Elected],
        'withdrawn' => [],
        'disqualified' => [],
        'elected' => [],
    ];

    /** Cambio de estado controlado (única vía de escritura de `status`). */
    public function transitionStatus(CandidateStatus $status): static
    {
        $from = $this->status ?? CandidateStatus::Precandidate;

        if ($from === $status) {
            return $this;
        }

        if (! in_array($status, self::ALLOWED_TRANSITIONS[$from->value] ?? [], true)) {
            throw new \DomainException("Transición de candidatura no permitida: {$from->value} → {$status->value}.");
        }

        $this->forceFill(['status' => $status])->save();

        return $this;
    }

    /** @param Builder<Candidate> $query */
    public function scopeForPeriod(Builder $query, string $period): void
    {
        $query->where('electoral_period', $period);
    }

    /** @param Builder<Candidate> $query */
    public function scopeInscribed(Builder $query): void
    {
        $query->where('status', CandidateStatus::Inscribed);
    }

    /** @param Builder<Candidate> $query */
    public function scopeOfOffice(Builder $query, CandidateOffice $office): void
    {
        $query->where('office', $office);
    }
}
