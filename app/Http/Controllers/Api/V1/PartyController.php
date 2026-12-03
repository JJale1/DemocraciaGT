<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Resources\PartyResource;
use App\Services\PartyCatalogService;
use Illuminate\Http\JsonResponse;

final class PartyController extends ApiController
{
    public function __construct(private readonly PartyCatalogService $parties) {}

    public function index(): JsonResponse
    {
        return PartyResource::collection($this->parties->listActive())->response();
    }
}
