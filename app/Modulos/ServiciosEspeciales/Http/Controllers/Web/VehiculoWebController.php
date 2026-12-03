<?php

namespace App\Modulos\ServiciosEspeciales\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Modulos\ServiciosEspeciales\Models\ServicioDomicilio;
use App\Modulos\ServiciosEspeciales\Models\Vehiculo;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class VehiculoWebController extends Controller
{
    public function index(Request $request): View
    {
        $unidades = Vehiculo::orderBy('placa')->paginate(20);
        $puedeEditar = $request->user()->hasRole(['SUPER_ADMIN', 'ADMIN', 'ADMINISTRADOR']) && $request->user()->canAccessModule('servicio_domicilio', 'write');

        return view('domicilios.unidades', compact('unidades', 'puedeEditar'));
    }

    public function guardar(Request $request, ?Vehiculo $vehiculo = null): RedirectResponse
    {
        abort_unless($request->user()->hasRole(['SUPER_ADMIN', 'ADMIN', 'ADMINISTRADOR']) && $request->user()->canAccessModule('servicio_domicilio', 'write'), 403);
        $request->merge(['placa' => mb_strtoupper(trim((string) $request->input('placa')))]);
        $placa = $vehiculo?->exists
            ? Rule::unique('vehiculos', 'placa')->ignore($vehiculo->getKey(), 'id_vehiculo')
            : Rule::unique('vehiculos', 'placa');
        $datos = $request->validate([
            'placa' => ['required', 'string', 'max:30', $placa],
            'modelo' => ['required', 'string', 'max:100'],
            'estado' => ['required', 'in:DISPONIBLE,MANTENIMIENTO,INACTIVO'],
        ]);

        DB::transaction(function () use ($vehiculo, $datos) {
            $unidad = $vehiculo?->exists
                ? Vehiculo::whereKey($vehiculo->getKey())->lockForUpdate()->firstOrFail()
                : new Vehiculo;
            if ($unidad->exists && $datos['estado'] !== 'DISPONIBLE' && $unidad->solicitudes()
                ->where(fn ($q) => $q->whereNull('estado')->orWhereIn('estado', ServicioDomicilio::ACTIVOS))
                ->whereHas('cita', fn ($q) => $q->whereNotIn('estado', ['CANCELADA', 'INASISTENCIA', 'NO_ASISTIO'])->where('fecha_hora_fin', '>', now()))
                ->exists()) {
                throw ValidationException::withMessages(['estado' => 'Reprograme o cancele las solicitudes pendientes de esta unidad antes de cambiar su disponibilidad.']);
            }
            $unidad->fill($datos)->save();
        });

        return redirect()->route('domicilios.unidades.index')->with('success', 'Unidad móvil guardada.');
    }
}
