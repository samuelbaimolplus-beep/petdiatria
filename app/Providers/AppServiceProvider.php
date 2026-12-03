<?php

namespace App\Providers;

use Carbon\Carbon;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Una modificación de permisos o asignaciones invalida las lecturas de
        // esta petición, incluso si se hace mediante sync() en una tabla pivote.
        DB::listen(function ($consulta): void {
            if (preg_match('/^\s*(?:insert\s+into|update|delete\s+from|truncate(?:\s+table)?)\s+["`]?\b(?:roles|permisos|usuario_rol|rol_permiso|usuarios)\b/i', $consulta->sql)
                && app()->bound('request') && request()->attributes->has('roles_por_usuario')) {
                request()->attributes->set('roles_por_usuario', []);
            }
        });

        Carbon::setLocale(config('app.locale', 'es'));

        // Respetar FORCE_HTTPS incluso cuando APP_ENV sea production.
        URL::forceScheme(config('app.force_https') ? 'https' : null);
        // Límite por defecto de la API: 60 peticiones/minuto por IP o usuario (sin límite en tests automáticos).
        RateLimiter::for('api', function (Request $request) {
            return app()->runningUnitTests()
                ? Limit::none()
                : Limit::perMinute(60)->by($request->user()?->id_usuario ?: $request->ip());
        });

        // Política de contraseñas de alta seguridad (8+ chars, mayúscula, minúscula, número, símbolo y verificación HaveIBeenPwned k-anonymity)
        Password::defaults(function () {
            $rule = Password::min(8)
                ->letters()
                ->mixedCase()
                ->numbers()
                ->symbols();

            // Verificación contra filtraciones públicas (HaveIBeenPwned API k-anonymity)
            return app()->runningUnitTests() ? $rule : $rule->uncompromised();
        });
    }
}
