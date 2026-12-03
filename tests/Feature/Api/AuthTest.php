<?php

declare(strict_types=1);

namespace Tests\Feature\Api;

use App\Models\User;
use Illuminate\Support\Facades\Hash;

class AuthTest extends ApiTestCase
{
    /** @return array<string, string> */
    private function registroPayload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Ana Ciudadana',
            'email' => 'ana@example.gt',
            'password' => 'Secreta123!',
            'password_confirmation' => 'Secreta123!',
            'device_name' => 'pixel-9',
        ], $overrides);
    }

    public function test_el_registro_devuelve_token_y_usuario(): void
    {
        $response = $this->postJson('/api/v1/auth/register', $this->registroPayload());

        $response->assertCreated()
            ->assertJsonStructure([
                'data' => [
                    'token',
                    'user' => ['id', 'name', 'email', 'role'],
                ],
            ])
            ->assertJsonPath('data.user.email', 'ana@example.gt')
            ->assertJsonPath('data.user.name', 'Ana Ciudadana')
            // El rol lo aplica la base por DEFAULT: si no se recarga el modelo se
            // serializaría `null` y la app no sabría si el usuario modera.
            ->assertJsonPath('data.user.role', 'citizen');

        $this->assertNotEmpty($response->json('data.token'));
        $this->assertArrayNotHasKey('password', $response->json('data.user'));

        $this->assertDatabaseHas('users', ['email' => 'ana@example.gt']);

        $user = User::where('email', 'ana@example.gt')->firstOrFail();
        $this->assertTrue(Hash::check('Secreta123!', $user->password));
        $this->assertDatabaseHas('personal_access_tokens', [
            'tokenable_id' => $user->getKey(),
            'tokenable_type' => User::class,
            'name' => 'pixel-9',
        ]);
    }

    public function test_el_token_del_registro_sirve_para_me(): void
    {
        $token = $this->postJson('/api/v1/auth/register', $this->registroPayload())
            ->json('data.token');

        $this->withHeaders($this->bearer($token))
            ->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('data.user.email', 'ana@example.gt');
    }

    public function test_el_correo_se_normaliza_a_minusculas(): void
    {
        $this->postJson('/api/v1/auth/register', $this->registroPayload([
            'email' => '  ANA@Example.GT  ',
        ]))
            ->assertCreated()
            ->assertJsonPath('data.user.email', 'ana@example.gt');

        // El mismo correo en mayúsculas no duplica la cuenta y permite iniciar sesión.
        $this->postJson('/api/v1/auth/register', $this->registroPayload([
            'email' => 'ana@example.gt',
        ]))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['email']);

        $this->postJson('/api/v1/auth/login', [
            'email' => 'ANA@EXAMPLE.GT',
            'password' => 'Secreta123!',
        ])->assertOk();
    }

    public function test_el_registro_rechaza_un_email_ya_registrado(): void
    {
        User::factory()->create(['email' => 'ana@example.gt']);

        $this->postJson('/api/v1/auth/register', $this->registroPayload())
            ->assertStatus(422)
            ->assertJsonValidationErrors(['email']);
    }

    public function test_el_registro_exige_password_confirmada_y_minimo_de_longitud(): void
    {
        $this->postJson('/api/v1/auth/register', $this->registroPayload([
            'password_confirmation' => 'otra-distinta',
        ]))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['password']);

        $this->postJson('/api/v1/auth/register', $this->registroPayload([
            'email' => 'corta@example.gt',
            'password' => 'abc',
            'password_confirmation' => 'abc',
        ]))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['password']);
    }

    public function test_el_login_correcto_devuelve_token_y_usuario(): void
    {
        User::factory()->create([
            'email' => 'ana@example.gt',
            'password' => Hash::make('Secreta123!'),
        ]);

        $response = $this->postJson('/api/v1/auth/login', [
            'email' => 'ana@example.gt',
            'password' => 'Secreta123!',
            'device_name' => 'tablet',
        ]);

        $response->assertOk()
            ->assertJsonStructure(['data' => ['token', 'user' => ['id', 'name', 'email', 'role']]])
            ->assertJsonPath('data.user.email', 'ana@example.gt');

        $this->assertNotEmpty($response->json('data.token'));
        $this->assertDatabaseHas('personal_access_tokens', ['name' => 'tablet']);
    }

    public function test_el_login_con_credenciales_invalidas_devuelve_422(): void
    {
        User::factory()->create([
            'email' => 'ana@example.gt',
            'password' => Hash::make('Secreta123!'),
        ]);

        $this->postJson('/api/v1/auth/login', [
            'email' => 'ana@example.gt',
            'password' => 'incorrecta',
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['email']);

        $this->postJson('/api/v1/auth/login', [
            'email' => 'nadie@example.gt',
            'password' => 'Secreta123!',
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['email']);

        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_el_login_valida_el_formato_del_email(): void
    {
        $this->postJson('/api/v1/auth/login', ['email' => 'no-es-email', 'password' => 'x'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['email']);
    }

    public function test_me_devuelve_el_usuario_autenticado(): void
    {
        $user = User::factory()->create();

        $this->withHeaders($this->bearer($this->tokenFor($user)))
            ->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('data.user.id', $user->getKey())
            ->assertJsonPath('data.user.email', $user->email)
            ->assertJsonPath('data.user.role', 'citizen');
    }

    public function test_me_sin_token_devuelve_401(): void
    {
        $this->getJson('/api/v1/auth/me')->assertUnauthorized();
    }

    public function test_el_logout_revoca_el_token_actual(): void
    {
        $user = User::factory()->create();
        $token = $this->tokenFor($user);

        $this->withHeaders($this->bearer($token))
            ->postJson('/api/v1/auth/logout')
            ->assertNoContent();

        $this->assertDatabaseCount('personal_access_tokens', 0);

        $this->forgetAuthGuards();

        $this->withHeaders($this->bearer($token))
            ->getJson('/api/v1/auth/me')
            ->assertUnauthorized();
    }

    public function test_el_logout_no_revoca_los_tokens_de_otros_dispositivos(): void
    {
        $user = User::factory()->create();
        $movil = $this->tokenFor($user, 'movil');
        $tablet = $this->tokenFor($user, 'tablet');

        $this->withHeaders($this->bearer($movil))
            ->postJson('/api/v1/auth/logout')
            ->assertNoContent();

        $this->assertDatabaseCount('personal_access_tokens', 1);

        $this->forgetAuthGuards();

        $this->withHeaders($this->bearer($movil))
            ->getJson('/api/v1/auth/me')
            ->assertUnauthorized();

        $this->withHeaders($this->bearer($tablet))
            ->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('data.user.id', $user->getKey());
    }

    public function test_el_logout_sin_token_devuelve_401(): void
    {
        $this->postJson('/api/v1/auth/logout')->assertUnauthorized();
    }

    public function test_el_login_esta_limitado_por_throttle(): void
    {
        User::factory()->create([
            'email' => 'ana@example.gt',
            'password' => Hash::make('Secreta123!'),
        ]);

        for ($attempt = 1; $attempt <= 10; $attempt++) {
            $this->postJson('/api/v1/auth/login', [
                'email' => 'ana@example.gt',
                'password' => 'incorrecta',
            ])->assertStatus(422);
        }

        $this->postJson('/api/v1/auth/login', [
            'email' => 'ana@example.gt',
            'password' => 'incorrecta',
        ])->assertStatus(429);
    }
}
