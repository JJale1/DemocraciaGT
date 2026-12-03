<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Department;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @property Department $resource
 */
final class DepartmentResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $department = $this->resource;

        return [
            'id' => $department->getKey(),
            'name' => $department->name,
            'slug' => $department->slug,
            'iso_code' => $department->iso_code,
            'ine_code' => $department->ine_code,
        ];
    }
}
