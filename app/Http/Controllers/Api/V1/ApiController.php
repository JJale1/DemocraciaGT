<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * Utilidades de presentación compartidas por los controladores de la API v1.
 * El contrato de paginación es explícito (sólo los cuatro campos que consume la
 * app) en lugar de arrastrar todos los enlaces que genera Laravel.
 */
abstract class ApiController extends Controller
{
    /**
     * @param  array<int, array<string, mixed>>  $items
     */
    protected function paginated(LengthAwarePaginator $paginator, array $items): JsonResponse
    {
        return response()->json([
            'data' => $items,
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }

    /**
     * El middleware `auth:sanctum` ya garantiza el usuario; el tipado lo deja
     * explícito para los servicios y evita pasar `null` silenciosamente.
     */
    protected function authenticatedUser(Request $request): User
    {
        $user = $request->user();

        if (! $user instanceof User) {
            abort(401);
        }

        return $user;
    }
}
