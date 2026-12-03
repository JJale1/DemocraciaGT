<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Review;
use App\Support\AnonymousAuthor;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Reseña publicada en una ficha. El autor se anonimiza: nunca viaja su id, su
 * nombre completo ni su correo.
 *
 * @property Review $resource
 */
class PublicReviewResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $review = $this->resource;
        $author = $review->relationLoaded('user') ? $review->user : null;

        return [
            'id' => $review->getKey(),
            'author_name' => AnonymousAuthor::nameFor($author?->name),
            'rating' => $review->rating,
            'title' => $review->title,
            'body' => $review->body,
            'created_at' => $review->created_at?->toIso8601String(),
        ];
    }
}
