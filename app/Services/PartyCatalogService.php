<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\PoliticalParty;
use Illuminate\Support\Collection;

final class PartyCatalogService
{
    /** @return Collection<int, PoliticalParty> */
    public function listActive(): Collection
    {
        return PoliticalParty::query()
            ->active()
            ->orderBy('name')
            ->get(['id', 'name', 'acronym', 'color_hex']);
    }
}
