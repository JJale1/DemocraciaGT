<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Requests\Candidate\CandidateIndexRequest;
use App\Http\Resources\CandidateDetailResource;
use App\Http\Resources\CandidateSummaryResource;
use App\Models\Candidate;
use App\Services\CandidateSearchService;
use App\Services\ElectoralProcessService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class CandidateController extends ApiController
{
    public function __construct(
        private readonly CandidateSearchService $candidates,
        private readonly ElectoralProcessService $process,
    ) {}

    public function index(CandidateIndexRequest $request): JsonResponse
    {
        $paginator = $this->candidates->paginate($request->validated());
        $vedaActive = $this->process->vedaActive();

        $data = $paginator->getCollection()
            ->map(fn (Candidate $candidate): array => (new CandidateSummaryResource($candidate, $vedaActive))->resolve($request))
            ->all();

        return $this->paginated($paginator, $data);
    }

    public function show(string $slug, Request $request): JsonResponse
    {
        $candidate = $this->candidates->findDetailBySlug($slug);

        return (new CandidateDetailResource(
            $candidate,
            $this->process->vedaActive(),
            $this->candidates->latestReviews($candidate),
        ))->response()->setStatusCode(200);
    }
}
