<?php

declare(strict_types=1);

namespace App\Services\PartyProfile;

/**
 * Convierte la respuesta cruda de `party_profile` (cuya forma interna puede
 * cambiar entre versiones del servidor) en los campos que sí guardamos en
 * `political_parties`.
 *
 * La extracción es tolerante: recorre el árbol buscando sinónimos de cada campo
 * en español e inglés ("secretario general", "secretary", "sede", "headquarters"…)
 * y sólo rellena lo que la fuente trae de verdad; lo que no aparece queda `NULL`
 * en lugar de inventarse.
 */
final class PartyProfileNormalizer
{
    /** @var array<string, list<string>> Campo → claves aceptadas (normalizadas). */
    private const KEYS = [
        'tse_status' => ['tse_status', 'status', 'estado', 'estado_tse', 'vigencia', 'situacion', 'registration_status', 'estado_registro', 'cancelled'],
        'tse_register_number' => ['tse_register_number', 'registro', 'registro_tse', 'numero_registro', 'register_number', 'fin', 'fin_number', 'partida', 'numero_partida', 'expediente'],
        'secretary_general' => ['secretary_general', 'secretario_general', 'secretaria_general', 'secretario', 'secretaria', 'secretary'],
        'headquarters' => ['headquarters', 'sede', 'sede_social', 'domicilio', 'direccion', 'address', 'hq'],
        'website' => ['website', 'sitio_web', 'pagina_web', 'pagina', 'web', 'site'],
        'source_url' => ['source_url', 'fuente_url', 'url_fuente', 'enlace_fuente', 'source', 'fuente', 'enlace', 'url'],
        'founded_on' => ['founded_on', 'fundacion', 'fecha_fundacion', 'constitucion', 'fecha_constitucion', 'founded', 'established'],
        'summary' => ['summary', 'resumen', 'description', 'descripcion', 'about', 'nota'],
    ];

    /** @var array<string, array{label: string, keys: list<string>}> Contadores citados en la descripción. */
    private const COUNTERS = [
        'members' => ['label' => 'Afiliados', 'keys' => ['members', 'afiliados', 'afiliacion', 'total_afiliados', 'members_over_time', 'miembros']],
        'candidates' => ['label' => 'Candidatos registrados', 'keys' => ['candidates', 'candidatos', 'candidatos_registrados', 'registered_candidates', 'candidaturas', 'postulantes']],
        'deputies' => ['label' => 'Diputados', 'keys' => ['deputies', 'diputados', 'diputados_congreso', 'current_deputies', 'legisladores']],
    ];

    /**
     * @param  array<string, mixed>|string  $profile
     * @return array<string, mixed>
     */
    public function attributes(array|string $profile): array
    {
        if (! is_array($profile)) {
            return [
                'tse_status' => null,
                'tse_register_number' => null,
                'secretary_general' => null,
                'headquarters' => null,
                'website' => null,
                'source_url' => null,
                'founded_on' => null,
                'is_active' => true,
                'description' => is_string($profile) && trim($profile) !== '' ? trim($profile) : null,
            ];
        }

        $attributes = [];
        foreach (self::KEYS as $field => $synonyms) {
            $attributes[$field] = $this->pick($profile, $synonyms);
        }

        $attributes['is_active'] = ! $this->looksCancelled((string) ($attributes['tse_status'] ?? ''));
        $attributes['description'] = $this->describe($profile, $attributes);

        return $attributes;
    }

    /**
     * Recorre el árbol (anchura, profundidad máxima 4) buscando una clave.
     *
     * @param  array<string, mixed>  $data
     * @param  list<string>  $synonyms
     */
    private function pick(array $data, array $synonyms, int $depth = 0): ?string
    {
        if ($depth > 4) {
            return null;
        }

        foreach ($data as $key => $value) {
            if (! is_string($key)) {
                continue;
            }

            if (in_array($this->normalizeKey($key), $synonyms, true)) {
                $scalar = $this->scalar($value);
                if ($scalar !== null) {
                    return $scalar;
                }
            }
        }

        foreach ($data as $value) {
            if (! is_array($value)) {
                continue;
            }

            // Sólo se descenderá en arreglos asociativos (objetos), no en listas
            // largas de afiliados/candidatos, para no devolver un nombre al azar.
            if (array_is_list($value)) {
                continue;
            }

            $found = $this->pick($value, $synonyms, $depth + 1);
            if ($found !== null) {
                return $found;
            }
        }

        return null;
    }

