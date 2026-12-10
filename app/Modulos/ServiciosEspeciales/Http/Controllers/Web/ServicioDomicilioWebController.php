<?php

namespace App\Modulos\ServiciosEspeciales\Http\Controllers\Web;

use App\Modulos\ServiciosEspeciales\Models\PlanificacionDomicilio;
use App\Modulos\ServiciosEspeciales\Services\PlanificarDomicilio;
use App\Http\Controllers\Controller;
use App\Modulos\AdministracionSeguridad\Models\Usuario;
use App\Modulos\AgendaAtencion\Models\Cita;
use App\Modulos\AgendaAtencion\Models\DetalleCita;
use App\Modulos\AgendaAtencion\Services\AgendaCitas;
use App\Modulos\AgendaAtencion\Services\DuracionCita;
use App\Modulos\ClientesMascotas\Models\Paciente;
use App\Modulos\ClientesMascotas\Services\SelectorPacientes;
use App\Modulos\ServiciosEspeciales\Models\ServicioDomicilio;
use App\Modulos\ServiciosEspeciales\Models\Vehiculo;
use App\Modulos\ServiciosProfesionales\Models\Profesional;
use App\Modulos\ServiciosProfesionales\Models\Servicio;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ServicioDomicilioWebController extends Controller
{
    /**
     * Listado e itinerario de estética móvil a domicilio.
     */
    public function index(Request $request): View
    {
        /** @var Usuario $currentUser */
        $currentUser = Auth::user();
        if (! $currentUser->canAccessModule('servicio_domicilio')) {
            abort(403, 'No tienes permisos para acceder a servicios a domicilio.');
        }

        $query = ServicioDomicilio::with([
            'vehiculo',
            'cita.paciente.propietario.persona',
            'cita.profesional.persona',
            'cita.detalleCitas.servicio',
            'cita.atenciones',
        ]);

        $query->visiblesPara($currentUser);

        // El personal operativo consulta sus asignaciones de hoy.
        $esPersonalOperativo = ! ServicioDomicilio::administra($currentUser);

        // Búsqueda por dirección, referencia, paciente o propietario
        if ($search = $request->input('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('direccion', 'ilike', "%{$search}%")
                    ->orWhere('referencia', 'ilike', "%{$search}%")
                    ->orWhereHas('cita.paciente', function ($qp) use ($search) {
                        $qp->where('nombre', 'ilike', "%{$search}%")
                            ->orWhereHas('propietario.persona', function ($qprop) use ($search) {
                                $qprop->where('nombre', 'ilike', "%{$search}%")
                                    ->orWhere('apellido1', 'ilike', "%{$search}%")
                                    ->orWhere('documento', 'ilike', "%{$search}%");
                            });
                    });
            });
        }

        // Filtro por Estado
        if ($estado = $request->input('estado')) {
            $estado === 'PENDIENTE'
                ? $query->where(fn ($q) => $q->where('estado', $estado)->orWhereNull('estado'))
                : $query->where('estado', $estado);
        }

        // Filtro por Fecha de la Cita
        if ($fecha = $request->input('fecha')) {
            $query->whereHas('cita', function ($q) use ($fecha) {
                $q->whereDate('fecha_hora_inicio', $fecha);
            });
        } elseif ($esPersonalOperativo && ! $request->has('todos')) {
            // El personal operativo ve hoy por defecto
            $query->whereHas('cita', function ($q) {
                $q->whereDate('fecha_hora_inicio', Carbon::today());
            });
        }

        $solicitudes = $query->orderByDesc('id_servicio_domicilio')->paginate(15)->withQueryString();

        // Indicadores de estética móvil
        $serviciosHoy = ServicioDomicilio::visiblesPara($currentUser)->whereHas('cita', function ($q) {
            $q->whereDate('fecha_hora_inicio', Carbon::today());
        })->count();

        $enRuta = ServicioDomicilio::visiblesPara($currentUser)->where('estado', 'EN_RUTA')->count();
        $completadosHoy = ServicioDomicilio::visiblesPara($currentUser)->where('estado', 'COMPLETADO')
            ->whereHas('cita', function ($q) {
                $q->whereDate('fecha_hora_inicio', Carbon::today());
            })->count();
        $pendientes = ServicioDomicilio::visiblesPara($currentUser)->where(function ($q) {
            $q->where('estado', 'PENDIENTE')->orWhereNull('estado');
        })->count();

        return view('domicilios.index', compact(
            'solicitudes',
            'serviciosHoy',
            'enRuta',
            'completadosHoy',
            'pendientes',
            'esPersonalOperativo'
        ));
    }

    /**
     * Formulario para solicitar estética móvil a domicilio.
     */
    public function create(): View
    {
        /** @var Usuario $currentUser */
        $currentUser = Auth::user();
        if (! $currentUser->canAccessModule('servicio_domicilio', 'write') || ! ServicioDomicilio::administra($currentUser)) {
            abort(403, 'No tienes permisos para registrar servicios a domicilio.');
        }

        $pacienteSeleccionado = app(SelectorPacientes::class)->seleccion(old('id_paciente'), conPropietario: true);
        $profesionales = Profesional::with('persona')->where('estado', 'ACTIVO')->get();
        $serviciosDomicilio = Servicio::esteticaDomicilio()
            ->get();

        $unidades = Vehiculo::where('estado', 'DISPONIBLE')->orderBy('placa')->get();

        $planificado = PlanificarDomicilio::operativa();
        return view($planificado ? 'domicilios.reservar-equipo' : 'domicilios.create', compact('pacienteSeleccionado', 'profesionales', 'serviciosDomicilio', 'unidades'));
    }

    /**
     * Almacena una nueva solicitud de servicio a domicilio vinculada a una cita.
     */
    public function store(Request $request): RedirectResponse|JsonResponse
    {
        $domicilio = $this->registrar($request);
        $duracion = (int) $domicilio->cita->fecha_hora_inicio->diffInMinutes($domicilio->cita->fecha_hora_fin);
        $mensaje = "Servicio de estética a domicilio #{$domicilio->id_servicio_domicilio} programado con éxito. Duración: {$duracion} minutos.";
        if ($request->expectsJson()) {
            return response()->json(['message' => $mensaje, 'id' => $domicilio->getKey(), 'refresh' => route('domicilios.index', absolute: false)], 201);
        }

        return redirect()->route('domicilios.index')->with('success', $mensaje);
    }

    public function registrar(Request $request): ServicioDomicilio
    {
        /** @var Usuario $currentUser */
        $currentUser = Auth::user();
        if (! $currentUser->canAccessModule('servicio_domicilio', 'write') || ! ServicioDomicilio::administra($currentUser)) {
            abort(403, 'No tienes permisos para registrar servicios a domicilio.');
        }

        $planificado = PlanificarDomicilio::operativa();
        $validated = $request->validate([
            'id_paciente' => ['required', 'integer', Rule::exists('pacientes', 'id_paciente')->where('estado', 'ACTIVO')],
            'id_vehiculo' => [$planificado ? 'exclude' : 'required', 'integer', 'exists:vehiculos,id_vehiculo'],
            'id_planificacion' => [$planificado ? 'required' : 'exclude', 'integer'],
            'id_profesional' => [$planificado ? 'exclude' : 'required', 'integer', Rule::exists('profesionales', 'id_persona')->where('estado', 'ACTIVO')],
            'fecha' => ['required', 'date'],
            'hora' => ['required', 'date_format:H:i'],
            'direccion' => ['required', 'string', 'max:255'],
            'referencia' => ['nullable', 'string', 'max:255'],
            'distancia_estimada' => ['nullable', 'numeric', 'min:0'],
            'costo_domicilio' => ['nullable', 'numeric', 'min:0'],
            'observaciones' => ['nullable', 'string', 'max:500'],
            'servicios' => ['required', 'array', 'min:1'],
            'servicios.*' => ['integer', 'distinct', Rule::exists('servicios', 'id_servicio')->where('estado', 'ACTIVO')->where('categoria', 'ESTETICA')->where('disponible_domicilio', true)],
        ]);

        $inicio = Carbon::parse($validated['fecha'].' '.$validated['hora'], AgendaCitas::ZONA);
        $duraciones = app(DuracionCita::class)->calcular((int) $validated['id_paciente'], $validated['servicios']);
        $fin = (clone $inicio)->addMinutes(array_sum($duraciones));

        $guardar = function () use ($validated, $inicio, $fin, $duraciones, $planificado) {
            $plan = $planificado ? PlanificacionDomicilio::with(['integrantes.persona', 'integrantes.servicios', 'integrantes.usuario', 'vehiculo', 'servicios'])
                ->whereKey($validated['id_planificacion'])->lockForUpdate()->firstOrFail() : null;
            if ($plan) {
                $planificador = app(PlanificarDomicilio::class);
                if (! in_array($plan->estado, ['PROGRAMADO', 'EN_CURSO'], true) || array_diff($validated['servicios'], $plan->servicios->modelKeys())
                    || ! $planificador->intervaloVisitaDisponible($plan, $inicio, $fin)) {
                    $planificador->error('El equipo no ofrece estos servicios o el horario ya no está disponible. Consulta nuevamente.');
                }
                if ($errores = $planificador->erroresEquipo($plan->inicio, $plan->fin, $plan->integrantes, $plan->servicios->modelKeys(), $plan->vehiculo, $plan->getKey())) {
                    throw ValidationException::withMessages(['planificacion' => $errores]);
                }
                $validated['id_vehiculo'] = $plan->id_vehiculo;
                $validated['id_profesional'] = $planificador->responsable($plan->integrantes, $validated['servicios']);
            }

            return app(AgendaCitas::class)->reservar((int) $validated['id_profesional'], $inicio, $fin, null, function () use ($validated, $inicio, $fin, $duraciones, $plan) {

                $paciente = Paciente::findOrFail($validated['id_paciente']);
                $profesional = Profesional::findOrFail($validated['id_profesional']);
                $ids = array_unique($validated['servicios']);
                if (! $paciente->id_propietario) {
                    throw ValidationException::withMessages(['id_paciente' => 'Asocie un propietario antes de programar el domicilio.']);
                }
                if (! $plan && $profesional->servicios()->whereIn('servicios.id_servicio', $ids)->esteticaDomicilio()->count() !== count($ids)) {
                    throw ValidationException::withMessages(['servicios' => 'El profesional debe estar habilitado para todos los servicios ofrecidos a domicilio.']);
                }

                // 1. Crear Cita con origen DOMICILIO
                $cita = Cita::create([
                    'id_paciente' => $validated['id_paciente'],
                    'id_profesional' => $validated['id_profesional'] ?? null,
                    'fecha_hora_inicio' => $inicio,
                    'fecha_hora_fin' => $fin,
                    'estado' => 'CONFIRMADA',
                    'origen' => 'DOMICILIO',
                ]);

                // 2. Asociar Servicios a la Cita
                foreach (array_unique($validated['servicios']) as $idServicio) {
                    $serv = Servicio::find($idServicio);
                    DetalleCita::create([
                        'id_cita' => $cita->id_cita,
                        'id_servicio' => $idServicio,
                        'costo_estimado' => $serv->precioParaEspecie($paciente->id_especie),
                        'tiempo_estimado_minutos' => $duraciones[$idServicio],
                    ]);
                }

                // 3. Crear Registro de Servicio a Domicilio
                $domicilio = ServicioDomicilio::create([
                    'id_cita' => $cita->id_cita,
                    'id_vehiculo' => $validated['id_vehiculo'],
                    'direccion' => $validated['direccion'],
                    'referencia' => $validated['referencia'] ?? null,
                    'distancia_estimada' => $validated['distancia_estimada'] ?? 5.0,
                    'costo_domicilio' => $validated['costo_domicilio'] ?? 30.00,
                    'estado' => 'PENDIENTE',
                    'notas_solicitud' => $validated['observaciones'] ?? null,
                ] + ($plan ? ['id_planificacion' => $plan->getKey()] : []));

                return $domicilio->setRelation('cita', $cita);
            }, (int) $validated['id_vehiculo'], (int) $validated['id_paciente'], $plan?->getKey());
        };

        return $planificado ? app(PlanificarDomicilio::class)->serializar($guardar) : $guardar();
    }

    /**
     * Actualiza el estado de la ruta o visita a domicilio.
     */
    public function cambiarEstado(Request $request, ServicioDomicilio $domicilio): RedirectResponse
    {
        /** @var Usuario $currentUser */
        $currentUser = Auth::user();
        if (! $currentUser->canAccessModule('servicio_domicilio', 'write')) {
            abort(403, 'No tienes permisos para modificar servicios a domicilio.');
        }

        $validated = $request->validate([
            'estado' => ['required', 'string', 'in:EN_RUTA,EN_DOMICILIO,EN_ATENCION,COMPLETADO,CANCELADO'],
        ]);
        $domicilio->cambiarEstado($validated['estado'], $currentUser);

        return redirect()->back()->with('success', "Estado del servicio actualizado a {$validated['estado']}.");
    }
}
