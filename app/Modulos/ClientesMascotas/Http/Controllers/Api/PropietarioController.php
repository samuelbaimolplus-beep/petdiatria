<?php

namespace App\Modulos\ClientesMascotas\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modulos\ClientesMascotas\Http\Resources\PropietarioResource;
use App\Modulos\ClientesMascotas\Models\Propietario;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class PropietarioController extends Controller
{
    private const DUPLICADO = 'El documento de esta persona ya está registrado como propietario.';

    /**
     * Lista de propietarios con sus relaciones principales.
     */
    public function index(): AnonymousResourceCollection
    {
        $propietario = Propietario::with('persona')
            ->orderByDesc('id_persona')
            ->paginate(15);

        return PropietarioResource::collection($propietario);
    }

    /**
     * Detalle de un registro.
     */
    public function show(Propietario $propietario): PropietarioResource
    {
        $propietario->load('persona', 'pacientes', 'cuenta', 'ventas');

        return new PropietarioResource($propietario);
    }

    /**
     * Registra un nuevo registro.
     */
    public function store(Request $request): PropietarioResource
    {
        $validated = $request->validate([
            'id_persona' => ['required', 'integer', 'exists:personas,id_persona', Rule::unique('propietarios', 'id_persona')],
        ], ['id_persona.unique' => self::DUPLICADO]);

        $propietario = $this->guardar(fn () => Propietario::create($validated));

        return new PropietarioResource($propietario);
    }

    /**
     * Actualiza un registro existente.
     */
    public function update(Request $request, Propietario $propietario): PropietarioResource
    {
        $validated = $request->validate([
            'id_persona' => ['sometimes', 'integer', 'exists:personas,id_persona',
                Rule::unique('propietarios', 'id_persona')->ignore($propietario->getKey(), 'id_persona')],
        ], ['id_persona.unique' => self::DUPLICADO]);

        $this->guardar(fn () => $propietario->update($validated));

        return new PropietarioResource($propietario);
    }

    /**
     * Elimina un registro.
     */
    public function destroy(Propietario $propietario): JsonResponse
    {
        $propietario->delete();

        return response()->json(['message' => 'Propietario eliminado']);
    }

    private function guardar(callable $operacion): mixed
    {
        try {
            return $operacion();
        } catch (UniqueConstraintViolationException $exception) {
            $detalle = $exception->errorInfo[2] ?? '';
            if (str_contains($detalle, '"propietarios_pkey"')
                || str_contains($detalle, 'UNIQUE constraint failed: propietarios.id_persona')) {
                throw ValidationException::withMessages(['id_persona' => self::DUPLICADO]);
            }

            throw $exception;
        }
    }
}
