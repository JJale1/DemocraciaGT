<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\PoliticalParty;

/**
 * Cotejo de nombres de partidos políticos entre fuentes abiertas y nuestro
 * catálogo. Las fuentes escriben los mismos partidos de formas distintas
 * ("CABAL" ↔ "Partido Cabal", "Vamos por una Guatemala Diferente" ↔ "VAMOS"),
 * así que se combinan tres reglas, de más a menos estricta:
 *
 *   1. igualdad exacta de nombre o sigla (normalizada);
 *   2. contención de tokens: el conjunto más pequeño debe estar contenido en el
 *      más grande ("CABAL" ⊆ "Partido Cabal"), con al menos dos tokens o un token
 *      de 4+ letras para no enganchar siglas cortas a palabras comunes;
 *   3. nada: la fuente trae un partido que no está en el catálogo.
 */
final class PartyMatcher
{
    /**
     * @param  iterable<int, PoliticalParty>  $parties
     */
    public static function match(string $name, iterable $parties): ?PoliticalParty
    {
        $normalized = self::normalize($name);
        if ($normalized === '') {
            return null;
        }

        $tokens = self::tokens($normalized);
        $fallback = null;

        foreach ($parties as $party) {
            foreach ([$party->name, $party->acronym] as $candidate) {
                $other = self::normalize((string) $candidate);

                if ($other === $normalized) {
                    return $party;
                }

                $otherTokens = self::tokens($other);
                if (self::isSubset($tokens, $otherTokens) || self::isSubset($otherTokens, $tokens)) {
                    $fallback ??= $party;
                }
            }
        }

        return $fallback;
    }

    /**
     * El conjunto más pequeño debe estar contenido en el más grande
     * ("CABAL" ⊆ "Partido Cabal"). Con un sólo token de menos de 4 letras se
     * exige igualdad exacta, para que una sigla corta como `PAN` no pueda
     * engancharse a cualquier denominación que contenga esa palabra.
     *
     * @param  list<string>  $subset
     * @param  list<string>  $superset
     */
    public static function isSubset(array $subset, array $superset): bool
    {
        if ($subset === [] || count($subset) > count($superset)) {
            return false;
        }

        if (array_diff($subset, $superset) !== []) {
            return false;
        }

        return count($subset) > 1 || count($superset) === 1 || mb_strlen((string) $subset[0]) >= 4;
    }

    /** @return list<string> */
    public static function tokens(string $normalized): array
    {
        $tokens = preg_split('/\s+/', trim($normalized)) ?: [];

        return array_values(array_filter($tokens, static fn (string $token): bool => $token !== '' && mb_strlen($token) >= 3));
    }

    public static function normalize(string $value): string
    {
        $value = strtr(mb_strtolower($value), ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n']);
        $value = (string) preg_replace('/[^a-z0-9]+/', ' ', $value);

        return trim($value);
    }
}
