<?php

use App\Http\Middleware\CacheRolesPeticion;
use App\Http\Middleware\CheckApiModuleAccess;
use App\Http\Middleware\CheckModuleAccess;
use App\Http\Middleware\EnforceSessionSecurity;
use App\Http\Middleware\SecurityHeadersMiddleware;
use App\Modulos\CajaPagos\Http\Controllers\Web\PayPalWebController;
use App\Modulos\Integraciones\Http\Middleware\AuthenticateN8n;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function (): void {
            // El balanceador no necesita cookies, autenticación ni almacenamiento de sesiones.
            Route::get('/health', fn () => response('OK', 200))->name('health');

            // Callbacks externos sin sesiones, autenticación ni excepciones globales de CSRF.
            Route::middleware([SecurityHeadersMiddleware::class, 'throttle:60,1'])
                ->prefix('pagos/paypal')->name('caja.paypal.')->group(function (): void {
                    Route::post('/webhook', [PayPalWebController::class, 'webhook'])->name('webhook');
                    Route::get('/{id}/{token}/retorno', [PayPalWebController::class, 'retorno'])
                        ->whereUuid('id')->where('token', '[A-Za-z0-9]{64}')->name('return');
                    Route::get('/{id}/{token}/cancelado', [PayPalWebController::class, 'cancelado'])
                        ->whereUuid('id')->where('token', '[A-Za-z0-9]{64}')->name('cancel');
                });
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // SEC-10: Confiar en proxies de AWS Elastic Beanstalk y Cloudflare
        $middleware->trustProxies(at: '*');

        // SEC: Cabeceras de seguridad HTTP y control de sesiones e inactividad
        $middleware->web(append: [
            CacheRolesPeticion::class,
            SecurityHeadersMiddleware::class,
            EnforceSessionSecurity::class,
        ]);

        // SEC: Middleware de autorización estricta en servidor por módulo
        $middleware->alias([
            'module' => CheckModuleAccess::class,
            'api.module' => CheckApiModuleAccess::class,
            'n8n.auth' => AuthenticateN8n::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // SEC-22: Sanitizar respuestas de error JSON para nunca filtrar trazas ni rutas internas
        $exceptions->render(function (AuthenticationException $e, Request $request) {
            if ($request->expectsJson()) {
                return response()->json([
                    'message' => 'No autenticado.',
                    'status' => 401,
                ], 401);
            }
        });

        $exceptions->render(function (HttpException $e, Request $request) {
            if ($request->expectsJson()) {
                return response()->json([
                    'message' => $e->getMessage() ?: 'Error en la petición.',
                    'status' => $e->getStatusCode(),
                ], $e->getStatusCode());
            }
        });

        $exceptions->render(function (Throwable $e, Request $request) {
            if ($e instanceof ValidationException) {
                return null;
            }
            if ($request->expectsJson() && ! config('app.debug', false)) {
                return response()->json([
                    'message' => 'Ocurrió un error en el servidor.',
                    'status' => 500,
                ], 500);
            }
        });
    })->create();
