<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Resources\DepartmentResource;
use App\Services\DepartmentCatalogService;
use Illuminate\Http\JsonResponse;

final class DepartmentController extends ApiController
{
    public function __construct(private readonly DepartmentCatalogService $departments) {}

    public function index(): JsonResponse
    {
        return DepartmentResource::collection($this->departments->listActive())->response();
    }
}
