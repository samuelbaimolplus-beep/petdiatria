<?php

namespace App\Http\Middleware;

use App\Modulos\AdministracionSeguridad\Models\RegistroAcceso;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnforceSessionSecurity
{
    public function handle(Request $request, Closure $next): Response
    {
        if (Auth::check()) {
            /** @var \App\Modulos\AdministracionSeguridad\Models\Usuario $user */
            $user = Auth::user();

            // SEC-09: Verificación global de estado de cuenta en toda ruta autenticada
            if ($user->estado !== 'ACTIVO') {
                $this->closeAccessRecord($request);
                Auth::logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                if ($request->expectsJson()) {
                    return response()->json(['error' => 'Cuenta inactiva'], 403);
                }

                return redirect()->route('login')->withErrors([
                    'estado' => 'Tu cuenta ha sido desactivada. Comunícate con el administrador.',
                ]);
            }

            if ($user->esCliente() && ! $request->routeIs('portal.*', 'perfil.*', 'dashboard', 'login', 'logout')) {
                abort(403, 'Acceso reservado al personal.');
            }

            // SEC-09: Revocación central e inmediata de sesiones previas al cambiar la contraseña
            $sessionPasswordHash = $request->session()->get('auth_password_hash');
            if ($sessionPasswordHash && $sessionPasswordHash !== $user->password_hash) {
                $this->closeAccessRecord($request);
                Auth::logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                if ($request->expectsJson()) {
                    return response()->json(['error' => 'Sesión revocada por cambio de contraseña'], 401);
                }

                return redirect()->route('login')->withErrors([
                    'password' => 'Tu contraseña fue modificada recientemente. Por favor inicia sesión de nuevo.',
                ]);
            } elseif (! $sessionPasswordHash && $user->password_hash) {
                $request->session()->put('auth_password_hash', $user->password_hash);
            }

            $now = time();
            $maxIdleSeconds = max(1, (int) config('session.lifetime', 30)) * 60;
            $rotationSeconds = 15 * 60;
            $lastActivity = $request->session()->get('auth_last_activity');
            $sessionCreated = $request->session()->get('auth_session_created_at');

            if ($lastActivity && ($now - (int) $lastActivity) >= $maxIdleSeconds) {
                $this->closeAccessRecord($request);
                Auth::logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                return redirect()->route('login')->withErrors([
                    'lockout' => 'Tu sesión expiró por inactividad. Inicia sesión nuevamente.',
                ]);
            }

            if ($sessionCreated && ($now - (int) $sessionCreated > $rotationSeconds)) {
                $request->session()->migrate(true);
                $request->session()->put('auth_session_created_at', $now);
            } elseif (! $sessionCreated) {
                $request->session()->put('auth_session_created_at', $now);
            }

            $request->session()->put('auth_last_activity', $now);
            $this->touchAccessRecord($request);
        }

        $response = $next($request);
        if (Auth::check() && $request->isMethod('GET')
            && str_starts_with((string) $response->headers->get('Content-Type'), 'text/html')) {
            $response->headers->set('Cache-Control', 'private, no-store');
        }

        return $response;
    }

    private function touchAccessRecord(Request $request): void
    {
        $accessId = $request->session()->get('registro_acceso_id');
        if (! $accessId) {
            return;
        }

        try {
            RegistroAcceso::whereKey($accessId)->where('estado', 'ACTIVA')->update([
                'session_id' => $request->session()->getId(),
                'last_activity_at' => now(),
            ]);
        } catch (\Throwable $e) {
            report($e);
        }
    }

    private function closeAccessRecord(Request $request): void
    {
        $accessId = $request->session()->get('registro_acceso_id');
        if (! $accessId) {
            return;
        }

        try {
            RegistroAcceso::whereKey($accessId)->where('estado', 'ACTIVA')->update([
                'estado' => 'CERRADA',
                'fecha_hora_cierre' => now(),
            ]);
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