    /** Desciende también en listas cortas (p. ej. `members: [{total: 12}]`). */
    private function scalar(mixed $value): ?string
    {
        if (is_string($value) || is_numeric($value)) {
            $string = trim((string) $value);

            return $string === '' ? null : $string;
        }

        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }

        if (! is_array($value)) {
            return null;
        }

        // Un objeto `{name, url}` citado como fuente aporta su enlace, no su título.
        foreach (['url', 'link', 'href', 'enlace'] as $key) {
            if (isset($value[$key]) && (is_string($value[$key]) || is_numeric($value[$key]))) {
                $string = trim((string) $value[$key]);

                return $string === '' ? null : $string;
            }
        }

        foreach (['total', 'count', 'value', 'nombre', 'name', 'status', 'estado', 'secretario'] as $key) {
            if (isset($value[$key]) && (is_string($value[$key]) || is_numeric($value[$key]))) {
                $string = trim((string) $value[$key]);

                return $string === '' ? null : $string;
            }
        }

        if (array_is_list($value)) {
            $first = reset($value);

            return is_array($first) ? $this->scalar($first) : $this->scalar($first);
        }

        return null;
    }

    /**
     * Valor de un contador: una lista de entidades se resume a su tamaño y un
     * objeto `{total: …}` a su cifra, para no citar un nombre al azar.
     *
     * @param  array<string, mixed>  $data
     * @param  list<string>  $synonyms
     */
    private function counterValue(array $data, array $synonyms, int $depth = 0): ?string
    {
        if ($depth > 4) {
            return null;
        }

        foreach ($data as $key => $value) {
            if (is_string($key) && in_array($this->normalizeKey($key), $synonyms, true)) {
                if (is_array($value) && array_is_list($value)) {
                    return (string) count($value);
                }

                $scalar = $this->scalar($value);

                if ($scalar !== null) {
                    return $scalar;
                }
            }
        }

        foreach ($data as $value) {
            if (is_array($value) && ! array_is_list($value)) {
                $found = $this->counterValue($value, $synonyms, $depth + 1);
                if ($found !== null) {
                    return $found;
                }
            }
        }

        return null;
    }

    private function looksCancelled(string $status): bool
    {
        $normalized = $this->normalizeKey($status);

        foreach (['cancel', 'retirad', 'disuelv', 'disolv', 'suspend', 'caduc', 'inactiv', 'baja'] as $word) {
            if (str_contains($normalized, $word)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Descripción pública del partido: se parte del resumen que traiga la fuente
     * y se le añaden sólo los datos que existen en la respuesta.
     *
     * @param  array<string, mixed>  $profile
     * @param  array<string, mixed>  $attributes
     */
    private function describe(array $profile, array $attributes): ?string
    {
        $parts = [];

        $summary = $attributes['summary'] ?? null;
        if (is_string($summary) && trim($summary) !== '') {
            $parts[] = trim($summary);
        }

        $registration = [];
        if (($attributes['tse_register_number'] ?? null) !== null) {
            $registration[] = 'registro TSE '.$attributes['tse_register_number'];
        }
        if (($attributes['tse_status'] ?? null) !== null) {
            $registration[] = 'estado: '.$attributes['tse_status'];
        }
        if ($registration !== []) {
            $parts[] = 'Registro: '.implode(', ', $registration).'.';
        }

        if (($attributes['secretary_general'] ?? null) !== null) {
            $parts[] = 'Secretaría general: '.$attributes['secretary_general'].'.';
        }

        if (($attributes['headquarters'] ?? null) !== null) {
            $parts[] = 'Sede: '.$attributes['headquarters'].'.';
        }

        foreach (self::COUNTERS as $counter) {
            $value = $this->counterValue($profile, $counter['keys']);
            if ($value !== null) {
                $parts[] = $counter['label'].': '.$value.'.';
            }
        }

        $parts[] = 'Fuente: party_profile (datosmcp) · TSE de Guatemala.';

        return implode(' ', $parts);
    }

    private function normalizeKey(string $key): string
    {
        $key = strtr(mb_strtolower($key), ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n']);
        $key = (string) preg_replace('/[^a-z0-9]+/', '_', $key);

        return trim($key, '_');
    }
}
