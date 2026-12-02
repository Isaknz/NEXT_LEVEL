<?php

use App\Http\Middleware\CheckRole;
use App\Http\Middleware\DebeCambiarClave;
use App\Http\Middleware\RolePermissionMiddleware;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\TrustProxies;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        // No usamos proxy inverso, así que TrustProxies no aporta nada.
        // Si algún día despliegas detrás de Nginx/Cloudflare, elimina esta
        // línea y configura los proxies confiables con $middleware->trustProxies(...).
        $middleware->remove(TrustProxies::class);

        $middleware->alias([
            'check.role' => CheckRole::class,
            'role.permission' => RolePermissionMiddleware::class,
            'clave.temporal' => DebeCambiarClave::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        //
    })->create();
