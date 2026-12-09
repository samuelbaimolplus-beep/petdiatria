<?php

namespace App\Modulos\Integraciones\Http\Controllers\Api;

use App\Modulos\ClientesMascotas\Models\Especie;
use App\Modulos\ClientesMascotas\Models\Paciente;
use App\Modulos\ClientesMascotas\Models\Propietario;
use App\Modulos\ClientesMascotas\Models\Raza;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class MascotaN8nController
{
    private const CAMPOS = ['id_paciente', 'nombre', 'id_raza', 'id_especie_sin_raza', 'pendiente_validacion', 'estado'];

    public function index(Request $request): JsonResponse
    {
        /** @var Propietario $propietario */
        $propietario = $request->attributes->get('propietario_n8n');
        $mascotas = $propietario->pacientes()->orderBy('nombre')->orderBy('id_paciente')->get(self::CAMPOS);

        return response()->json(['mascotas' => $mascotas]);
    }

    public function razas(Request $request): JsonResponse
    {
        $datos = $request->validate(['nombre' => ['required', 'string', 'min:2', 'max:60']]);
        $busqueda = addcslashes(mb_strtolower($datos['nombre']), '\\%_');
        $razas = Raza::query()->with('especie:id_especie,nombre')
            ->whereRaw('LOWER(nombre) LIKE ?', ['%'.$busqueda.'%'])
            ->orderBy('nombre')->limit(12)->get(['id_raza', 'nombre', 'id_especie']);

        return response()->json(['razas' => $razas]);
    }

    public function especies(): JsonResponse
    {
        return response()->json(['especies' => Especie::orderBy('nombre')->orderBy('id_especie')->get(['id_especie', 'nombre'])]);
    }

    public function store(Request $request): JsonResponse
    {
        /** @var Propietario $propietario */
        $propietario = $request->attributes->get('propietario_n8n');
        $datos = $request->validate([
            'nombre' => ['required', 'string', 'max:50'],
            'id_especie' => ['required', 'integer', 'exists:especies,id_especie'],
            'clave' => ['required', 'string', 'max:100'],
        ]);

        $mascota = DB::transaction(function () use ($propietario, $datos): Paciente {
            Propietario::whereKey($propietario->getKey())->lockForUpdate()->firstOrFail();
            $existente = $propietario->pacientes()->where('clave_registro_n8n', $datos['clave'])->first();
            $huella = hash('sha256', json_encode([$datos['nombre'], (int) $datos['id_especie']], JSON_THROW_ON_ERROR));
            if ($existente) {
                abort_unless($existente->huella_registro_n8n === $huella, 409, 'La clave ya corresponde a otro registro.');

                return $existente;
            }

            $mascota = $propietario->pacientes()->make([
                'nombre' => $datos['nombre'],
                'estado' => 'ACTIVO',
            ]);
            $mascota->id_especie_sin_raza = $datos['id_especie'];
            $mascota->pendiente_validacion = true;
            $mascota->clave_registro_n8n = $datos['clave'];
            $mascota->huella_registro_n8n = $huella;
            $mascota->save();

            return $mascota;
        }, 3);

        return response()->json(['mascota' => $mascota->only(self::CAMPOS)], $mascota->wasRecentlyCreated ? 201 : 200);
    }

    public function show(Request $request, string $id): JsonResponse
    {
        /** @var Propietario $propietario */
        $propietario = $request->attributes->get('propietario_n8n');
        $mascota = $propietario->pacientes()->find((int) $id, self::CAMPOS);

        if ($mascota === null) {
            return response()->json(['message' => 'Mascota no encontrada.'], 404);
        }

        return response()->json(['mascota' => $mascota]);
    }
}
