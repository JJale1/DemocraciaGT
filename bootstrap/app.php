<?php

declare(strict_types=1);

use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // App API-only: un invitado que no pide JSON no debe ser redirigido a una
        // ruta web inexistente (devolvía 500 "Route [login] not defined").
        $middleware->redirectGuestsTo(function (Request $request): ?string {
            return $request->is('api/*') ? null : '/';
        });
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // La app móvil recibe siempre JSON con un mensaje en español, nunca una
        // traza. `ModelNotFoundException` ya viaja como 404, así que se tipa el
        // callback sobre `NotFoundHttpException` (el anterior nunca se ejecutaba).
        // 401 en español (el mensaje por defecto del framework es "Unauthenticated.").
        $exceptions->render(function (AuthenticationException $exception, Request $request) {
            if (! $request->is('api/*')) {
                return null;
            }

            return response()->json(['message' => 'No autenticado: falta un token válido.'], 401);
        });

        $exceptions->render(function (HttpExceptionInterface $exception, Request $request) {
            if (! $request->is('api/*')) {
                return null;
            }

            $status = $exception->getStatusCode();

            $message = match (true) {
                $exception instanceof NotFoundHttpException => 'El recurso solicitado no existe.',
                $exception instanceof MethodNotAllowedHttpException => 'Método no permitido para esta ruta.',
                $exception instanceof AccessDeniedHttpException => 'No tienes permiso para esta acción.',
                $status === 401 => 'No autenticado: falta un token válido.',
                $status === 429 => 'Demasiadas solicitudes. Inténtalo más tarde.',
                default => $status >= 500 ? 'Error interno del servidor.' : 'La solicitud no pudo procesarse.',
            };

            $payload = ['message' => $message];

            $retryAfter = $exception->getHeaders()['Retry-After'] ?? null;
            if ($status === 429 && $retryAfter !== null) {
                $payload['retry_after'] = (int) $retryAfter;
            }

            return response()->json($payload, $status, $exception->getHeaders());
        });
    })->create();
