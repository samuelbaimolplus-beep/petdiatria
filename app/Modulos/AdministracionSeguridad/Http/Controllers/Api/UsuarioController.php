<?php

namespace App\Modulos\AdministracionSeguridad\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modulos\AdministracionSeguridad\Http\Resources\UsuarioResource;
use App\Modulos\AdministracionSeguridad\Models\Usuario;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class UsuarioController extends Controller
{
    /**
     * Lista de usuarios con sus relaciones principales.
     */
    public function index(): AnonymousResourceCollection
    {
        $usuario = Usuario::with('persona')
            ->orderByDesc('id_usuario')
            ->paginate(15);

        return UsuarioResource::collection($usuario);
    }

    /**
     * Detalle de un registro.
     */
    public function show(Usuario $usuario): UsuarioResource
    {
        $usuario->load('persona', 'cierresCaja', 'ventas', 'movimientoInventarios', 'devolucionesPago');

        return new UsuarioResource($usuario);
    }

    /**
     * Registra un nuevo registro con hash seguro del lado del servidor (SEC-19).
     */
    public function store(Request $request): UsuarioResource
    {
        $unico = Rule::unique('usuarios', 'id_persona');
        if (Usuario::tiposDisponibles()) {
            $unico->where('tipo_cuenta', Usuario::INTERNO);
        }
        $validated = $request->validate([
            'id_persona' => ['required', 'integer', 'exists:personas,id_persona', $unico],
            'nombre_usuario' => ['required', 'string', 'max:50', 'unique:usuarios,nombre_usuario'],
            'password' => ['required', 'string', Password::defaults()],
            'estado' => ['nullable', 'string', 'max:20'],
            'ultimo_acceso' => ['nullable', 'date'],
        ]);

        $validated['password_hash'] = Hash::make($validated['password']);
        unset($validated['password']);

        $usuario = Usuario::create($validated);

        return new UsuarioResource($usuario);
    }

    /**
     * Actualiza un registro existente con validación de contraseña.
     */
    public function update(Request $request, Usuario $usuario): UsuarioResource
    {
        abort_if($usuario->esCliente(), 403);
        $unico = Rule::unique('usuarios', 'id_persona')->ignore($usuario->id_usuario, 'id_usuario');
        if (Usuario::tiposDisponibles()) {
            $unico->where('tipo_cuenta', Usuario::INTERNO);
        }
        $validated = $request->validate([
            'id_persona' => ['sometimes', 'integer', 'exists:personas,id_persona', $unico],
            'nombre_usuario' => ['sometimes', 'string', 'max:50', Rule::unique('usuarios', 'nombre_usuario')->ignore($usuario->id_usuario, 'id_usuario')],
            'password' => ['nullable', 'string', Password::defaults()],
            'estado' => ['nullable', 'string', 'max:20'],
            'ultimo_acceso' => ['nullable', 'date'],
        ]);

        if (! empty($validated['password'])) {
            $validated['password_hash'] = Hash::make($validated['password']);
        }
        unset($validated['password']);

        if (isset($validated['id_persona']) && (int) $validated['id_persona'] !== (int) $usuario->id_persona) {
            abort_if(Usuario::tiposDisponibles(), 422, 'La identidad de una cuenta existente debe revisarse por separado.');
        }
        $usuario->update($validated);

        return new UsuarioResource($usuario);
    }

    /**
     * Aplica baja lógica al usuario.
     */
    public function destroy(Usuario $usuario): JsonResponse
    {
        abort_if($usuario->esCliente() && ! $usuario->hasVerifiedEmail(), 409, 'La cuenta está pendiente de activación.');
        $usuario->update(['estado' => 'INACTIVO']);

        return response()->json(['message' => 'Usuario desactivado correctamente']);
    }
}
