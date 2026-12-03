<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Requests\Auth\LoginRequest;
use App\Http\Requests\Auth\RegisterRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\AuthService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

final class AuthController extends ApiController
{
    public function __construct(private readonly AuthService $auth) {}

    public function register(RegisterRequest $request): JsonResponse
    {
        return $this->tokenResponse(
            $this->auth->register($request->validated(), $this->deviceName($request)),
            201,
            $request,
        );
    }

    public function login(LoginRequest $request): JsonResponse
    {
        return $this->tokenResponse(
            $this->auth->login($request->validated(), $this->deviceName($request)),
            200,
            $request,
        );
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json([
            'data' => ['user' => UserResource::make($this->authenticatedUser($request))->resolve($request)],
        ]);
    }

    /** Revoca sólo el token del dispositivo que cierra sesión. */
    public function logout(Request $request): Response
    {
        $this->auth->logout($this->authenticatedUser($request));

        return response()->noContent();
    }

    /** @param array{user: User, token: string} $result */
    private function tokenResponse(array $result, int $status, Request $request): JsonResponse
    {
        return response()->json([
            'data' => [
                'token' => $result['token'],
                'user' => UserResource::make($result['user'])->resolve($request),
            ],
        ], $status);
    }

    private function deviceName(Request $request): ?string
    {
        /** @var string|null $deviceName */
        $deviceName = $request->validated('device_name');

        return $deviceName;
    }
}
