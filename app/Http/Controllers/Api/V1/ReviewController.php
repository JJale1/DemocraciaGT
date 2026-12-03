<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Requests\Review\ReviewIndexRequest;
use App\Http\Requests\Review\StoreReviewRequest;
use App\Http\Resources\ReviewResource;
use App\Models\Review;
use App\Services\ReviewService;
use App\Support\Pagination;
use Illuminate\Http\JsonResponse;

final class ReviewController extends ApiController
{
    public function __construct(private readonly ReviewService $reviews) {}

    /** Reseñas del ciudadano autenticado, con su estado de moderación. */
    public function index(ReviewIndexRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $paginator = $this->reviews->paginateFor(
            $this->authenticatedUser($request),
            (int) ($validated['per_page'] ?? Pagination::DEFAULT_PER_PAGE),
            isset($validated['page']) ? (int) $validated['page'] : null,
        );

        $data = collect($paginator->items())
            ->map(fn (Review $review): array => (new ReviewResource($review))->resolve($request))
            ->all();

        return $this->paginated($paginator, $data);
    }

    public function store(StoreReviewRequest $request): JsonResponse
    {
        $review = $this->reviews->createFor(
            $this->authenticatedUser($request),
            $request->validated(),
        );

        return (new ReviewResource($review))->response()->setStatusCode(201);
    }
}
