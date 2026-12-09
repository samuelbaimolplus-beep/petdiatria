<?php

namespace App\Modulos\AdministracionSeguridad\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Modulos\AdministracionSeguridad\Models\Configuracion;
use App\Modulos\AdministracionSeguridad\Models\Usuario;
use App\Modulos\AdministracionSeguridad\Services\AuditService;
use App\Modulos\AdministracionSeguridad\Services\TotpService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

class PerfilWebController extends Controller
{
    /**
     * Muestra la pantalla de perfil del usuario autenticado.
     */
    public function index(Request $request, TotpService $totpService): View
    {
        /** @var Usuario $currentUser */
        $currentUser = Auth::user();
        $currentUser->loadMissing(['persona.profesional', 'roles']);

        $pending2FaSecret = null;
        $otpAuthUri = null;

        // Si el usuario solicitó configurar 2FA y no lo tiene activo aún
        if (! $currentUser->hasTwoFactorEnabled()) {
            $pending2FaSecret = session('two_factor_pending_secret');
            if (! $pending2FaSecret) {
                $pending2FaSecret = $totpService->generateSecret();
                session(['two_factor_pending_secret' => $pending2FaSecret]);
            }

            $clinicaNombre = Configuracion::get('clinica_nombre', 'La Petdiatria');
            $otpAuthUri = $totpService->getOtpAuthUri(
                $clinicaNombre,
                $currentUser->nombre_usuario,
                $pending2FaSecret
            );
        }

        return view('perfil.index', [
            'usuario' => $currentUser,
            'persona' => $currentUser->persona,
            'profesional' => $currentUser->esCliente() ? null : $currentUser->persona?->profesional,
            'pending2FaSecret' => $pending2FaSecret,
            'otpAuthUri' => $otpAuthUri,
        ]);
    }

    /**
     * Actualiza el correo electrónico y teléfono de contacto del usuario.
     */
    public function update(Request $request): RedirectResponse
    {
        /** @var Usuario $currentUser */
        $currentUser = Auth::user();
        $persona = $currentUser->persona;

        if (! $persona) {
            abort(404, 'No se encontró la persona vinculada a este usuario.');
        }

        // SEC-02: Exigir contraseña actual para autorizar cambios en el correo de seguridad
        $validated = $request->validate([
            'email' => [
                'required',
                'email',
                'max:100',
                Rule::unique('personas', 'email')->ignore($persona->id_persona, 'id_persona'),
            ],
            'telefono' => ['nullable', 'string', 'max:20'],
            'current_password' => ['required', 'current_password'],
        ], [
            'email.required' => 'El correo electrónico es obligatorio para la seguridad y recuperación de cuenta.',
            'email.email' => 'Ingresa un correo electrónico válido.',
            'email.unique' => 'Este correo electrónico ya está enlazado a otra cuenta.',
            'current_password.required' => 'Debes ingresar tu contraseña actual para autorizar cambios en tus datos de seguridad.',
            'current_password.current_password' => 'La contraseña actual ingresada es incorrecta.',
        ]);

        $oldEmail = $persona->email;
        \Illuminate\Support\Facades\DB::transaction(function () use ($persona, $currentUser, $validated): void {
            $identidad = $persona->newQuery()->whereKey($persona->getKey())->lockForUpdate()->firstOrFail();
            if ($identidad->usuarios()->count() > 1 && $identidad->email !== $validated['email']) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'email' => 'El correo de contacto es compartido. Solicita una revisión administrativa para cambiarlo.',
                ]);
            }

