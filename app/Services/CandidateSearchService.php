<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\CandidateStatus;
use App\Models\Candidate;
use App\Models\Review;
use App\Support\Pagination;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

/**
 * Consultas de candidaturas para la API. El rating se agrega sólo sobre reseñas
 * aprobadas (`reviews.approved()`), nunca sobre el total de reseñas.
 */
final class CandidateSearchService
{
    public const LATEST_REVIEWS_LIMIT = 3;

    /**
     * @param  array{search?: string|null, department_id?: int|string|null, office?: string|null, party_id?: int|string|null, period?: string|null, per_page?: int|string|null, page?: int|string|null}  $filters
     * @return LengthAwarePaginator<int, Candidate>
     */
    public function paginate(array $filters): LengthAwarePaginator
    {
        $query = $this->baseQuery();

        $this->applyFilters($query, $filters);

        return $query
            ->orderBy('full_name')
            ->orderBy('id')
            ->paginate(
                perPage: $this->perPage($filters),
                page: isset($filters['page']) ? (int) $filters['page'] : null,
            );
    }

    public function findDetailBySlug(string $slug): Candidate
    {
        $candidate = $this->baseQuery()
            ->with('profile')
            ->where('slug', $slug)
            ->first();

        if ($candidate === null) {
            throw (new ModelNotFoundException)->setModel(Candidate::class, [$slug]);
        }

        return $candidate;
    }

    /** @return Collection<int, Review> */
    public function latestReviews(Candidate $candidate): Collection
    {
        return $candidate->reviews()
            ->approved()
            ->with('user')
            ->latest()
            ->limit(self::LATEST_REVIEWS_LIMIT)
            ->get();
    }

    /** @return Builder<Candidate> */
    private function baseQuery(): Builder
    {
        return Candidate::query()
            // Las candidaturas retiradas o descalificadas no son información pública
            // vigente; las precandidaturas sí se publican (ya son de conocimiento público).
            ->whereNotIn('status', [
                CandidateStatus::Withdrawn->value,
                CandidateStatus::Disqualified->value,
            ])
            ->with(['party', 'department', 'municipality'])
            ->withAvg(['reviews as approved_rating_average' => fn (Builder $query) => $query->approved()], 'rating')
            ->withCount(['reviews as approved_reviews_count' => fn (Builder $query) => $query->approved()]);
    }

    /** @param Builder<Candidate> $query */
    private function applyFilters(Builder $query, array $filters): void
    {
        $search = trim((string) ($filters['search'] ?? ''));

        if ($search !== '') {
            $term = '%'.$this->escapeLike($search).'%';

            $query->where(function (Builder $nested) use ($term): void {
                $nested->where('full_name', 'ilike', $term)
                    ->orWhere('ballot_name', 'ilike', $term)
                    ->orWhereHas('party', function (Builder $party) use ($term): void {
                        $party->where('name', 'ilike', $term)
                            ->orWhere('acronym', 'ilike', $term);
                    });
            });
        }

        if (! empty($filters['department_id'])) {
            $query->where('department_id', (int) $filters['department_id']);
        }

        if (! empty($filters['office'])) {
            $query->where('office', (string) $filters['office']);
        }

        if (! empty($filters['party_id'])) {
            $query->where('political_party_id', (int) $filters['party_id']);
        }

        if (! empty($filters['period'])) {
            $query->where('electoral_period', (string) $filters['period']);
        }
    }

    /** @param array{per_page?: int|string|null} $filters */
    private function perPage(array $filters): int
    {
        $perPage = isset($filters['per_page']) ? (int) $filters['per_page'] : Pagination::DEFAULT_PER_PAGE;

        return max(1, min($perPage, Pagination::MAX_PER_PAGE));
    }

    /**
     * Escapa los comodines de LIKE/ILIKE para que un `%` del usuario se busque
     * literalmente y no como comodín (evita patrones accidentales o costosos).
     */
    private function escapeLike(string $value): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $value);
    }
}
