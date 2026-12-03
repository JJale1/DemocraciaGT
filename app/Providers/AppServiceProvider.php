<?php

declare(strict_types=1);

namespace App\Providers;

use App\Services\ElectoralProcessService;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /** Intentos por minuto y por IP en los endpoints de autenticación. */
    private const AUTH_RATE_LIMIT = 10;

    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Los parámetros electorales se leen una sola vez por petición: un listado
        // de 50 candidatos no debe consultar `electoral_configs` 50 veces.
        $this->app->scoped(ElectoralProcessService::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Forzar HTTPS en producción (Tailscale ya provee HTTPS si se usa MagicDNS)
        if ($this->app->environment('production')) {
            URL::forceScheme('https');
        }

        // Configurar proxies de confianza para Tailscale
        // Tailscale usa IPs en el rango 100.64.0.0/10
        $this->app['request']->setTrustedProxies(
            ['100.64.0.0/10', '127.0.0.1', '192.168.0.0/16', '10.0.0.0/8'],
            \Illuminate\Http\Request::HEADER_X_FORWARDED_FOR |
            \Illuminate\Http\Request::HEADER_X_FORWARDED_HOST |
            \Illuminate\Http\Request::HEADER_X_FORWARDED_PORT |
            \Illuminate\Http\Request::HEADER_X_FORWARDED_PROTO |
            \Illuminate\Http\Request::HEADER_X_FORWARDED_FOR
        );

        RateLimiter::for('auth', fn (Request $request) => \Illuminate\Cache\RateLimiting\Limit::perMinute(self::AUTH_RATE_LIMIT)
            ->by($request->ip()));
    }
}
