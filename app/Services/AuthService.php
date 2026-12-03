<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Registro, login y emisión de tokens Bearer para la app móvil.
 * Sin cookies, sesiones ni CSRF: cada dispositivo recibe su propio token.
 */
final class AuthService
{
    /** Hash bcrypt fijo para igualar el coste de verificación cuando la cuenta no existe. */
    private const DUMMY_PASSWORD_HASH = '$2y$12$Ad8utlr42yQ2uEEVCcDzSe0lK7mDYaV7YByk9ZV0sSU6tKNx.JSBi';

    public const DEFAULT_DEVICE_NAME = 'mobile-app';

    /**
     * @param  array{name: string, email: string, password: string}  $data
     * @return array{user: User, token: string}
     */
    public function register(array $data, ?string $deviceName = null): array
    {
        $user = User::query()->create([
            'name' => $data['name'],
            'email' => Str::lower(trim($data['email'])),
            'password' => $data['password'],
        ]);

        // El rol lo aplica la base (DEFAULT 'citizen') y no es asignable en masa:
        // sin recargar, la respuesta viajaría con `role: null`.
        $user->refresh();

        return [
            'user' => $user,
            'token' => $this->issueToken($user, $deviceName),
        ];
    }

    /**
     * @param  array{email: string, password: string}  $data
     * @return array{user: User, token: string}
     *
     * @throws ValidationException
     */
    public function login(array $data, ?string $deviceName = null): array
    {
        $user = User::query()
            ->where('email', Str::lower(trim($data['email'])))
            ->first();

        // Se verifica siempre contra un hash (señuelo si la cuenta no existe) para
        // que el tiempo de respuesta no revele qué correos están registrados.
        $passwordHash = $user?->password ?? self::DUMMY_PASSWORD_HASH;

        // La verificación se ejecuta SIEMPRE (sin cortocircuito): así el tiempo de
        // respuesta no distingue entre correo inexistente y contraseña incorrecta.
        $passwordMatches = Hash::check((string) $data['password'], $passwordHash);

        if ($user === null || ! $passwordMatches) {
            throw ValidationException::withMessages([
                'email' => 'Las credenciales proporcionadas no son correctas.',
            ]);
        }

        return [
            'user' => $user,
            'token' => $this->issueToken($user, $deviceName),
        ];
    }

    public function issueToken(User $user, ?string $deviceName = null): string
    {
        return $user->createToken($this->deviceName($deviceName))->plainTextToken;
    }

    /** Revoca únicamente el token con el que se autenticó la petición. */
    public function logout(User $user): void
    {
        $token = $user->currentAccessToken();

        if ($token instanceof PersonalAccessToken) {
            $token->delete();
        }
    }

    private function deviceName(?string $deviceName): string
    {
        $name = trim((string) $deviceName);

        return $name === '' ? self::DEFAULT_DEVICE_NAME : Str::limit($name, 100, '');
    }
}
