<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Vista pública del proceso electoral: no es un modelo, sino el resumen que
 * compone `ElectoralProcessService` a partir de los parámetros publicados.
 *
 * @property array<string, mixed> $resource
 */
class ElectoralProcessResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return $this->resource;
    }
}