            $emailCambio = $identidad->email !== $validated['email'];
            $identidad->update(['email' => $validated['email'], 'telefono' => $validated['telefono'] ?? null]);
            if ($emailCambio && Usuario::tiposDisponibles()) {
                $currentUser->update(['correo_seguridad' => $validated['email']]);
            }
        });

        if ($oldEmail !== $validated['email']) {
            AuditService::log('CAMBIO_CORREO_PERFIL', 'PERFIL', [
                'email_anterior' => $oldEmail,
                'email_nuevo' => $validated['email'],
            ], $currentUser);
        }

        return back()->with('success_perfil', 'Tus datos de contacto han sido actualizados. Los códigos OTP de seguridad se enviarán a tu nuevo correo.');
    }

    /**
     * Cambia la contraseña del usuario con verificación de Have I Been Pwned y complejidad.
     */
    public function updatePassword(Request $request): RedirectResponse
    {
        /** @var Usuario $currentUser */
        $currentUser = Auth::user();

        $request->validate([
            'current_password' => ['required', 'string'],
            'password' => ['required', 'string', 'confirmed', 'different:current_password', Password::defaults()],
        ], [
            'current_password.required' => 'Debes ingresar tu contraseña actual.',
            'password.required' => 'La nueva contraseña es obligatoria.',
            'password.confirmed' => 'La confirmación de la contraseña no coincide.',
            'password.different' => 'La nueva contraseña debe ser distinta a la actual.',
        ]);

        if (! Hash::check($request->input('current_password'), $currentUser->password_hash)) {
            return back()->withErrors([
                'current_password' => 'La contraseña actual no es correcta.',
            ]);
        }

        $newHash = Hash::make($request->input('password'));
        $currentUser->update([
            'password_hash' => $newHash,
        ]);

        // SEC-09: Actualizar hash en la sesión actual y revocar sesiones en otros navegadores/dispositivos
        $request->session()->put('auth_password_hash', $newHash);
        $request->session()->regenerate(true);

        \App\Modulos\AdministracionSeguridad\Models\RegistroAcceso::where('id_usuario', $currentUser->id_usuario)
            ->where('estado', 'ACTIVA')
            ->where('session_id', '!=', $request->session()->getId())
            ->update(['estado' => 'REVOCADA', 'fecha_hora_cierre' => now()]);

        AuditService::log('CAMBIO_CONTRASENA_PROPIA', 'PERFIL', ['usuario' => $currentUser->nombre_usuario], $currentUser);

        return back()->with('success_password', '¡Tu contraseña ha sido actualizada con éxito bajo los nuevos estándares de seguridad!');
    }

    /**
     * Confirma y activa la autenticación de dos factores (2FA TOTP).
     */
    public function confirmTwoFactor(Request $request, TotpService $totpService): RedirectResponse
    {
        /** @var Usuario $currentUser */
        $currentUser = Auth::user();

        $request->validate([
            'code' => ['required', 'string', 'size:6'],
        ], [
            'code.required' => 'Ingresa el código de 6 dígitos que muestra tu aplicación autenticadora.',
            'code.size' => 'El código debe tener exactamente 6 dígitos.',
        ]);

        $pendingSecret = session('two_factor_pending_secret');
        if (! $pendingSecret) {
            return back()->withErrors(['two_factor' => 'La sesión de configuración de 2FA ha expirado. Recarga la página.']);
        }

        if (! $totpService->verifyCode($pendingSecret, $request->input('code'))) {
            return back()->withErrors(['two_factor' => 'Código de verificación incorrecto o expirado. Revisa la hora de tu teléfono.']);
        }

        $recoveryCodes = $totpService->generateRecoveryCodes();
        // SEC-15: Almacenar los códigos de recuperación con hash individual
        $hashedRecoveryCodes = array_map(fn ($c) => Hash::make($c), $recoveryCodes);

        $currentUser->update([
            'two_factor_secret' => $pendingSecret,
            'two_factor_confirmed_at' => now(),
            'two_factor_recovery_codes' => $hashedRecoveryCodes,
        ]);

        session()->forget('two_factor_pending_secret');

        AuditService::log('ACTIVACION_2FA', 'PERFIL', ['usuario' => $currentUser->nombre_usuario], $currentUser);

        return back()
            ->with('success_2fa', '¡Autenticación de Dos Factores (2FA) activada exitosamente!')
            ->with('recovery_codes', $recoveryCodes);
    }

    /**
     * Desactiva la autenticación de dos factores previa validación de contraseña.
     */
    public function disableTwoFactor(Request $request): RedirectResponse
    {
        /** @var Usuario $currentUser */
        $currentUser = Auth::user();

        $request->validate([
            'current_password' => ['required', 'string'],
        ], [
            'current_password.required' => 'Debes ingresar tu contraseña actual para desactivar 2FA.',
        ]);

        if (! Hash::check($request->input('current_password'), $currentUser->password_hash)) {
            return back()->withErrors(['current_password_2fa' => 'Contraseña incorrecta. No se pudo desactivar el 2FA.']);
        }

        $currentUser->update([
            'two_factor_secret' => null,
            'two_factor_confirmed_at' => null,
            'two_factor_recovery_codes' => null,
        ]);

        AuditService::log('DESACTIVACION_2FA', 'PERFIL', ['usuario' => $currentUser->nombre_usuario], $currentUser);

        return back()->with('success_2fa', 'La autenticación de dos factores ha sido desactivada.');
    }
}
