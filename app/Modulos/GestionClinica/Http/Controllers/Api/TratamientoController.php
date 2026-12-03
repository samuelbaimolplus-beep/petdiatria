<?php

namespace App\Modulos\GestionClinica\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modulos\AdministracionSeguridad\Services\AuditService;
use App\Modulos\GestionClinica\Http\Resources\TratamientoResource;
use App\Modulos\GestionClinica\Models\AtencionVeterinaria;
use App\Modulos\GestionClinica\Models\Tratamiento;
use App\Modulos\GestionClinica\Services\DatosTratamiento;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;

class TratamientoController extends Controller
{
    /**
     * Lista de tratamientos con sus relaciones principales.
     */
    public function index(): AnonymousResourceCollection
    {
        $tratamiento = Tratamiento::with('paciente')
            ->orderByDesc('id_tratamiento')
            ->paginate(15);

        return TratamientoResource::collection($tratamiento);
    }

    /**
     * Detalle de un registro.
     */
    public function show(Tratamiento $tratamiento): TratamientoResource
    {
        $tratamiento->load('paciente', 'cargos');

        return new TratamientoResource($tratamiento);
    }

    /**
     * Registra un nuevo registro.
     */
    public function store(Request $request): TratamientoResource
    {
        $v = $request->validate(['id_atencion' => ['required', 'integer', 'exists:atencion_veterinarias,id_atencion'], 'id_paciente' => ['required', 'integer', 'exists:pacientes,id_paciente']]);
        $vet = AtencionVeterinaria::findOrFail($v['id_atencion']);
        abort_unless((int) $vet->atencion->id_paciente === (int) $v['id_paciente'], 422, 'La atención no pertenece al paciente.');
        $tratamiento = DB::transaction(function () use ($request, $v, $vet) {
            $trat = Tratamiento::create(app(DatosTratamiento::class)->validar($request->all()) + ['id_paciente' => $v['id_paciente']]);
            $vet->tratamientos()->attach($trat->id_tratamiento, ['tipo_relacion' => 'PRESCRIPCION']);
            AuditService::log('REGISTRAR_TRATAMIENTO', 'HISTORIAL', ['id_atencion' => $vet->id_atencion], $trat);

            return $trat;
        });

        return new TratamientoResource($tratamiento);
    }

    /**
     * Actualiza un registro existente.
     */
    public function update(Request $request, Tratamiento $tratamiento): TratamientoResource
    {
        if ($request->filled('id_paciente')) {
            abort_unless((int) $request->id_paciente === (int) $tratamiento->id_paciente, 422, 'No se puede trasladar un tratamiento a otro paciente.');
        }
        if ($request->filled('id_atencion')) {
            abort_unless($tratamiento->atencionesVeterinarias()->where('atencion_veterinarias.id_atencion', $request->id_atencion)->exists(), 404);
        }
        $antes = $tratamiento->toArray();
        $tratamiento->update(app(DatosTratamiento::class)->validar($request->all(), $tratamiento));
        AuditService::log('MODIFICAR_TRATAMIENTO', 'HISTORIAL', ['antes' => $antes], $tratamiento);

        return new TratamientoResource($tratamiento);
    }

    /**
     * Elimina un registro.
     */
    public function destroy(Tratamiento $tratamiento): JsonResponse
    {
        $tratamiento->delete();

        return response()->json(['message' => 'Tratamiento eliminado']);
    }
}
