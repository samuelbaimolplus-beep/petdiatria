<?php

namespace App\Modulos\AgendaAtencion\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Modulos\AdministracionSeguridad\Models\Usuario;
use App\Modulos\AdministracionSeguridad\Services\AuditService;
use App\Modulos\AgendaAtencion\Models\BloqueoAgenda;
use App\Modulos\AgendaAtencion\Models\Cita;
use App\Modulos\AgendaAtencion\Models\DetalleCita;
use App\Modulos\AgendaAtencion\Services\AgendaCitas;
use App\Modulos\AgendaAtencion\Services\CancelarCita;
use App\Modulos\AgendaAtencion\Services\ConsultarDisponibilidad;
use App\Modulos\AgendaAtencion\Services\DuracionCita;
use App\Modulos\AgendaAtencion\Services\GestionAgenda;
use App\Modulos\ClientesMascotas\Models\Paciente;
use App\Modulos\ClientesMascotas\Services\SelectorPacientes;
use App\Modulos\Integraciones\Models\SolicitudCitaN8n;
use App\Modulos\Integraciones\Services\EventosCitaN8n;
use App\Modulos\ServiciosEspeciales\Models\Vehiculo;
use App\Modulos\ServiciosEspeciales\Models\ServicioDomicilio;
use App\Modulos\ServiciosEspeciales\Services\PlanificarDomicilio;
use App\Modulos\ServiciosProfesionales\Models\Profesional;
use App\Modulos\ServiciosProfesionales\Models\Servicio;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class CitaWebController extends Controller
{
    /**
     * Muestra la vista de agenda/calendario y listado de citas.
     */
    public function index(Request $request): View
    {
        /** @var Usuario $currentUser */
        $currentUser = Auth::user();

        if (! $currentUser->canAccessModule('citas')) {
            abort(403, 'No tienes permisos para acceder a la agenda de citas.');
        }

        $fechaSeleccionada = $request->input('fecha', Carbon::today()->format('Y-m-d'));
        $fecha = Carbon::parse($fechaSeleccionada);
        $vista = $request->input('vista', 'dia'); // 'dia', 'semana', 'lista'
        $profesionalId = $request->input('profesional');
        $estado = $request->input('estado');
        $search = $request->input('search');

        // Consulta base con relaciones necesarias
        $query = Cita::with([
            'paciente.propietario.persona',
            'paciente.raza.especie', 'paciente.especieSinRaza',
            'profesional.persona',
            'detalleCitas.servicio',
            'servicioDomicilio',
            'atenciones:id_atencion,id_cita,estado',
        ]);

        if ($search) {
            $query->where(function ($q) use ($search) {
                $q->whereHas('paciente', function ($qp) use ($search) {
                    $qp->where('nombre', 'ilike', "%{$search}%");
                })->orWhereHas('paciente.propietario.persona', function ($qprop) use ($search) {
                    $qprop->where('nombre', 'ilike', "%{$search}%")
                        ->orWhere('apellido1', 'ilike', "%{$search}%")
                        ->orWhere('documento', 'ilike', "%{$search}%");
                });
            });
        }

        if (\Illuminate\Support\Facades\Schema::hasTable('sesiones_suscripcion')) {
            $query->addSelect(['id_sesion_contratada' => DB::table('sesiones_suscripcion')
                ->select('id_sesion')->whereColumn('id_cita', 'citas.id_cita')->limit(1)]);
        }

        if ($profesionalId) {
            $query->where('id_profesional', $profesionalId);
        }

        if ($request->integer('cita')) {
            $query->whereKey($request->integer('cita'));
        }
        if ($estado) {
            match ($estado) {
                'AGENDA_ACTIVA' => $query->whereIn('estado', Cita::ESTADOS_PROGRAMADOS),
                'INASISTENCIA' => $query->whereIn('estado', ['INASISTENCIA', 'NO_ASISTIO']),
                default => $query->where('estado', $estado),
            };
        }

        // Rango de fechas segÃºn la vista
        if ($vista === 'semana') {
            $inicioSemana = $fecha->copy()->startOfWeek();
            $finSemana = $fecha->copy()->endOfWeek();
            $query->whereBetween('fecha_hora_inicio', [
                $inicioSemana->copy()->startOfDay(),
                $finSemana->copy()->endOfDay(),
            ]);
        } elseif ($vista === 'dia') {
            $query->whereDate('fecha_hora_inicio', $fecha->format('Y-m-d'));
        }

        $citas = $query->orderBy('fecha_hora_inicio', 'asc')->get();

        // MÃ©tricas rÃ¡pidas de hoy
        $citasHoyCount = Cita::whereDate('fecha_hora_inicio', Carbon::today())->count();
        $confirmadasHoyCount = Cita::whereDate('fecha_hora_inicio', Carbon::today())->where('estado', 'CONFIRMADA')->count();
        $pendientesHoyCount = Cita::whereDate('fecha_hora_inicio', Carbon::today())->where('estado', 'PENDIENTE')->count();
        $enAtencionHoyCount = Cita::whereDate('fecha_hora_inicio', Carbon::today())->where('estado', 'EN_ATENCION')->count();

        // CatÃ¡logos para formularios y selects
        $profesionales = Profesional::with(['persona', 'horarios', 'bloqueosAgenda'])
            ->where('estado', 'ACTIVO')
            ->get();

        $servicios = Servicio::where('estado', 'ACTIVO')->orderBy('nombre')->get();

        $pacienteSeleccionado = app(SelectorPacientes::class)->seleccion(old('id_paciente', $request->input('id_paciente')));

        // Bloqueos de agenda para la fecha/semana seleccionada
        $bloqueosQuery = BloqueoAgenda::with('profesional.persona');
        if ($profesionalId) {
            $bloqueosQuery->where('id_profesional', $profesionalId);
        }
        $bloqueos = $bloqueosQuery->orderBy('fecha_hora_inicio')->get();

        // Permisos de escritura
        $isReadOnly = ! $currentUser->canAccessModule('citas', 'write');

        return view('citas.index', [
            'unidadesDomicilio' => \App\Modulos\ServiciosEspeciales\Models\Vehiculo::where('estado', 'DISPONIBLE')->orderBy('placa')->get(),
            'citas' => $citas,
            'fecha' => $fecha,
            'vista' => $vista,
            'profesionales' => $profesionales,
            'servicios' => $servicios,
            'pacienteSeleccionado' => $pacienteSeleccionado,
            'bloqueos' => $bloqueos,
            'isReadOnly' => $isReadOnly,
            'puedeRegistrarInasistencia' => $this->puedeRegistrarInasistencia($currentUser),
            'metrics' => [
                'hoy' => $citasHoyCount,
                'confirmadas' => $confirmadasHoyCount,
                'pendientes' => $pendientesHoyCount,
                'en_atencion' => $enAtencionHoyCount,
            ],
            'filters' => [
                'fecha' => $fechaSeleccionada,
                'vista' => $vista,
                'profesional' => $profesionalId,
                'estado' => $estado,
                'search' => $search,
            ],
        ]);
    }

    /**
     * Registra una nueva cita programada con validaciÃ³n de choques.
     */
    public function store(Request $request): RedirectResponse|JsonResponse
    {
        try {
            return $this->guardarCita($request);
        } catch (ValidationException $e) {
            if (! $request->expectsJson()) {
                $request->session()->flash('error_al_agendar_cita', true);
            }

            throw $e;
        }
    }

    private function guardarCita(Request $request): RedirectResponse|JsonResponse
    {
        /** @var Usuario $currentUser */
        $currentUser = Auth::user();
        if (! $currentUser->canAccessModule('citas')) {
            abort(403);
        }

        $idServicio = $request->input('id_servicio') ?: $request->input('servicios', []);
        if (! is_array($idServicio)) {
            $idServicio = [$idServicio];
        }
        $request->merge(['id_servicio' => $idServicio]);

        if ($fechaHora = $request->input('fecha_hora')) {
            $parsed = Carbon::parse($fechaHora, AgendaCitas::ZONA)->setTimezone(AgendaCitas::ZONA);
            $request->merge([
                'fecha' => $request->input('fecha') ?: $parsed->toDateString(),
                'hora' => $request->input('hora') ?: $parsed->format('H:i'),
            ]);
        }

        $validated = $request->validate([
            'id_paciente' => ['required', 'integer', Rule::exists('pacientes', 'id_paciente')->where('estado', 'ACTIVO')],
            'id_profesional' => ['required', 'integer', 'exists:profesionales,id_persona'],
            'fecha' => ['required', 'date'],
            'hora' => ['required', 'string'],
            'duracion_minutos' => ['nullable', 'integer', 'min:10', 'max:240'],
            'id_servicio' => ['required', 'array', 'min:1'],
            'id_servicio.*' => ['integer', 'exists:servicios,id_servicio'],
            'origen' => ['nullable', 'string', 'in:PRESENCIAL,TELEFONO,WEB,URGENCIA'],
            'es_domicilio' => ['nullable', 'boolean'],
            'id_vehiculo' => ['exclude_unless:es_domicilio,1', 'required', 'integer', 'exists:vehiculos,id_vehiculo'],
            'direccion_domicilio' => ['nullable', 'required_if:es_domicilio,1', 'string', 'max:255'],
            'costo_domicilio' => ['exclude_unless:es_domicilio,1', 'nullable', 'numeric', 'min:0', 'max:99999999.99'],
        ], [
            'id_paciente.required' => 'Debe seleccionar un paciente.',
            'id_profesional.required' => 'Debe asignar un profesional para la cita.',
            'id_servicio.required' => 'Debe seleccionar al menos un servicio a realizar.',
        ]);

        if (! empty($validated['es_domicilio']) && PlanificarDomicilio::operativa()) {
            throw ValidationException::withMessages(['es_domicilio' => 'Programa la visita desde Domicilios para seleccionar un equipo y horario compatibles.']);
        }

        $inicio = Carbon::parse($validated['fecha'].' '.$validated['hora'], AgendaCitas::ZONA);
        app(AgendaCitas::class)->validarAnticipacion($inicio);
        $duraciones = app(DuracionCita::class)->calcular((int) $validated['id_paciente'], $validated['id_servicio']);
        $duracion = array_sum($duraciones);
        $fin = $inicio->copy()->addMinutes($duracion);

        $cita = app(AgendaCitas::class)->reservar((int) $validated['id_profesional'], $inicio, $fin, null, function () use ($validated, $inicio, $fin, $duraciones) {
            $prof = Profesional::findOrFail($validated['id_profesional']);
            foreach (array_unique($validated['id_servicio']) as $idServicio) {
                if ($prof->estado !== 'ACTIVO' || ! $prof->servicios()->where('servicios.id_servicio', $idServicio)->where('servicios.estado', 'ACTIVO')->exists()) {
                    throw ValidationException::withMessages(['id_profesional' => 'El profesional no estÃ¡ activo o no tiene habilitados todos los servicios.']);
                }
            }
            $cita = Cita::create([
                'id_paciente' => $validated['id_paciente'],
                'id_profesional' => $validated['id_profesional'],
                'fecha_hora_inicio' => $inicio,
                'fecha_hora_fin' => $fin,
                'estado' => 'CONFIRMADA',
                'origen' => ! empty($validated['es_domicilio']) ? 'DOMICILIO' : ($validated['origen'] ?? 'PRESENCIAL'),
            ]);

            $especie = \App\Modulos\ClientesMascotas\Models\Paciente::with('raza')->findOrFail($validated['id_paciente'])->id_especie;
            foreach (array_unique($validated['id_servicio']) as $servicioId) {
                $servicio = Servicio::find($servicioId);
                DetalleCita::create([
                    'id_cita' => $cita->id_cita,
                    'id_servicio' => $servicioId,
                    'costo_estimado' => $servicio->precioParaEspecie($especie),
                    'tiempo_estimado_minutos' => $duraciones[$servicioId],
                ]);
            }

            if (! empty($validated['es_domicilio'])) {
                if (! \App\Modulos\ClientesMascotas\Models\Paciente::findOrFail($validated['id_paciente'])->id_propietario) {
                    throw ValidationException::withMessages(['id_paciente' => 'Asocie un propietario antes de programar el domicilio.']);
                }
                abort_unless(ServicioDomicilio::administra(Auth::user()) && Auth::user()->canAccessModule('servicio_domicilio', 'write'), 403);
                if (Servicio::whereIn('id_servicio', array_unique($validated['id_servicio']))->esteticaDomicilio()->count() !== count(array_unique($validated['id_servicio']))) {
                    throw ValidationException::withMessages(['id_servicio' => 'Seleccione servicios ofrecidos a domicilio.']);
                }
                DB::table('servicio_domicilios')->insert([
                    'id_cita' => $cita->id_cita,
                    'id_vehiculo' => $validated['id_vehiculo'],
                    'direccion' => $validated['direccion_domicilio'] ?? 'DirecciÃ³n del propietario',
                    'costo_domicilio' => $validated['costo_domicilio'] ?? null,
                    'estado' => 'PENDIENTE',
                ]);
            }

            app(EventosCitaN8n::class)->cita($cita, 'CONFIRMADA');

            return $cita;
        }, isset($validated['id_vehiculo']) ? (int) $validated['id_vehiculo'] : null, (int) $validated['id_paciente']);

        AuditService::log('REGISTRAR_CITA', 'CITAS', [
            'id_cita' => $cita->id_cita,
            'id_paciente' => $cita->id_paciente,
            'id_profesional' => $cita->id_profesional,
            'fecha_hora' => $inicio->toDateTimeString(),
        ], $cita, null, 'EXITO', "Cita #{$cita->id_cita} agendada para paciente #{$cita->id_paciente}");

        $agenda = route('citas.index', ['fecha' => $inicio->toDateString()]);
        $destino = $agenda.'#cita-'.$cita->id_cita;
        $mensaje = "Cita #{$cita->id_cita} agendada para el ".$inicio->format('d/m/Y').' a las '.$inicio->format('g:i A').' – '.$fin->format($inicio->isSameDay($fin) ? 'g:i A' : 'd/m g:i A').". Duración: {$duracion} minutos.";
        if ($request->expectsJson()) {
            return response()->json(['message' => $mensaje, 'id' => $cita->id_cita, 'refresh' => $destino], 201);
        }

        return redirect()->to($destino)->with('success', $mensaje);
    }

    /**
     * Registra una atenciÃ³n urgente inmediata (sin cita previa).
     */
    public function urgente(Request $request): RedirectResponse
    {
        // Compatibilidad con el antiguo formulario de agenda, sin crear una cita adicional.
        if (! $request->filled('motivo_urgencia')) {
            $request->merge(['motivo_urgencia' => 'Ingreso urgente solicitado en recepciÃ³n']);
        }

        return app(AtencionWebController::class)->storeUrgente($request);
    }

    /**
     * Reprograma una cita existente.
     */
    public function reprogramar(Request $request, int $id): RedirectResponse
    {
        /** @var Usuario $currentUser */
        $currentUser = Auth::user();
        if (! $currentUser->canAccessModule('citas', 'write')) {
            abort(403);
        }

        $cita = Cita::findOrFail($id);
        $this->validarCambiosAgenda($cita, 'reprogramarla');

        if ($request->filled('fecha_hora') && (! $request->filled('fecha') || ! $request->filled('hora'))) {
            $dt = Carbon::parse($request->input('fecha_hora'), AgendaCitas::ZONA)->setTimezone(AgendaCitas::ZONA);
            $request->merge([
                'fecha' => $dt->toDateString(),
                'hora' => $dt->format('H:i'),
            ]);
        }
        $sesion = $cita->sesionContratada();
        if (! $sesion && ! $request->filled('id_profesional') && $cita->id_profesional) {
            $request->merge(['id_profesional' => $cita->id_profesional]);
        }

        $validated = $request->validate([
            'id_profesional' => [$sesion ? 'nullable' : 'required', 'integer', 'exists:profesionales,id_persona'],
            'fecha' => ['required', 'date'],
            'hora' => ['required', 'string'],
            'duracion_minutos' => ['nullable', 'integer', 'min:10', 'max:240'],
        ]);

        $inicio = Carbon::parse($validated['fecha'].' '.$validated['hora'], AgendaCitas::ZONA);
        app(AgendaCitas::class)->validarAnticipacion($inicio);
        $duracion = (int) $cita->fecha_hora_inicio->diffInMinutes($cita->fecha_hora_fin);
        if ($duracion <= 0) {
            throw ValidationException::withMessages(['fecha_hora' => 'La cita no tiene una duración válida para reprogramar.']);
        }
        $duraciones = SolicitudCitaN8n::where('id_cita', $id)->where('estado', 'CONFIRMADA')->exists()
            ? app(DuracionCita::class)->calcular($cita->id_paciente, $cita->detalleCitas()->pluck('id_servicio')->all(), usarDeclarados: true)
            : [];
        $fin = $inicio->copy()->addMinutes($duraciones === [] ? $duracion : array_sum($duraciones));

        if ($sesion) {
            $this->validarReprogramacionSesion($cita, $sesion, $inicio);
            $validated['id_profesional'] = app(\App\Modulos\ServiciosEspeciales\Services\AgendaSesionesSuscripcion::class)
                ->seleccionar($cita->id_paciente, $sesion->id_servicio, $inicio, $fin, $sesion->numero_sesion,
                    $validated['id_profesional'] ?? null, $id, $sesion->responsabilidad === 'VETERINARIA' ? null : $sesion->fecha_limite)->getKey();
        }

        app(AgendaCitas::class)->reservar((int) $validated['id_profesional'], $inicio, $fin, $id, function () use ($cita, $validated, $inicio, $fin, $duraciones) {
            $cita = Cita::whereKey($cita->getKey())->lockForUpdate()->firstOrFail();
            $this->validarCambiosAgenda($cita, 'reprogramarla');
            $sesion = $cita->sesionContratada();
            if ($sesion) {
                $this->validarReprogramacionSesion($cita, $sesion, $inicio);
                \App\Modulos\ServiciosEspeciales\Services\ProponerSuscripcion::validarProfesional(
                    Profesional::findOrFail($validated['id_profesional']), $sesion->id_servicio
                );
            }
            $domicilio = $cita->servicioDomicilio()->lockForUpdate()->first();
            if ($domicilio) {
                abort_unless(ServicioDomicilio::administra(Auth::user()) && Auth::user()->canAccessModule('servicio_domicilio', 'write'), 403);
                if (($domicilio->estado ?? 'PENDIENTE') !== 'PENDIENTE' || ! in_array($cita->estado, ['PENDIENTE', 'PROGRAMADA', 'CONFIRMADA'], true)) {
                    throw ValidationException::withMessages(['estado' => 'Solo se puede reprogramar una solicitud pendiente.']);
                }
                $servicios = $cita->detalleCitas()->pluck('id_servicio');
                if ($servicios->isEmpty() || Profesional::findOrFail($validated['id_profesional'])->servicios()->esteticaDomicilio()->whereIn('servicios.id_servicio', $servicios)->count() !== $servicios->count()) {
                    throw ValidationException::withMessages(['id_profesional' => 'Asigne un profesional habilitado para los servicios estéticos a domicilio.']);
                }
            }
            if ($duraciones !== []) {
                $recalculadas = app(DuracionCita::class)->calcular($cita->id_paciente, $cita->detalleCitas()->pluck('id_servicio')->all(), usarDeclarados: true);
                if ($recalculadas !== $duraciones) {
                    throw ValidationException::withMessages(['fecha_hora' => 'Los datos de duración cambiaron. Comprueba nuevamente la disponibilidad.']);
                }
                foreach ($duraciones as $servicio => $minutos) {
                    $cita->detalleCitas()->where('id_servicio', $servicio)->update(['tiempo_estimado_minutos' => $minutos]);
                }
            }
            $cita->update([
                'id_profesional' => $validated['id_profesional'],
                'fecha_hora_inicio' => $inicio,
                'fecha_hora_fin' => $fin,
                'estado' => 'CONFIRMADA',
            ]);
            if ($cita->wasChanged(['fecha_hora_inicio', 'fecha_hora_fin', 'id_profesional'])) {
                app(EventosCitaN8n::class)->cita($cita, 'REPROGRAMADA');
            }
        }, pacienteId: (int) $cita->id_paciente);

        AuditService::log('REPROGRAMAR_CITA', 'CITAS', [
            'id_cita' => $cita->id_cita,
            'nueva_fecha' => $inicio->toDateTimeString(),
            'id_profesional' => $validated['id_profesional'],
        ], $cita, null, 'EXITO', "Cita #{$cita->id_cita} reprogramada para {$inicio->toDateTimeString()}");

        return redirect()->route('citas.index', ['fecha' => $inicio->format('Y-m-d')])
            ->with('success', 'Cita reprogramada correctamente.');
    }

    private function validarReprogramacionSesion(Cita $cita, object $sesion, Carbon $inicio): void
    {
        $hoy = now(AgendaCitas::ZONA)->toDateString();
        if ($sesion->estado !== 'PROGRAMADA' || $cita->fecha_hora_inicio->toDateString() <= $hoy
            || ($inicio->toDateString() > $sesion->fecha_limite && $sesion->responsabilidad !== 'VETERINARIA')) {
            throw ValidationException::withMessages(['fecha_hora' => 'Reprograme con al menos un día de anticipación y dentro de la vigencia de la sesión. Para una inasistencia, use recuperación.']);
        }
    }

    /**
     * Cambia el estado de una cita (Confirmar, Inasistencia, En AtenciÃ³n).
     */
    public function cambiarEstado(Request $request, int $id): RedirectResponse
    {
        if (Cita::findOrFail($id)->servicioDomicilio()->exists()) {
            throw ValidationException::withMessages(['estado' => 'Actualice el estado desde el módulo de estética móvil a domicilio.']);
        }
        /** @var Usuario $currentUser */
        $currentUser = Auth::user();
        if (! $currentUser->canAccessModule('citas', 'write')) {
            abort(403);
        }

        $validated = $request->validate([
            'estado' => ['required', 'string', 'in:CONFIRMADA,INASISTENCIA'],
            'responsabilidad' => ['nullable', 'in:PROPIETARIO,VETERINARIA'],
            'motivo' => ['nullable', 'string', 'max:1500'],
        ]);

        if ($validated['estado'] === 'INASISTENCIA') {
            abort_unless($this->puedeRegistrarInasistencia($currentUser), 403);
            $cita = DB::transaction(function () use ($id, $validated) {
                $cita = Cita::query()->lockForUpdate()->findOrFail($id);
                if (! $cita->admiteInasistencia()) {
                    throw ValidationException::withMessages([
                        'estado' => 'Solo puedes registrar inasistencia en una cita pendiente, programada o confirmada cuyo horario ya terminó.',
                    ]);
                }
                $cita->update(['estado' => 'INASISTENCIA']);
                if (\Illuminate\Support\Facades\Schema::hasTable('sesiones_suscripcion')) {
                    DB::table('sesiones_suscripcion')->where('id_cita', $id)->where('estado', 'PROGRAMADA')->update([
                        'estado' => 'PENDIENTE_REPROGRAMACION', 'responsabilidad' => $validated['responsabilidad'] ?? null,
                        'motivo' => $validated['motivo'] ?? null,
                    ]);
                }

                return $cita;
            });
        } else {
            $cita = DB::transaction(function () use ($id): Cita {
                $cita = Cita::query()->lockForUpdate()->findOrFail($id);
                if ($cita->estado === 'CONFIRMADA') {
                    return $cita;
                }
                if (! $cita->admiteCambiosAgenda() || $cita->sesionContratada() || $cita->servicioDomicilio()->exists()) {
                    throw ValidationException::withMessages(['estado' => 'Esta cita no se puede confirmar desde la agenda.']);
                }
                $cita->update(['estado' => 'CONFIRMADA']);
                app(EventosCitaN8n::class)->cita($cita, 'CONFIRMADA');

                return $cita;
            });
        }

        AuditService::log('CAMBIO_ESTADO_CITA', 'CITAS', [
            'id_cita' => $cita->id_cita,
            'nuevo_estado' => $validated['estado'],
        ], $cita, null, 'EXITO', "Estado de cita #{$cita->id_cita} actualizado a {$validated['estado']}");

        return back()->with('success', "Estado de la cita actualizado a {$validated['estado']}.");
    }

    private function validarCambiosAgenda(Cita $cita, string $accion): void
    {
        if ($cita->servicioDomicilio?->id_planificacion) {
            throw ValidationException::withMessages(['estado' => 'Gestiona esta visita desde el itinerario de su equipo.']);
        }
        if (! $cita->admiteCambiosAgenda() || $cita->atenciones()->where('estado', '!=', 'CANCELADA')->exists()) {
            throw ValidationException::withMessages(['estado' => "La cita ya tiene una atención registrada o su estado no permite {$accion}."]);
        }
    }

    private function puedeRegistrarInasistencia(Usuario $usuario): bool
    {
        return $usuario->hasRole(['SUPER_ADMIN', 'ADMIN', 'ADMINISTRADOR', 'RECEPCION'])
            && $usuario->canAccessModule('citas', 'write');
    }

    /**
     * Cancela una cita con motivo obligatorio.
     */
    public function cancelar(Request $request, int $id): RedirectResponse
    {
        /** @var Usuario $currentUser */
        $currentUser = Auth::user();
        if (! $currentUser->canAccessModule('citas', 'write')) {
            abort(403);
        }

        $cita = Cita::findOrFail($id);

        $validated = $request->validate([
            'motivo_cancelacion' => ['required', 'string', 'max:255'],
        ], [
            'motivo_cancelacion.required' => 'Debe ingresar un motivo para cancelar la cita.',
        ]);

        $cancelada = DB::transaction(function () use ($cita, $validated) {
            $actual = Cita::query()->lockForUpdate()->findOrFail($cita->getKey());
            if ($actual->estado === 'CANCELADA') {
                return false;
            }
            $this->validarCambiosAgenda($actual, 'cancelarla');

            return app(CancelarCita::class)->ejecutar($actual, $validated['motivo_cancelacion']);
        });
        if (! $cancelada) {
            return back()->with('success', 'La cita ya estaba cancelada.');
        }

        AuditService::log('CANCELAR_CITA', 'CITAS', [
            'id_cita' => $cita->id_cita,
            'motivo' => $validated['motivo_cancelacion'],
            'id_paciente' => $cita->id_paciente,
        ], $cita, null, 'EXITO', "Cita #{$cita->id_cita} cancelada: {$validated['motivo_cancelacion']}");

        return back()->with('success', 'Cita cancelada correctamente.');
    }

    /**
     * Registra un bloqueo de agenda para un profesional.
     */
    public function storeBloqueo(Request $request): RedirectResponse
    {
        abort_unless(Auth::user()->canAccessModule('citas', 'write'), 403);
        $request->merge([
            'fecha_hora_inicio' => $request->input('fecha_hora_inicio') ?: trim($request->input('fecha_inicio').' '.$request->input('hora_inicio')),
            'fecha_hora_fin' => $request->input('fecha_hora_fin') ?: trim($request->input('fecha_fin').' '.$request->input('hora_fin')),
        ]);
        app(GestionAgenda::class)->bloqueo($request->all());

        return back()->with('success', 'Bloqueo registrado.');
    }

    public function updateBloqueo(Request $request, int $id): RedirectResponse
    {
        abort_unless(Auth::user()->canAccessModule('citas', 'write'), 403);
        $bloqueo = BloqueoAgenda::findOrFail($id);
        app(GestionAgenda::class)->bloqueo(array_merge($bloqueo->toArray(), $request->only(['fecha_hora_inicio', 'fecha_hora_fin', 'motivo'])), $bloqueo);

        return back()->with('success', 'Bloqueo actualizado.');
    }

    /**
     * Elimina un bloqueo de agenda.
     */
    public function deleteBloqueo(int $id): RedirectResponse
    {
        abort_unless(Auth::user()->canAccessModule('citas', 'write'), 403);
        app(GestionAgenda::class)->eliminarBloqueo(BloqueoAgenda::findOrFail($id));

        return back()->with('success', 'Bloqueo retirado.');
    }

    /**
     * CU14 & CU30: Consulta los horarios reales disponibles de un profesional.
     */
    public function consultarDisponibilidad(Request $request): JsonResponse|View
    {
        $domicilio = $request->routeIs('domicilios.disponibilidad');
        abort_unless(Auth::user()->canAccessModule($domicilio ? 'servicio_domicilio' : 'citas'), 403);
        $conUnidad = $domicilio || $request->filled('id_vehiculo');
        $legacy = ! $conUnidad && $request->filled('id_profesional') && ! $request->filled('id_paciente');
        if ($legacy && ! $request->filled('fecha')) {
            $request->merge(['fecha' => Carbon::today()->toDateString()]);
        }
        $grupos = [];
        $duracion = null;
        $mensaje = null;
        if ($request->filled('id_paciente') || $legacy || $conUnidad) {
            $servicioActivo = Rule::exists('servicios', 'id_servicio')->where('estado', 'ACTIVO');
            if ($conUnidad) {
                $servicioActivo->where('disponible_domicilio', true);
            }
            $data = $request->validate([
                'fecha' => ['required', 'date_format:Y-m-d'],
                'id_profesional' => [$conUnidad ? 'required' : 'nullable', 'integer', 'exists:profesionales,id_persona'],
                'id_paciente' => [$legacy ? 'nullable' : 'required', 'integer', Rule::exists('pacientes', 'id_paciente')->where('estado', 'ACTIVO')],
                'servicios' => [$legacy ? 'nullable' : 'required', 'array', 'min:1'],
                'servicios.*' => ['integer', $servicioActivo],
                'duracion_minutos' => ['nullable', 'integer', 'min:1', 'max:1440'],
                'id_vehiculo' => [$conUnidad ? 'required' : 'nullable', 'integer', 'exists:vehiculos,id_vehiculo'],
            ], [
                'servicios.*.exists' => $conUnidad ? 'Seleccione servicios activos ofrecidos a domicilio.' : 'Seleccione servicios activos.',
            ]);
            $unidad = $conUnidad ? Vehiculo::findOrFail($data['id_vehiculo']) : null;
            if ($unidad && $unidad->estado !== 'DISPONIBLE') {
                throw ValidationException::withMessages(['id_vehiculo' => 'Seleccione una unidad mÃ³vil disponible.']);
            }
            $duracion = $legacy ? (int) ($data['duracion_minutos'] ?? 30) : array_sum(app(DuracionCita::class)->calcular($data['id_paciente'], $data['servicios']));
            $grupos = app(ConsultarDisponibilidad::class)->consultar(Carbon::parse($data['fecha'], AgendaCitas::ZONA), $duracion, $data['id_profesional'] ?? null, $data['servicios'] ?? [], $unidad);
            $mensaje = empty($grupos) ? 'No hay profesionales activos habilitados para los servicios seleccionados.' : (collect($grupos)->sum(fn ($g) => count($g['slots'])) ? null : 'No hay horarios disponibles para ese dÃ­a.');
        }
        if ($request->expectsJson() || $legacy || $domicilio) {
            $primero = $grupos[0] ?? [];

            return response()->json(['fecha' => $request->input('fecha'), 'duracion_minutos' => $duracion, 'profesionales' => $grupos, 'mensaje' => $mensaje,
                'id_profesional' => $request->integer('id_profesional') ?: null, 'nombre_profesional' => $primero['nombre'] ?? null,
                'disponible' => collect($grupos)->sum(fn ($g) => count($g['slots'])) > 0, 'total_disponibles' => collect($grupos)->sum(fn ($g) => count($g['slots'])), 'slots' => $primero['slots'] ?? [], 'horarios' => $legacy ? Profesional::findOrFail($request->integer('id_profesional'))->horarios : []]);
        }

        return view('citas.disponibilidad', ['grupos' => $grupos, 'duracion' => $duracion, 'mensaje' => $mensaje,
            'pacienteSeleccionado' => app(SelectorPacientes::class)->seleccion($request->input('id_paciente')),
            'servicios' => Servicio::where('estado', 'ACTIVO')->get(), 'profesionales' => Profesional::with('persona')->where('estado', 'ACTIVO')->get()]);
    }
}
