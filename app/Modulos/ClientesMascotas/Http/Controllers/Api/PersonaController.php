<?php

namespace App\Modulos\ClientesMascotas\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modulos\ClientesMascotas\Http\Resources\PersonaResource;
use App\Modulos\ClientesMascotas\Models\Persona;
use App\Modulos\ClientesMascotas\Services\DocumentoPersona;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

class PersonaController extends Controller
{
    /**
     * Lista de personas con sus relaciones principales.
     */
    public function index(): AnonymousResourceCollection
    {
        // SEC-02: Limitar el listado en módulo de clientes a propietarios o sin cuentas de usuario del personal
        $persona = Persona::query()
            ->where(function ($q) {
                $q->whereHas('propietario')->orDoesntHave('usuarios');
            })
            ->orderByDesc('id_persona')
            ->paginate(15);

        return PersonaResource::collection($persona);
    }

    /**
     * Detalle de un registro.
     */
    public function show(Persona $persona): PersonaResource
    {
        $persona->load('propietario', 'profesional', 'usuarios');

        return new PersonaResource($persona);
    }

    /**
     * Registra un nuevo registro.
     */
    public function store(Request $request): PersonaResource
    {
        $validated = $request->validate([
            'documento' => ['required', 'string', 'max:50', 'unique:personas,documento'],
            'nombre' => ['required', 'string', 'max:100'],
            'apellido1' => ['required', 'string', 'max:100'],
            'apellido2' => ['nullable', 'string', 'max:100'],
            'telefono' => ['nullable', 'string', 'max:20'],
            'email' => ['nullable', 'string', 'max:100'],
            'direccion' => ['nullable', 'string', 'max:255'],
        ], ['documento.unique' => DocumentoPersona::DUPLICADO]);

        $persona = DocumentoPersona::guardar(fn () => Persona::create($validated));

        return new PersonaResource($persona);
    }

    /**
     * Actualiza un registro existente.
     */
    public function update(Request $request, Persona $persona): PersonaResource
    {
        // SEC-02: Prohibir alterar datos de personas vinculadas a usuarios del sistema desde clientes
        if ($persona->usuarios()->exists()) {
            abort(403, 'No está permitido modificar datos de identidad o correo de cuentas de usuario desde este recurso operativo.');
        }

        $validated = $request->validate([
            'documento' => ['sometimes', 'string', 'max:50', Rule::unique('personas', 'documento')->ignore($persona->id_persona, 'id_persona')],
            'nombre' => ['sometimes', 'string', 'max:100'],
            'apellido1' => ['sometimes', 'string', 'max:100'],
            'apellido2' => ['nullable', 'string', 'max:100'],
            'telefono' => ['nullable', 'string', 'max:20'],
            'email' => ['nullable', 'string', 'max:100'],
            'direccion' => ['nullable', 'string', 'max:255'],
        ], ['documento.unique' => DocumentoPersona::DUPLICADO]);

        DocumentoPersona::guardar(fn () => $persona->update($validated));

        return new PersonaResource($persona);
    }

    /**
     * Elimina un registro.
     */
    public function destroy(Persona $persona): JsonResponse
    {
        // SEC-02: Impedir eliminación de personas asociadas a usuarios o personal
        if ($persona->usuarios()->exists() || $persona->profesional()->exists()) {
            abort(403, 'No se puede eliminar una persona vinculada al personal o a un usuario del sistema.');
        }

        $persona->delete();

        return response()->json(['message' => 'Persona eliminada exitosamente.']);
    }
}
