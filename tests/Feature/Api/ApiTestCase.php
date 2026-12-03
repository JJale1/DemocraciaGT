<?php

declare(strict_types=1);

namespace Tests\Feature\Api;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

/**
 * Base de la suite de la API v1. La autenticación es por token Bearer (la app es
 * móvil): no hay cookies, sesiones ni CSRF involucrados.
 */
abstract class ApiTestCase extends TestCase
{
    use RefreshDatabase;

    /** Token real de Sanctum, no un `actingAs`: así se ejerce el guard completo. */
    protected function tokenFor(User $user, string $device = 'phpunit'): string
    {
        return $user->createToken($device)->plainTextToken;
    }

    /** @return array<string, string> */
    protected function bearer(string $token): array
    {
        return ['Authorization' => 'Bearer '.$token];
    }

    /**
     * En producción cada petición es un proceso nuevo y el guard de Sanctum no
     * conserva al usuario; en PHPUnit la aplicación vive entre peticiones, así que
     * hay que olvidar los guards para comprobar que un token revocado ya no vale.
     */
    protected function forgetAuthGuards(): void
    {
        Auth::forgetGuards();
    }
}
