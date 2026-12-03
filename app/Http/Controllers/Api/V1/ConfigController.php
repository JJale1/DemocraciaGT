<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Resources\ElectoralProcessResource;
use App\Services\ElectoralProcessService;
use Illuminate\Http\JsonResponse;

final class ConfigController extends ApiController
{
    public function __construct(private readonly ElectoralProcessService $process) {}

    public function show(): JsonResponse
    {
        return ElectoralProcessResource::make($this->process->summary())->response();
    }
}
