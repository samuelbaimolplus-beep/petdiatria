<?php

namespace App\Modulos\ServiciosEspeciales\Http\Controllers\Web;

use App\Modulos\AdministracionSeguridad\Models\Rol;
use App\Modulos\AdministracionSeguridad\Services\AuditService;
use App\Modulos\AgendaAtencion\Models\Cita;
use App\Modulos\AgendaAtencion\Services\AgendaCitas;
use App\Modulos\AgendaAtencion\Services\DuracionCita;
use App\Modulos\ServiciosEspeciales\Models\PlanificacionDomicilio;
use App\Modulos\ServiciosEspeciales\Models\ServicioDomicilio;
use App\Modulos\ServiciosEspeciales\Models\Vehiculo;
use App\Modulos\ServiciosEspeciales\Services\EjecutarRecorrido;
use App\Modulos\ServiciosEspeciales\Services\PlanificarDomicilio;
use App\Modulos\ServiciosProfesionales\Models\Profesional;
use App\Modulos\ServiciosProfesionales\Models\Servicio;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PlanificacionDomicilioController
{
    public function index(Request $request, PlanificarDomicilio $servicio)
    {
        abort_unless($servicio::habilitado(), 404);
        $filtro = $request->validate(['fecha' => ['nullable', 'date_format:Y-m-d']]);
        $dia = $servicio->fecha($filtro['fecha'] ?? today()->toDateString());
        $lunes = $dia->copy()->startOfWeek();
        $planes = PlanificacionDomicilio::visiblesPara($request->user())->with(['vehiculo', 'integrantes.persona', 'servicios'])
            ->where('inicio', '>=', $lunes)->where('inicio', '<', $lunes->copy()->addWeek())->orderBy('inicio')->get();
        $gestiona = $this->gestiona($request);

        return view('domicilios.planificaciones', compact('planes', 'dia', 'lunes', 'gestiona') + $this->catalogos($gestiona));
    }

    public function show(Request $request, PlanificacionDomicilio $planificacion, PlanificarDomicilio $servicio)
    {
        abort_unless(PlanificacionDomicilio::visiblesPara($request->user())->whereKey($planificacion)->exists(), 403);
        $planificacion->load(['vehiculo', 'integrantes.persona', 'integrantes.usuario', 'integrantes.servicios', 'servicios',
            'visitas.cita.paciente.propietario.persona', 'visitas.cita.detalleCitas.servicio', 'visitas.cita.atenciones']);
        $visitas = $planificacion->visitas->sortBy(fn ($v) => $v->cita->fecha_hora_inicio);
        $gestiona = $this->gestiona($request);
        $ejecuta = $planificacion->integrantes->contains('id_persona', $request->user()->id_persona)
            && $request->user()->hasRole('TRANSPORTE') && $request->user()->canAccessModule('servicio_domicilio', 'write');
        $conflictos = $gestiona && in_array($planificacion->estado, ['PROGRAMADO', 'EN_CURSO'], true)
            ? $servicio->erroresEquipo($planificacion->inicio, $planificacion->fin, $planificacion->integrantes,
                $planificacion->servicios->modelKeys(), $planificacion->vehiculo, $planificacion->getKey()) : [];

        return view('domicilios.planificacion', compact('planificacion', 'visitas', 'gestiona', 'ejecuta', 'conflictos') + $this->catalogos($gestiona));
    }

    public function guardar(Request $request, PlanificarDomicilio $servicio, ?PlanificacionDomicilio $planificacion = null): RedirectResponse
    {
        $servicio->gestionar($request->user());
        $datos = $this->bloque($request, [
            'id_vehiculo' => ['required', 'integer', 'exists:vehiculos,id_vehiculo'],
            'integrantes' => ['required', 'array', 'min:1'], 'integrantes.*' => ['integer', 'distinct', 'exists:profesionales,id_persona'],
            'traslado_minutos' => ['required', 'integer', 'min:1', 'max:180'],
            'observaciones' => ['nullable', 'string', 'max:500'],
        ]);
        $plan = $servicio->guardar($request->user(), $datos, $planificacion?->exists ? $planificacion : null);

        return redirect()->route('domicilios.planificaciones.show', $plan)->with('success', 'Planificación confirmada.');
    }

    public function sugerir(Request $request, PlanificarDomicilio $servicio)
    {
        $servicio->gestionar($request->user());
        $datos = $this->bloque($request, ['id_planificacion' => ['nullable', 'integer', 'exists:planificaciones_domicilio,id']]);

        return response()->json($servicio->sugerencias($servicio->fecha($datos['inicio']), $servicio->fecha($datos['fin']), $datos['servicios'], $datos['id_planificacion'] ?? null));
    }

    public function horarios(Request $request, PlanificarDomicilio $servicio, DuracionCita $duracion)
    {
        $servicio->gestionar($request->user());
        $d = $request->validate([
            'fecha' => ['required', 'date_format:Y-m-d'], 'id_paciente' => ['required', 'integer', 'exists:pacientes,id_paciente'],
            'servicios' => ['required', 'array', 'min:1'],
            'servicios.*' => ['integer', 'distinct', 'exists:servicios,id_servicio'],
        ]);

        return response()->json($servicio->opciones($servicio->fecha($d['fecha']), array_sum($duracion->calcular($d['id_paciente'], $d['servicios'])), $d['servicios'], $d['id_paciente']));
    }

    public function recorrido(Request $request, PlanificacionDomicilio $planificacion, EjecutarRecorrido $servicio): RedirectResponse
    {
        $datos = $request->validate(['accion' => ['required', 'in:iniciar,finalizar,cancelar']]);
        $servicio->recorrido($planificacion, $request->user(), $datos['accion']);

        return back()->with('success', 'Recorrido actualizado.');
    }

    public function visita(Request $request, PlanificacionDomicilio $planificacion, ServicioDomicilio $visita, EjecutarRecorrido $servicio): RedirectResponse
    {
        $datos = $request->validate(['accion' => ['required', 'in:desplazar,llegar,atender,salir,incidencia,resolver,cancelar'], 'incidencia' => ['nullable', 'string', 'max:500']]);
        $servicio->visita($planificacion, $visita, $request->user(), $datos['accion'], $datos['incidencia'] ?? null);

        return back()->with('success', 'Visita actualizada.');
    }

    public function reprogramar(Request $request, PlanificacionDomicilio $planificacion, ServicioDomicilio $visita, PlanificarDomicilio $servicio): RedirectResponse
    {
        $servicio->gestionar($request->user());
        $datos = $request->validate(['inicio' => ['required', 'date_format:Y-m-d\TH:i']]);
        $servicio->serializar(function () use ($planificacion, $visita, $datos, $servicio) {
            $plan = PlanificacionDomicilio::whereKey($planificacion)->lockForUpdate()->firstOrFail();
            $cita = Cita::whereKey($visita->id_cita)->lockForUpdate()->firstOrFail();
            $visita = $plan->visitas()->whereKey($visita)->lockForUpdate()->firstOrFail();
            if (! in_array($plan->estado, ['PROGRAMADO', 'EN_CURSO'], true) || $visita->estado !== 'PENDIENTE' || $cita->atenciones()->exists()) {
                $servicio->error('Solo se puede reprogramar una visita pendiente sin atención.');
            }
            $inicio = $servicio->fecha($datos['inicio']);
            $fin = $inicio->copy()->addSeconds((int) $cita->fecha_hora_inicio->diffInSeconds($cita->fecha_hora_fin));
            if (! $servicio->intervaloVisitaDisponible($plan, $inicio, $fin, $cita->getKey())) {
                $servicio->error('El horario compromete otra visita o el tiempo de traslado.');
            }
            app(AgendaCitas::class)->reservar($cita->id_profesional, $inicio, $fin, $cita->getKey(), function () use ($cita, $inicio, $fin) {
                $anterior = $cita->fecha_hora_inicio;
                $cita->update(['fecha_hora_inicio' => $inicio, 'fecha_hora_fin' => $fin]);
                AuditService::log('REPROGRAMAR_VISITA_DOMICILIO', 'DOMICILIOS', ['inicio_anterior' => $anterior, 'inicio' => $inicio], $cita);
                app(\App\Modulos\Integraciones\Services\EventosCitaN8n::class)->cita($cita, 'REPROGRAMADA');
            }, $plan->id_vehiculo, $cita->id_paciente, $plan->getKey());
        });

        return back()->with('success', 'Horario actualizado. Confirma el cambio con el propietario.');
    }

    public function habilitar(Request $request, Profesional $profesional): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor->isAdministrator() && $actor->canAccessModule('profesionales', 'write'), 403);
        $datos = $request->validate(['habilitado' => ['required', 'boolean']]);
        DB::transaction(function () use ($profesional, $datos) {
            $profesional = Profesional::whereKey($profesional)->lockForUpdate()->firstOrFail();
            $usuario = $profesional->usuario;
            $rol = Rol::where('nombre', 'TRANSPORTE')->first();
            if (! $usuario || ! $rol || ($datos['habilitado'] && $rol->estado !== 'ACTIVO')) {
                throw \Illuminate\Validation\ValidationException::withMessages(['habilitado' => 'El profesional necesita una cuenta interna y el rol TRANSPORTE debe estar activo.']);
            }
            if ($datos['habilitado']) {
                $usuario->roles()->syncWithoutDetaching([$rol->getKey()]);
            } else {
                $usuario->roles()->detach($rol->getKey());
            }
            AuditService::log('HABILITAR_DOMICILIO', 'PROFESIONALES', ['habilitado' => $datos['habilitado']], $profesional);
        });

        return back()->with('success', 'Habilitación actualizada.');
    }

    private function bloque(Request $request, array $reglas): array
    {
        return $request->validate($reglas + [
            'inicio' => ['required', 'date_format:Y-m-d\TH:i'],
            'fin' => ['required', 'date_format:Y-m-d\TH:i', 'after:inicio'],
            'servicios' => ['required', 'array', 'min:1'],
            'servicios.*' => ['integer', 'distinct', 'exists:servicios,id_servicio'],
        ]);
    }

    private function gestiona(Request $request): bool
    {
        return ServicioDomicilio::administra($request->user()) && $request->user()->canAccessModule('servicio_domicilio', 'write');
    }

    private function catalogos(bool $gestiona): array
    {
        return [
            'oferta' => $gestiona ? Servicio::esteticaDomicilio()->orderBy('nombre')->get() : collect(),
            'unidades' => $gestiona ? Vehiculo::where('estado', 'DISPONIBLE')->orderBy('placa')->get() : collect(),
        ];
    }
}
