<?php

namespace App\Modulos\AdministracionSeguridad\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Mail\PasswordResetOtpMail;
use App\Modulos\AdministracionSeguridad\Models\RegistroAcceso;
use App\Modulos\AdministracionSeguridad\Models\Usuario;
use App\Modulos\AdministracionSeguridad\Services\AuditService;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

class PasswordResetController extends Controller
{
    private const AVISO = 'Si la cuenta se identifica de forma única y admite recuperación, recibirás un código. Si compartes correo entre cuentas, utiliza el nombre de usuario.';

    public function showForgotForm(): View
    {
        return view('auth.forgot-password');
    }

    public function sendOtp(Request $request): RedirectResponse
    {
        $datos = $request->validate(['identificador' => ['required', 'string', 'max:100']]);
        $input = trim($datos['identificador']);
        $clave = 'otp-request:'.hash('sha256', mb_strtolower($input)).'|'.$request->ip();
        if (RateLimiter::tooManyAttempts($clave, 4)) {
            return back()->withInput()->withErrors(['identificador' => 'Demasiadas solicitudes. Intenta nuevamente más tarde.']);
        }
        RateLimiter::hit($clave, 300);

        $request->session()->forget(['password_reset_user_id', 'password_reset_email', 'password_reset_username', 'dev_otp']);
        $request->session()->put('password_reset_iniciado', true);
        $usuario = $this->identificar($input);
        if ($usuario && $this->emitir($usuario, $request)) {
            $request->session()->put('password_reset_user_id', $usuario->getKey());
        }

        return redirect()->route('password.otp')->with('status', self::AVISO);
    }

    public function showOtpForm(Request $request): View|RedirectResponse
    {
        return $request->session()->get('password_reset_iniciado')
            ? view('auth.reset-password-otp') : redirect()->route('password.request');
    }

    public function resetPasswordWithOtp(Request $request): RedirectResponse
    {
        $id = $request->session()->get('password_reset_user_id');
        $throttle = 'otp-verify:'.($id ?? 'sin-cuenta').'|'.$request->ip();
        if (RateLimiter::tooManyAttempts($throttle, 5)) {
            return back()->withErrors(['otp' => 'Demasiados intentos fallidos. Intenta nuevamente más tarde.']);
        }
        $valido = $request->validate([
            'otp' => ['required', 'string', 'regex:/\A[0-9]{6}\z/'],
            'password' => ['required', 'string', 'confirmed', Password::defaults()],
        ]);

        $restablecida = $id && DB::transaction(function () use ($id, $valido): bool {
            $usuario = Usuario::whereKey($id)->lockForUpdate()->first();
            if (! $this->admiteRecuperacion($usuario)) {
                return false;
            }

            $token = DB::table('password_reset_tokens')->where('email', $this->claveToken($usuario));
            $registro = (clone $token)->lockForUpdate()->first();
            if (! $registro || Carbon::parse($registro->created_at)->addMinutes(15)->isPast()
                || ! Hash::check($valido['otp'], $registro->token)) {
                return false;
            }

            $usuario->update(['password_hash' => Hash::make($valido['password'])]);
            RegistroAcceso::where('id_usuario', $usuario->getKey())->where('estado', 'ACTIVA')->update(['estado' => 'REVOCADA']);
            $token->delete();
            AuditService::log('RESTABLECER_CONTRASENA', 'AUTENTICACION', [], $usuario, $usuario->getKey());

            return true;
        });

        if (! $restablecida) {
            RateLimiter::hit($throttle, 300);

            return back()->withErrors(['otp' => 'El código es incorrecto, ha expirado o ya fue utilizado.']);
        }

        RateLimiter::clear($throttle);
        $request->session()->forget(['password_reset_iniciado', 'password_reset_user_id', 'dev_otp']);

        return redirect()->route('login')->with('status', 'Tu contraseña se restableció correctamente.');
    }

    public function resendOtp(Request $request): RedirectResponse
    {
        if (! $request->session()->get('password_reset_iniciado')) {
            return redirect()->route('password.request');
        }

        $id = $request->session()->get('password_reset_user_id');
        $clave = 'otp-resend:'.($id ?? 'sin-cuenta').'|'.$request->ip();
        if (RateLimiter::tooManyAttempts($clave, 1)) {
            return back()->withErrors(['resend' => 'Espera un minuto antes de solicitar otro código.']);
        }
        RateLimiter::hit($clave, 60);
        if ($id && ($usuario = Usuario::find($id))) {
            $this->emitir($usuario, $request);
        }

        return back()->with('status', self::AVISO);
    }

    private function identificar(string $input): ?Usuario
    {
        $usuario = Usuario::where('nombre_usuario', $input)->first();
        if ($usuario || ! filter_var($input, FILTER_VALIDATE_EMAIL)) {
            return $usuario;
        }

        $consulta = Usuario::query();
        if (Usuario::tiposDisponibles()) {
            $consulta->whereRaw('lower(correo_seguridad) = ?', [mb_strtolower($input)]);
        } else {
            $consulta->whereHas('persona', fn ($p) => $p->whereRaw('lower(email) = ?', [mb_strtolower($input)]));
        }
        $coincidencias = $consulta->limit(2)->get();

        return $coincidencias->count() === 1 ? $coincidencias->first() : null;
    }

    private function admiteRecuperacion(?Usuario $usuario): bool
    {
        return $usuario && $usuario->estado === 'ACTIVO' && $usuario->hasVerifiedEmail()
            && filter_var($usuario->correoDeSeguridad(), FILTER_VALIDATE_EMAIL);
    }

    private function emitir(Usuario $usuario, Request $request): bool
    {
        if (! $this->admiteRecuperacion($usuario)) {
            return false;
        }

        $otp = sprintf('%06d', random_int(100000, 999999));
        DB::table('password_reset_tokens')->upsert([
            'email' => $this->claveToken($usuario),
            'token' => Hash::make($otp),
            'created_at' => now(),
        ], ['email'], ['token', 'created_at']);

        try {
            Mail::to($usuario->correoDeSeguridad())->send(new PasswordResetOtpMail(
                $otp, $usuario->nombre_usuario, $usuario->nombre_completo, 15,
            ));
        } catch (\Throwable) {
            logger()->warning('Falló el envío de recuperación de contraseña.', ['id_usuario' => $usuario->getKey()]);
        }

        if (app()->isLocal() && config('mail.default') === 'log') {
            $request->session()->put('dev_otp', $otp);
        }

        return true;
    }

    private function claveToken(Usuario $usuario): string
    {
        // La columna histórica es la clave de almacenamiento. Se vincula a cuenta y correo de seguridad.
        return 'cuenta:'.$usuario->getKey().':'.hash('sha256', mb_strtolower((string) $usuario->correoDeSeguridad()));
    }
}
