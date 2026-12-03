<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\ElectoralConfig;

/**
 * Parámetros públicos del proceso electoral, incluida la veda.
 *
 * `electoral_configs` es la única fuente de verdad: nada se escribe en duro aquí.
 * Sólo se leen claves públicas y activas (fail-closed: una clave nueva no se expone
 * salvo que se marque explícitamente como pública en la base).
 */
final class ElectoralProcessService
{
    /** @var array{electoral_period: string|null, election_date: string|null, runoff_enabled: bool, runoff_date: string|null, veda: array{active: bool, message: string|null, legal_reference: string|null}}|null */
    private ?array $summary = null;

    /** @var array{active: bool, message: string|null, legal_reference: string|null}|null */
    private ?array $veda = null;

    /** @return array{electoral_period: string|null, election_date: string|null, runoff_enabled: bool, runoff_date: string|null, veda: array{active: bool, message: string|null, legal_reference: string|null}} */
    public function summary(): array
    {
        return $this->summary ??= [
            'electoral_period' => $this->publicString('process.electoral_period'),
            'election_date' => $this->publicString('election.date'),
            'runoff_enabled' => (bool) $this->publicValue('runoff.enabled', false),
            'runoff_date' => $this->publicString('runoff.date'),
            'veda' => $this->veda(),
        ];
    }

    /** @return array{active: bool, message: string|null, legal_reference: string|null} */
    public function veda(): array
    {
        return $this->veda ??= [
            'active' => (bool) $this->publicValue('veda.active', false),
            'message' => $this->publicString('veda.message'),
            'legal_reference' => $this->publicString('veda.legal_reference'),
        ];
    }

    /** Durante la veda el índice de popularidad no se publica. */
    public function vedaActive(): bool
    {
        return $this->veda()['active'];
    }

    private function publicValue(string $key, mixed $default = null): mixed
    {
        return ElectoralConfig::query()
            ->public()
            ->where('key', $key)
            ->first()
            ?->typedValue() ?? $default;
    }

    private function publicString(string $key): ?string
    {
        $value = $this->publicValue($key);

        return $value === null || is_array($value) ? null : (string) $value;
    }
}
