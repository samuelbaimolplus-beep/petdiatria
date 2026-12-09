<?php

namespace App\Modulos\AdministracionSeguridad\Http\Controllers\Web;

use App\Modulos\AdministracionSeguridad\Models\Usuario;
use App\Modulos\AdministracionSeguridad\Services\ActivarCuentaCliente;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

class ActivacionClienteController
{
    public function show(Request $request, Usuario $usuario, ActivarCuentaCliente $activacion): View
    {
        abort_unless($activacion->enlaceValido($usuario, (string) $request->query('token')), 403, 'El enlace de activación no está disponible.');

        return view('auth.activar-cliente', compact('usuario'));
    }

    public function store(Request $request, Usuario $usuario, ActivarCuentaCliente $activacion): RedirectResponse
    {
        $valido = $request->validate(['password' => ['required', 'string', 'confirmed', Password::defaults()]]);
        $activacion->completar($usuario, (string) $request->query('token'), $valido['password']);

        return redirect()->route('login')->with('status', 'Tu cuenta de cliente está activa. Ya puedes iniciar sesión.');
    }
}
