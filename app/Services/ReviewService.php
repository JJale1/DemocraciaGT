<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Review;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Validation\ValidationException;

/**
 * Alta y consulta de reseñas ciudadanas.
 *
 * La regla "una reseña vigente por usuario y candidato" la garantiza un índice
 * único parcial en PostgreSQL; aquí se comprueba antes para devolver un 422 claro
 * y se traduce la violación del índice (carrera entre dos peticiones) al mismo 422.
 */
final class ReviewService
{
    private const DUPLICATE_MESSAGE = 'Ya has publicado una reseña para este candidato.';

    /**
     * @param  array{candidate_id: int|string, rating: int|string, title?: string|null, body: string}  $data
     */
    public function createFor(User $user, array $data): Review
    {
        $candidateId = (int) $data['candidate_id'];

        if ($this->hasActiveReview($user, $candidateId)) {
            throw $this->duplicate();
        }

        try {
            $review = Review::query()->create([
                'user_id' => $user->getKey(),
                'candidate_id' => $candidateId,
                'rating' => (int) $data['rating'],
                'title' => $this->normalizeTitle($data['title'] ?? null),
                'body' => trim((string) $data['body']),
            ]);
        } catch (QueryException $exception) {
            if ($this->isDuplicateReview($exception)) {
                throw $this->duplicate();
            }

            throw $exception;
        }

        // `status` lo pone la base (pending) y no es asignable en masa: se recarga
        // para que la respuesta refleje el estado real sin abrir mass assignment.
        return $review->refresh()->load('candidate');
    }

    /** @return LengthAwarePaginator<int, Review> */
    public function paginateFor(User $user, int $perPage, ?int $page = null): LengthAwarePaginator
    {
        return Review::query()
            ->where('user_id', $user->getKey())
            ->with('candidate')
            ->latest()
            ->paginate(perPage: $perPage, page: $page);
    }

    private function hasActiveReview(User $user, int $candidateId): bool
    {
        return Review::query()
            ->where('user_id', $user->getKey())
            ->where('candidate_id', $candidateId)
            ->exists();
    }

    private function normalizeTitle(?string $title): ?string
    {
        $title = trim((string) $title);

        return $title === '' ? null : $title;
    }

    private function duplicate(): ValidationException
    {
        return ValidationException::withMessages([
            'candidate_id' => self::DUPLICATE_MESSAGE,
        ]);
    }

    /** Código SQLSTATE 23505 sobre el índice único parcial de reseñas vigentes. */
    private function isDuplicateReview(QueryException $exception): bool
    {
        return (string) $exception->getCode() === '23505'
            && str_contains($exception->getMessage(), 'reviews_user_candidate_unique');
    }
}
