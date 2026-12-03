<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Candidate;
use App\Models\Department;
use App\Models\Municipality;
use App\Models\PoliticalParty;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Ficha resumida de una candidatura para el listado.
 *
 * El rating civil sólo se publica fuera de la veda electoral; las reseñas en sí
 * siguen existiendo (por eso `reviews_count` no se oculta).
 *
 * @property Candidate $resource
 */
class CandidateSummaryResource extends JsonResource
{
    public function __construct(Candidate $candidate, private readonly bool $vedaActive = false)
    {
        parent::__construct($candidate);
    }

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $candidate = $this->resource;

        return [
            'id' => $candidate->getKey(),
            'slug' => $candidate->slug,
            'full_name' => $candidate->full_name,
            'ballot_name' => $candidate->ballot_name,
            'office' => $candidate->office->value,
            'office_label' => $candidate->office->label(),
            'electoral_period' => $candidate->electoral_period,
            // Estado de la candidatura: la app puede etiquetar precandidaturas.
            'status' => $candidate->status?->value,
            'status_label' => $candidate->status?->label(),
            'party' => $this->partyPayload($candidate),
            'department' => $this->geoPayload(
                $candidate->relationLoaded('department') ? $candidate->department : null
            ),
            'municipality' => $this->geoPayload(
                $candidate->relationLoaded('municipality') ? $candidate->municipality : null
            ),
            'rating' => $this->ratingPayload($candidate),
            'reviews_count' => $this->approvedReviewsCount($candidate),
            'veda' => $this->vedaActive,
        ];
    }

    /** @return array{id: int, name: string, acronym: string, color_hex: string|null}|null */
    private function partyPayload(Candidate $candidate): ?array
    {
        $party = $candidate->relationLoaded('party') ? $candidate->party : null;

        if (! $party instanceof PoliticalParty) {
            return null;
        }

        return [
            'id' => $party->getKey(),
            'name' => $party->name,
            'acronym' => $party->acronym,
            'color_hex' => $party->color_hex,
        ];
    }

    /** @return array{id: int, name: string, slug: string}|null */
    private function geoPayload(Department|Municipality|null $model): ?array
    {
        if ($model === null) {
            return null;
        }

        return [
            'id' => $model->getKey(),
            'name' => $model->name,
            'slug' => $model->slug,
        ];
    }

    /** @return array{average: float|null, count: int} */
    private function ratingPayload(Candidate $candidate): array
    {
        if ($this->vedaActive) {
            return ['average' => null, 'count' => 0];
        }

        $average = $candidate->getAttribute('approved_rating_average');

        return [
            'average' => $average === null ? null : round((float) $average, 2),
            'count' => $this->approvedReviewsCount($candidate),
        ];
    }

    private function approvedReviewsCount(Candidate $candidate): int
    {
        return (int) $candidate->getAttribute('approved_reviews_count');
    }
}
