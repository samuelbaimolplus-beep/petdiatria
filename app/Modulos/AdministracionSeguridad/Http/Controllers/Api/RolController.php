<?php

namespace App\Modulos\AdministracionSeguridad\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modulos\AdministracionSeguridad\Http\Resources\RolResource;
use App\Modulos\AdministracionSeguridad\Models\Rol;
use App\Modulos\AdministracionSeguridad\Services\PermisosSistema;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

class RolController extends Controller
{
    /**
     * Lista de roles con sus relaciones principales.
     */
    public function index(): AnonymousResourceCollection
    {
        $rol = Rol::query()
            ->orderByDesc('id_rol')
            ->paginate(15);

        return RolResource::collection($rol);
    }

    /**
     * Detalle de un registro.
     */
    public function show(Rol $rol): RolResource
    {
        return new RolResource($rol);
    }

    /**
     * Registra un nuevo registro.
     */
    public function store(Request $request): RolResource
    {
        $request->merge(['nombre' => PermisosSistema::nombre((string) $request->input('nombre'))]);
        $validated = $request->validate([
            'nombre' => ['required', 'string', 'max:50', 'unique:roles,nombre'],
            'descripcion' => ['nullable', 'string', 'max:255'],
        ]);

        $rol = Rol::create($validated + ['estado' => 'ACTIVO', 'permisos_configurados' => true]);

        return new RolResource($rol);
    }

    /**
     * Actualiza un registro existente.
     */
    public function update(Request $request, Rol $rol): RolResource
    {
        if ($request->has('nombre')) {
            $request->merge(['nombre' => PermisosSistema::nombre((string) $request->nombre)]);
        }
        $validated = $request->validate([
            'nombre' => ['sometimes', 'string', 'max:50', Rule::unique('roles', 'nombre')->ignore($rol->id_rol, 'id_rol')],
            'descripcion' => ['nullable', 'string', 'max:255'],
        ]);

        if (in_array($rol->nombre, ['SUPER_ADMIN', 'ADMIN', 'ADMINISTRADOR', 'VETERINARIO', 'RECEPCION', 'SPA', 'ESTETICO', 'TRANSPORTE'], true) && isset($validated['nombre']) && $validated['nombre'] !== $rol->nombre) {
            abort(422, 'Identificador del sistema protegido.');
        }
        $rol->update($validated);

        return new RolResource($rol);
    }

    /**
     * Elimina un registro.
     */
    public function destroy(Rol $rol): JsonResponse
    {
        abort_if($rol->isSuperAdmin() || $rol->usuarios()->exists(), 422, 'No se elimina un rol protegido o en uso.');
        $rol->delete();

        return response()->json(['message' => 'Rol eliminado']);
    }
}
