<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ReviewStatus;
use Database\Factories\ReviewFactory;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class Review extends Model
{
    /** @use HasFactory<ReviewFactory> */
    use HasFactory, SoftDeletes;

    protected $table = 'reviews';

    /**
     * Los campos de moderación y los contadores no son asignables en masa:
     * se escriben sólo con approve(), reject() y markHelpful()/markNotHelpful().
     */
    protected $fillable = [
        'user_id',
        'candidate_id',
        'rating',
        'title',
        'body',
    ];

    /**
     * La identidad del reseñista y las notas internas de moderación nunca se
     * serializan: publicar user_id en una plataforma política expone al autor.
     */
    protected $hidden = [
        'user_id',
        'moderated_by_id',
        'moderation_note',
        'flag_spam',
        'flag_offensive',
        'flag_off_topic',
        'flag_personal_data',
        'flag_duplicate',
        'deleted_at',
    ];

    protected $casts = [
        'user_id' => 'integer',
        'candidate_id' => 'integer',
        'rating' => 'integer',
        'status' => ReviewStatus::class,
        'flag_spam' => 'boolean',
        'flag_offensive' => 'boolean',
        'flag_off_topic' => 'boolean',
        'flag_personal_data' => 'boolean',
        'flag_duplicate' => 'boolean',
        'moderated_by_id' => 'integer',
        'moderated_at' => 'immutable_datetime',
        'helpful_count' => 'integer',
        'not_helpful_count' => 'integer',
    ];

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Candidate, $this> */
    public function candidate(): BelongsTo
    {
        return $this->belongsTo(Candidate::class);
    }

    /** @return BelongsTo<User, $this> */
    public function moderator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'moderated_by_id');
    }

    public function approve(User $moderator): static
    {
        $this->assertModerator($moderator);

        if ($this->status === ReviewStatus::Approved) {
            return $this;
        }

        $this->forceFill([
            'status' => ReviewStatus::Approved,
            'moderated_by_id' => $moderator->getKey(),
            'moderated_at' => now(),
            'moderation_note' => null,
            'flag_spam' => false,
            'flag_offensive' => false,
            'flag_off_topic' => false,
            'flag_personal_data' => false,
            'flag_duplicate' => false,
        ])->save();

        return $this;
    }

    /**
     * @param  array<int, string>  $reasons  claves: spam, offensive, off_topic, personal_data, duplicate
     */
    public function reject(User $moderator, array $reasons = [], ?string $note = null): static
    {
        $this->assertModerator($moderator);

        $note = $note !== null ? (trim($note) ?: null) : null;

        $flags = [
            'flag_spam' => in_array('spam', $reasons, true),
            'flag_offensive' => in_array('offensive', $reasons, true),
            'flag_off_topic' => in_array('off_topic', $reasons, true),
            'flag_personal_data' => in_array('personal_data', $reasons, true),
            'flag_duplicate' => in_array('duplicate', $reasons, true),
        ];

        if ($note === null && ! in_array(true, $flags, true)) {
            throw new \InvalidArgumentException('Una reseña rechazada necesita al menos un motivo o una nota.');
        }

        // Las banderas reflejan el motivo vigente: se resetean antes de aplicar el nuevo.
        $this->forceFill($flags + [
            'moderation_note' => $note,
            'status' => ReviewStatus::Rejected,
            'moderated_by_id' => $moderator->getKey(),
            'moderated_at' => now(),
        ])->save();

        return $this;
    }

    public function markHelpful(): static
    {
        $this->assertVotable();
        $this->increment('helpful_count');

        return $this;
    }

    public function markNotHelpful(): static
    {
        $this->assertVotable();
        $this->increment('not_helpful_count');

        return $this;
    }

    /** Sólo se puede votar una reseña aprobada y no eliminada. */
    private function assertVotable(): void
    {
        if ($this->trashed() || $this->status !== ReviewStatus::Approved) {
            throw new \DomainException('Sólo se puede votar una reseña aprobada y vigente.');
        }
    }

    /** Defensa en profundidad: la moderación exige un usuario con rol habilitado. */
    private function assertModerator(User $moderator): void
    {
        if (! $moderator->canModerate()) {
            throw new AuthorizationException(
                'Se requiere rol de moderador para moderar reseñas.'
            );
        }
    }

    /** @param Builder<Review> $query */
    public function scopeApproved(Builder $query): void
    {
        $query->where('status', ReviewStatus::Approved);
    }

    /** @param Builder<Review> $query */
    public function scopePendingModeration(Builder $query): void
    {
        $query->where('status', ReviewStatus::Pending);
    }
}
