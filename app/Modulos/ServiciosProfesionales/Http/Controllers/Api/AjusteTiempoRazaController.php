<?php

namespace App\Modulos\ServiciosProfesionales\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modulos\ServiciosProfesionales\Http\Resources\AjusteTiempoRazaResource;
use App\Modulos\ServiciosProfesionales\Models\AjusteTiempoRaza;
use App\Modulos\ServiciosProfesionales\Models\TiempoEstimado;
use App\Modulos\ServiciosProfesionales\Services\GestionServicios;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class AjusteTiempoRazaController extends Controller
{
    /**
     * Lista de ajustes_tiempo_razas con sus relaciones principales.
     */
    public function index(): AnonymousResourceCollection
    {
        $ajusteTiempoRaza = AjusteTiempoRaza::with('tiempoEstimado', 'raza')
            ->orderByDesc('id_ajuste')
            ->paginate(15);

        return AjusteTiempoRazaResource::collection($ajusteTiempoRaza);
    }

    /**
     * Detalle de un registro.
     */
    public function show(AjusteTiempoRaza $ajusteTiempoRaza): AjusteTiempoRazaResource
    {
        $ajusteTiempoRaza->load('tiempoEstimado', 'raza');

        return new AjusteTiempoRazaResource($ajusteTiempoRaza);
    }

    /**
     * Registra un nuevo registro.
     */
    public function store(Request $request)
    {
        $v = $request->validate(['id_tiempo_estimado' => 'required|integer|exists:tiempos_estimados,id_tiempo_estimado', 'id_raza' => 'required|integer|exists:razas,id_raza', 'duracion_minutos' => 'required|integer|min:5|max:480']);
        $r = TiempoEstimado::findOrFail($v['id_tiempo_estimado']);
        $lista = $r->ajustesTiempoRaza()->get(['id_raza', 'duracion_minutos'])->toArray();
        $lista[] = ['id_raza' => $v['id_raza'], 'duracion_minutos' => $v['duracion_minutos']];
        app(GestionServicios::class)->regla($r->servicio, ['ajustes' => $lista], $r);

        return new AjusteTiempoRazaResource($r->ajustesTiempoRaza()->where('id_raza', $v['id_raza'])->firstOrFail());
    }

    /**
     * Actualiza un registro existente.
     */
    public function update(Request $request, AjusteTiempoRaza $ajusteTiempoRaza)
    {
        $r = $ajusteTiempoRaza->tiempoEstimado;
        $lista = $r->ajustesTiempoRaza()->where('id_ajuste', '!=', $ajusteTiempoRaza->id_ajuste)->get(['id_raza', 'duracion_minutos'])->toArray();
        if ($request->filled('id_tiempo_estimado') && (int) $request->id_tiempo_estimado !== (int) $r->id_tiempo_estimado) {
            abort(422);
        }$v = $request->validate(['id_raza' => 'sometimes|integer|exists:razas,id_raza', 'duracion_minutos' => 'sometimes|integer|min:5|max:480']);
        $id = $v['id_raza'] ?? $ajusteTiempoRaza->id_raza;
        $lista[] = ['id_raza' => $id, 'duracion_minutos' => $v['duracion_minutos'] ?? $ajusteTiempoRaza->duracion_minutos];
        app(GestionServicios::class)->regla($r->servicio, ['ajustes' => $lista], $r);

        return new AjusteTiempoRazaResource($r->ajustesTiempoRaza()->where('id_raza', $id)->firstOrFail());
    }

    /**
     * Elimina un registro.
     */
    public function destroy(AjusteTiempoRaza $ajusteTiempoRaza)
    {
        $r = $ajusteTiempoRaza->tiempoEstimado;
        $lista = $r->ajustesTiempoRaza()->where('id_ajuste', '!=', $ajusteTiempoRaza->id_ajuste)->get(['id_raza', 'duracion_minutos'])->toArray();
        app(GestionServicios::class)->regla($r->servicio, ['ajustes' => $lista], $r);

        return response()->json(['message' => 'Ajuste retirado']);
    }
}
