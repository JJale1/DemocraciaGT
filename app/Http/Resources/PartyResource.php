<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\PoliticalParty;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @property PoliticalParty $resource
 */
class PartyResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $party = $this->resource;

        return [
            'id' => $party->getKey(),
            'name' => $party->name,
            'acronym' => $party->acronym,
            'color_hex' => $party->color_hex,
        ];
    }
}
