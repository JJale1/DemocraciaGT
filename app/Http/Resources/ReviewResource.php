<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Candidate;
use App\Models\Review;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Reseña vista por su propio autor: incluye el estado de moderación, que es lo
 * que permite a la app explicar por qué una reseña aún no aparece en la ficha.
 *
 * @property Review $resource
 */
class ReviewResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $review = $this->resource;
        $candidate = $review->relationLoaded('candidate') ? $review->candidate : null;

        return [
            'id' => $review->getKey(),
            'rating' => $review->rating,
            'title' => $review->title,
            'body' => $review->body,
            'status' => $review->status?->value,
            'created_at' => $review->created_at?->toIso8601String(),
            'candidate' => $candidate instanceof Candidate ? [
                'id' => $candidate->getKey(),
                'slug' => $candidate->slug,
                'full_name' => $candidate->full_name,
            ] : null,
        ];
    }
}
