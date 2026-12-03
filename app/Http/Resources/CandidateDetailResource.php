<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Candidate;
use App\Models\CandidateProfile;
use App\Models\Review;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * Detalle de la ficha: lo resumido + perfil público + las últimas reseñas aprobadas.
 *
 * Se expone la trazabilidad del dato público (`source_url`, `source_name`,
 * `last_verified_at`, `is_published`, `consent_given`) para que la app pueda mostrar
 * el botón "Ver fuente oficial". Las notas internas de curación
 * (`verification_sources`, `verification_notes`) nunca salen.
 *
 * @property Candidate $resource
 */
class CandidateDetailResource extends CandidateSummaryResource
{
    /** @param Collection<int, Review> $latestReviews */
    public function __construct(
        Candidate $candidate,
        bool $vedaActive,
        private readonly Collection $latestReviews,
    ) {
        parent::__construct($candidate, $vedaActive);
    }

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            ...parent::toArray($request),
            'profile' => $this->profilePayload(),
            'latest_reviews' => PublicReviewResource::collection($this->latestReviews)->resolve($request),
        ];
    }

    /** @return array<string, mixed>|null */
    private function profilePayload(): ?array
    {
        $profile = $this->resource->relationLoaded('profile') ? $this->resource->profile : null;

        if (! $profile instanceof CandidateProfile) {
            return null;
        }

        return [
            'biography' => $profile->biography,
            'government_plan' => $profile->government_plan,
            'trajectory' => $profile->trajectory,
            'profession' => $profile->profession,
            'education' => $profile->education,
            'social_networks' => (array) ($profile->social_networks ?? []),
            'age' => $profile->age(),
            // Trazabilidad legal del dato (fuente abierta verificable).
            'source_url' => $profile->source_url,
            'source_name' => $profile->source_name,
            'is_published' => $profile->is_published,
            'consent_given' => $profile->consent_given,
            'last_verified_at' => $profile->last_verified_at?->toIso8601String(),
        ];
    }
}
