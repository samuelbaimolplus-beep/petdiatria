<?php

namespace App\Modulos\AgendaAtencion\Http\Controllers\Web;

use App\Modulos\ServiciosEspeciales\Services\PlanificarDomicilio;
use App\Http\Controllers\Controller;
use App\Modulos\AdministracionSeguridad\Models\Usuario;
use App\Modulos\AdministracionSeguridad\Services\AuditService;
use App\Modulos\AgendaAtencion\Models\Atencion;
use App\Modulos\AgendaAtencion\Models\AtencionServicio;
use App\Modulos\AgendaAtencion\Models\Cita;
use App\Modulos\AgendaAtencion\Models\ParticipacionAtencion;
use App\Modulos\AgendaAtencion\Services\ImporteServicioAtencion;
use App\Modulos\AgendaAtencion\Services\IniciarAtencionPendiente;
use App\Modulos\AgendaAtencion\Services\SeguimientoClinico;
use App\Modulos\AgendaAtencion\Services\ServicioParaAtencion;
use App\Modulos\CajaPagos\Services\ControlCaja;
use App\Modulos\CajaPagos\Services\Moneda;
use App\Modulos\ClientesMascotas\Models\Paciente;
use App\Modulos\ClientesMascotas\Services\SelectorPacientes;
use App\Modulos\ClientesMascotas\Models\Propietario;
use App\Modulos\ClientesMascotas\Models\Raza;
use App\Modulos\GestionClinica\Models\AtencionVeterinaria;
use App\Modulos\GestionClinica\Models\Diagnostico;
use App\Modulos\GestionClinica\Models\FichaMedica;
use App\Modulos\GestionClinica\Models\ObservacionRegistro;
use App\Modulos\GestionClinica\Models\RegistroSignosVital;
use App\Modulos\GestionClinica\Models\Tratamiento;
use App\Modulos\GestionClinica\Services\DatosTratamiento;
use App\Modulos\InventarioProductos\Models\Producto;
use App\Modulos\InventarioProductos\Services\MovimientosInventario;
use App\Modulos\ServiciosEspeciales\Models\AtencionEstetica;
use App\Modulos\ServiciosEspeciales\Models\Paquete;
use App\Modulos\ServiciosEspeciales\Services\AccesoSuscripciones;
use App\Modulos\ServiciosEspeciales\Services\RealizarSesionSuscripcion;
use App\Modulos\ServiciosEspeciales\Services\AplicarPromocion;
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

class AtencionWebController extends Controller
{
    /**
     * Listado general de atenciones con filtros, estados y KPIs.
     */
    public function index(Request $request): View
    {
        /** @var Usuario $currentUser */
        $currentUser = Auth::user();
        if (! $currentUser->canAccessModule('atenciones')) {
            abort(403, 'No tienes permisos para acceder al módulo de atenciones.');
        }

        $query = Atencion::with([
            'paciente.propietario.persona',
            'cita',
            'atencionVeterinaria',
            'atencionEstetica',
            'profesionales.persona',
            'atencionServicios.servicio',
        ]);

        // Filtro por búsqueda (mascota, propietario o ID)
        if ($search = $request->input('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('id_atencion', 'ilike', "%{$search}%")
                    ->orWhere('observaciones', 'ilike', "%{$search}%")
                    ->orWhereHas('paciente', function ($qp) use ($search) {
                        $qp->where('nombre', 'ilike', "%{$search}%")
                            ->orWhereHas('propietario.persona', function ($qprop) use ($search) {
                                $qprop->where('nombre', 'ilike', "%{$search}%")
                                    ->orWhere('apellido1', 'ilike', "%{$search}%")
                                    ->orWhere('documento', 'ilike', "%{$search}%");
                            });
                    });
            });
        }

        // Filtro por tipo de atención
        if ($tipo = $request->input('tipo')) {
            if ($tipo === 'VETERINARIA') {
                $query->has('atencionVeterinaria');
            } elseif ($tipo === 'ESTETICA') {
                $query->has('atencionEstetica');
            } elseif ($tipo === 'URGENCIA') {
                $query->where(function ($q) {
                    $q->where('es_urgencia', true)->orWhereHas('cita', fn ($qc) => $qc->where('origen', 'URGENCIA'))
                        ->orWhereHas('atencionVeterinaria', fn ($qv) => $qv->where('tipo', 'EMERGENCIA'));
                });
            }
        }

        if ($request->boolean('asignadas')) {
            $query->asignadasA($currentUser->id_persona);
        }
        if ($request->filled('fecha_cierre')) {
            $query->whereDate('fecha_hora_fin', $request->input('fecha_cierre'));
        }

        // Filtro por estado
        if ($estado = $request->input('estado')) {
            if (in_array($estado, Atencion::ESTADOS_EN_CURSO, true)) {
                $estado = 'EN_CURSO';
                $query->enCurso();
            } elseif (in_array($estado, Atencion::ESTADOS_EN_ESPERA, true)) {
                $query->whereIn('estado', Atencion::ESTADOS_EN_ESPERA);
            } elseif (in_array($estado, Atencion::ESTADOS_TERMINADOS, true)) {
                $query->terminadas();
            } else {
                $query->where('estado', $estado);
            }
        }

        // Filtro por fecha (por defecto hoy si se solicita)
        if ($fecha = $request->input('fecha')) {
            $query->whereDate('fecha_hora_inicio', $fecha);
        }

        $atenciones = $query->orderBy('fecha_hora_inicio', 'desc')
            ->paginate(12)
            ->withQueryString();

        // Métricas
        $hoy = Carbon::today()->toDateString();
        $totalHoy = Atencion::whereDate('fecha_hora_inicio', $hoy)->count();
        $enCursoCount = Atencion::enCurso()->count();
        $finalizadasHoy = Atencion::whereDate('fecha_hora_fin', $hoy)->terminadas()->count();
        $esteticasCount = Atencion::has('atencionEstetica')->whereDate('fecha_hora_inicio', $hoy)->count();

        // Control de permisos de solo lectura
        $isReadOnly = ! $currentUser->canAccessModule('atenciones', 'write') || $currentUser->hasRole('ADMIN');

        return view('atenciones.index', [
            'atenciones' => $atenciones,
            'isReadOnly' => $isReadOnly,
            'metrics' => [
                'total_hoy' => $totalHoy,
                'en_curso' => $enCursoCount,
                'finalizadas_hoy' => $finalizadasHoy,
                'esteticas_hoy' => $esteticasCount,
            ],
            'filters' => [
                'search' => $search,
                'tipo' => $tipo,
                'estado' => $estado,
                'fecha' => $fecha,
                'fecha_cierre' => $request->input('fecha_cierre'),
                'asignadas' => $request->boolean('asignadas') ? 1 : null,
            ],
        ]);
    }

    /**
     * Formulario para registrar una nueva atención regular (con o sin cita).
     */
    public function create(Request $request): View
    {
        /** @var Usuario $currentUser */
        $currentUser = Auth::user();
        if (! $currentUser->canAccessModule('atenciones')) {
            abort(403);
        }

        $citaId = $request->query('cita_id');
        $cita = null;
        if ($citaId) {
            $cita = Cita::with(['paciente.propietario.persona', 'profesional.persona', 'servicios'])->find($citaId);
        }

        $pacienteSeleccionado = $cita?->paciente ?? app(SelectorPacientes::class)->seleccion(old('id_paciente'));

        $profesionales = Profesional::with('persona')
            ->where('estado', 'ACTIVO')
            ->get();

        $servicios = Servicio::with('tarifasEspecie')->where('estado', 'ACTIVO')
            ->orderBy('nombre')
            ->get();

        $plan = $cita?->servicioDomicilio?->planificacion;
        if ($plan) {
            app(\App\Modulos\ServiciosEspeciales\Services\EjecutarRecorrido::class)->autorizarEquipo($plan, $currentUser);
        }
        $ejecutores = $plan ? $plan->integrantes()->with(['persona', 'usuario', 'servicios'])->get()
            ->filter(fn ($p) => app(PlanificarDomicilio::class)->realizaEstetica($p))->map(fn ($p) => [
                'id' => $p->getKey(), 'nombre' => $p->persona->nombre.' '.$p->persona->apellido1, 'servicios' => $p->servicios->modelKeys(),
            ])->values() : collect();

        return view('atenciones.create', [
            'cita' => $cita,
            'ejecutores' => $ejecutores,
            'pacienteSeleccionado' => $pacienteSeleccionado,
            'profesionales' => $profesionales,
            'servicios' => $servicios,
            'esUrgencia' => false,
            'promociones' => Paquete::where('es_promocion', true)->where('estado', 'ACTIVO')->orderBy('nombre')->get(),
            'productosConsumo' => $currentUser->canWriteClinical() && $currentUser->canAccessModule('inventario')
                ? Producto::whereIn('uso_catalogo', ['MEDICO', 'AMBOS'])->where('estado', 'ACTIVO')->orderBy('nombre')->get() : collect(),
        ]);
    }

    /**
     * CU15: Formulario exclusivo para registrar una atención urgente sin cita previa.
     */
    public function createUrgente(): View
    {
        /** @var Usuario $currentUser */
        $currentUser = Auth::user();
        abort_unless($currentUser->puedeRegistrarUrgencia(), 403);

        $pacienteSeleccionado = app(SelectorPacientes::class)->seleccion(old('id_paciente'));

        $profesionales = Profesional::with('persona')
            ->where('estado', 'ACTIVO')
            ->get();

        $servicios = Servicio::where('estado', 'ACTIVO')
            ->orderBy('nombre')
            ->get();

        return view('atenciones.urgente', [
            'cita' => null,
            'pacienteSeleccionado' => $pacienteSeleccionado,
            'profesionales' => $profesionales,
            'servicios' => $servicios,
            'esUrgencia' => true,
            'propietarios' => Propietario::with('persona')->orderBy('id_persona')->get(),
            'razas' => Raza::with('especie')->orderBy('nombre')->get(),
        ]);
    }

    /**
     * Guarda la nueva atención clínica o estética (CU31).
     */
    public function store(Request $request): RedirectResponse|JsonResponse
    {
        /** @var Usuario $currentUser */
        $currentUser = Auth::user();
        if (! $currentUser->canAccessModule('atenciones')) {
            abort(403);
        }

        $request->mergeIfMissing(['estado' => 'PENDIENTE']);
        $pacientePermitido = Rule::exists('pacientes', 'id_paciente');
        if (! $request->filled('id_cita')) {
            $pacientePermitido->where('estado', 'ACTIVO');
        }
        $validated = $request->validate([
            'id_paciente' => ['required', 'integer', $pacientePermitido],
            'id_cita' => ['nullable', 'integer', 'exists:citas,id_cita'],
            'id_profesional' => ['required', 'integer', 'exists:profesionales,id_persona'],
            'tipo_atencion' => ['required', 'string', 'in:VETERINARIA,ESTETICA'],
            'fecha_hora_inicio' => ['required', 'date'],
            'estado' => ['required', 'string', 'in:PENDIENTE,EN_CURSO,FINALIZADA'],
            'observaciones' => ['nullable', 'string', 'max:500'],
            'recomendaciones' => ['nullable', 'string', 'max:500'],

            // Variante Veterinaria
            'motivo_consulta' => ['exclude_unless:tipo_atencion,VETERINARIA', 'required', 'string', 'max:255'],
            'anamnesis' => ['nullable', 'string'],
            'sintomas' => ['nullable', 'string'],
            'conclusion' => ['nullable', 'string'],
            'fecha_reconsulta' => ['nullable', 'date'],

            // Signos vitales iniciales
            'peso' => ['nullable', 'numeric', 'min:0'],
            'temperatura' => ['nullable', 'numeric', 'min:30', 'max:45'],
            'frecuencia_cardiaca' => ['nullable', 'integer', 'min:0'],
            'frecuencia_respiratoria' => ['nullable', 'integer', 'min:0'],

            // Variante Estética
            'modalidad' => ['nullable', 'string', 'max:100'],
            'estado_pelaje' => ['nullable', 'string', 'max:100'],
            'caracteristicas_observadas' => ['nullable', 'string'],
            'observaciones_cierre' => ['nullable', 'string', 'max:2000'],
            'conformidad' => ['nullable', 'string', 'max:2000'],
            'producto_usado' => ['exclude_unless:tipo_atencion,ESTETICA', 'nullable', 'integer', 'exists:productos,id_producto'],
            'cantidad_usada' => ['exclude_unless:tipo_atencion,ESTETICA', 'required_with:producto_usado', 'nullable', 'numeric', 'gt:0', 'decimal:0,2'],

            // Servicios seleccionados
            'id_promocion' => ['nullable', 'integer', 'exists:paquetes,id_paquete', 'prohibits:servicios,id_cita'],
            'servicios' => ['nullable', 'array', 'min:1'],
            'servicios.*.id_servicio' => ['required_with:servicios', 'integer', 'exists:servicios,id_servicio'],
            'servicios.*.id_profesional_ejecutor' => ['nullable', 'integer'],
            'servicios.*.cantidad' => ['required_with:servicios', ...ImporteServicioAtencion::CANTIDAD],
            'servicios.*.descuento' => ['nullable', ...ImporteServicioAtencion::IMPORTE],
        ]);

        if ($validated['tipo_atencion'] === 'VETERINARIA' && ! $currentUser->canWriteClinical()) {
            abort(403, 'La escritura clínica corresponde a veterinarios y superadministradores autorizados.');
        }

        if ($validated['estado'] === 'PENDIENTE' && ! empty($validated['producto_usado'])) {
            throw ValidationException::withMessages(['producto_usado' => 'Inicia la atención antes de registrar productos utilizados.']);
        }

        if ($validated['tipo_atencion'] === 'ESTETICA') {
            if ($validated['estado'] !== 'PENDIENTE') {
                abort_unless(AccesoSuscripciones::registraEstetica($currentUser), 403);
            }
            \App\Modulos\ClientesMascotas\Models\Especie::validarEstetica(Paciente::with(['raza.especie', 'especieSinRaza'])->findOrFail($validated['id_paciente'])->especie);
        }
        if ($validated['tipo_atencion'] === 'ESTETICA' && empty($validated['servicios']) && empty($validated['id_promocion'])) {
            throw ValidationException::withMessages(['servicios' => 'Seleccione un servicio o una promoción para la atención estética.']);
        }
        if ($validated['tipo_atencion'] === 'ESTETICA' && ! Paciente::findOrFail($validated['id_paciente'])->id_propietario) {
            throw ValidationException::withMessages(['id_paciente' => 'Asocie un propietario antes de registrar la atención estética.']);
        }

        $atencion = DB::transaction(function () use ($validated, $currentUser) {
            $cita = null;
            $domicilio = null;
            if (! empty($validated['id_cita'])) {
                $cita = Cita::whereKey($validated['id_cita'])->lockForUpdate()->firstOrFail();
                if ((string) $cita->id_paciente !== (string) $validated['id_paciente']) {
                    throw ValidationException::withMessages([
                        'id_cita' => 'La cita seleccionada no corresponde a la mascota de esta atención.',
                    ]);
                }
                $domicilio = $cita->servicioDomicilio()->lockForUpdate()->first();
                if ($domicilio && ($domicilio->estado === 'CANCELADO' || $cita->estado === 'CANCELADA' || $cita->atenciones()->exists())) {
                    throw ValidationException::withMessages(['id_cita' => 'La visita está cancelada o ya tiene una atención registrada.']);
                }
                if (! $domicilio && ((! $cita->admiteCambiosAgenda() && ! $cita->admiteAdmision())
                    || $cita->atenciones()->where('estado', '!=', 'CANCELADA')->exists())) {
                    throw ValidationException::withMessages(['id_cita' => 'La cita ya tiene una atención registrada o su estado no permite admitirla.']);
                }
                if ($domicilio?->id_planificacion) {
                    app(\App\Modulos\ServiciosEspeciales\Services\EjecutarRecorrido::class)->autorizarEquipo($domicilio->planificacion, $currentUser);
                    if ($domicilio->estado !== 'EN_ATENCION' || ! $domicilio->atencion_real
                        || $domicilio->incidencia || $validated['estado'] !== 'EN_CURSO' || $validated['tipo_atencion'] !== 'ESTETICA') {
                        throw ValidationException::withMessages(['id_cita' => 'Inicia la visita desde el recorrido y registra la atención estética en curso.']);
                    }
                }
                if ($domicilio && (int) $cita->id_profesional !== (int) $validated['id_profesional']) {
                    throw ValidationException::withMessages(['id_profesional' => 'Selecciona el profesional asignado a la visita.']);
                }
            }

            $especie = Paciente::with('raza')->findOrFail($validated['id_paciente'])->id_especie;
            $totalCentavos = 0;

            $equipo = $domicilio?->id_planificacion ? $domicilio->planificacion->integrantes()->with(['servicios', 'usuario'])->get()->keyBy('id_persona') : null;
            if ($equipo && array_diff($cita->detalleCitas()->pluck('id_servicio')->all(), array_column($validated['servicios'] ?? [], 'id_servicio'))) {
                throw ValidationException::withMessages(['servicios' => 'Registra todos los servicios contratados. Si alguno no se realizó, informa una incidencia a recepción.']);
            }

            // Calcular total de servicios si existen
            $serviciosData = [];
            if (! empty($validated['servicios'])) {
                foreach ($validated['servicios'] as $indice => $srvInput) {
                    $servicioCitado = $cita?->detalleCitas()->where('id_servicio', $srvInput['id_servicio'])->first();
                    $servicioModel = $servicioCitado ? Servicio::findOrFail($srvInput['id_servicio']) : app(ServicioParaAtencion::class)->obtenerActivo(
                        (int) $srvInput['id_servicio'], "servicios.{$indice}.id_servicio"
                    );
                    $servicioModel->validarEspecie(Paciente::findOrFail($validated['id_paciente'])->especie, "servicios.{$indice}.id_servicio");
                    if ($validated['tipo_atencion'] === 'ESTETICA' && $servicioModel->categoria !== 'ESTETICA') {
                        throw ValidationException::withMessages(["servicios.{$indice}.id_servicio" => 'Seleccione un servicio estético para esta atención.']);
                    }
                    $precioGuardado = $cita?->detalleCitas()->where('id_servicio', $servicioModel->id_servicio)->value('costo_estimado');
                    if ($cita && $cita->detalleCitas()->where('id_servicio', $servicioModel->id_servicio)->exists() && $precioGuardado === null) {
                        throw ValidationException::withMessages(['servicios' => 'La cita histórica no conserva el precio de este servicio; revise antes de continuar.']);
                    }
                    $linea = [
                        'id_servicio' => $servicioModel->id_servicio,
                        'cantidad' => (int) $srvInput['cantidad'],
                        'precio_unitario' => $precioGuardado ?? $servicioModel->precioParaEspecie($especie),
                        'descuento' => $srvInput['descuento'] ?? 0,
                    ];
                    if ($equipo !== null) {
                        $ejecutor = $equipo->get($srvInput['id_profesional_ejecutor'] ?? 0);
                        if (! $ejecutor || ! app(PlanificarDomicilio::class)->realizaEstetica($ejecutor)
                            || ! $ejecutor->servicios->contains('id_servicio', $servicioModel->getKey())) {
                            throw ValidationException::withMessages(["servicios.{$indice}.id_profesional_ejecutor" => 'Elige un miembro del equipo habilitado para realizar este servicio.']);
                        }
                        $linea['id_profesional_ejecutor'] = $ejecutor->getKey();
                    }
                    $totalCentavos += ImporteServicioAtencion::validar($linea, $currentUser, "servicios.{$indice}.");
                    $serviciosData[] = $linea;

                }
            }

            if (! empty($validated['id_promocion'])) {
                [$serviciosData, $totalFinal] = app(AplicarPromocion::class)
                    ->detalle((int) $validated['id_promocion'], $especie, $validated['fecha_hora_inicio'], $validated['tipo_atencion'] === 'ESTETICA');
                $totalCentavos = Moneda::centavos($totalFinal);
            }

            $atencion = Atencion::create([
                'id_promocion' => $validated['id_promocion'] ?? null,
                'id_paciente' => $validated['id_paciente'],
                'id_cita' => $validated['id_cita'] ?? null,
                'fecha_hora_inicio' => $validated['fecha_hora_inicio'],
                'fecha_hora_fin' => $validated['estado'] === 'FINALIZADA' && empty($validated['producto_usado']) ? Carbon::now() : null,
                'estado' => empty($validated['producto_usado']) ? $validated['estado'] : 'EN_CURSO',
                'observaciones' => $validated['observaciones'] ?? null,
                'recomendaciones' => $validated['recomendaciones'] ?? null,
                'total_final' => ImporteServicioAtencion::decimalTotal($totalCentavos + Moneda::centavos($domicilio?->costo_domicilio ?? 0)),
            ] + ($domicilio ? ['costo_domicilio' => $domicilio->costo_domicilio] : []));

            // Asignar profesional principal (CU33)
            ParticipacionAtencion::create([
                'id_atencion' => $atencion->id_atencion,
                'id_profesional' => $validated['id_profesional'],
                'rol_atencion' => 'PRINCIPAL',
            ]);

            if ($domicilio?->id_planificacion && (int) $currentUser->id_persona !== (int) $validated['id_profesional']) {
                $atencion->participaciones()->create(['id_profesional' => $currentUser->id_persona, 'rol_atencion' => 'GROOMER']);
            }

            // Crear registros de servicios realizados (CU32)
            foreach ($serviciosData as $srv) {
                AtencionServicio::create(array_merge($srv, ['id_atencion' => $atencion->id_atencion]));
            }

            if ($equipo !== null) {
                foreach (array_unique(array_column($serviciosData, 'id_profesional_ejecutor')) as $ejecutor) {
                    $atencion->participaciones()->firstOrCreate(['id_profesional' => $ejecutor], ['rol_atencion' => 'GROOMER']);
                }
            }

            // Datos específicos según el tipo
            if ($validated['tipo_atencion'] === 'VETERINARIA') {
                $atencionVet = AtencionVeterinaria::create([
                    'id_atencion' => $atencion->id_atencion,
                    'motivo_consulta' => $validated['motivo_consulta'],
                    'anamnesis' => $validated['anamnesis'] ?? null,
                    'sintomas' => $validated['sintomas'] ?? null,
                    'conclusion' => $validated['conclusion'] ?? null,
                    'fecha_reconsulta' => $validated['fecha_reconsulta'] ?? null,
                ]);

                SeguimientoClinico::sincronizar($atencionVet, $atencion);

                // Registrar signos vitales si se ingresaron
                if (filled($validated['peso'] ?? null) || filled($validated['temperatura'] ?? null)
                    || filled($validated['frecuencia_cardiaca'] ?? null) || filled($validated['frecuencia_respiratoria'] ?? null)) {
                    RegistroSignosVital::create([
                        'id_atencion' => $atencion->id_atencion,
                        'fecha_hora' => now(),
                        'peso' => $validated['peso'] ?? null,
                        'temperatura' => $validated['temperatura'] ?? null,
                        'frecuencia_cardiaca' => $validated['frecuencia_cardiaca'] ?? null,
                        'frecuencia_respiratoria' => $validated['frecuencia_respiratoria'] ?? null,
                    ]);
                }
            } else {
                AtencionEstetica::create([
                    'id_atencion' => $atencion->id_atencion,
                    'modalidad' => $validated['modalidad'] ?? 'BAÑO Y CORTE',
                    'estado_pelaje' => $validated['estado_pelaje'] ?? 'NORMAL',
                    'caracteristicas_observadas' => $validated['caracteristicas_observadas'] ?? null,
                ] + (filled($validated['observaciones_cierre'] ?? null) ? ['observaciones_cierre' => $validated['observaciones_cierre']] : []));
                if (! empty($validated['producto_usado'])) {
                    app(MovimientosInventario::class)->consumir([
                        'id_atencion' => $atencion->getKey(),
                        'id_producto' => $validated['producto_usado'],
                        'cantidad' => $validated['cantidad_usada'],
                    ]);
                    if ($validated['estado'] === 'FINALIZADA') {
                        $atencion->update(['estado' => 'FINALIZADA', 'fecha_hora_fin' => now()]);
                    }
                }
            }

            if ($validated['estado'] === 'FINALIZADA') {
                app(RealizarSesionSuscripcion::class)->finalizar($cita, $atencion, $currentUser);
            }

            // Registrar el ingreso en espera no inicia ni completa la cita.
            if ($cita && $validated['estado'] !== 'PENDIENTE') {
                $cita->update(['estado' => $validated['estado'] === 'FINALIZADA' ? ($domicilio ? 'COMPLETADA' : 'ATENDIDA') : 'EN_ATENCION']);
            }
            if ($domicilio && $validated['estado'] !== 'PENDIENTE') {
                if ($validated['estado'] === 'FINALIZADA') {
                    $domicilio->update(['estado' => 'COMPLETADO', 'conformidad' => $validated['conformidad'] ?? $domicilio->conformidad]);
                } elseif ($domicilio->estado !== 'COMPLETADO') {
                    $domicilio->update(['estado' => 'EN_ATENCION']);
                }
            }

            return $atencion;
        });

        AuditService::log(
            'REGISTRAR_ATENCION',
            'ATENCIONES',
            [
                'id_atencion' => $atencion->id_atencion,
                'id_paciente' => $atencion->id_paciente,
                'tipo' => $validated['tipo_atencion'],
                'estado' => $validated['estado'],
            ],
            $atencion,
            null,
            'EXITO',
            "Atención #{$atencion->id_atencion} ({$validated['tipo_atencion']}) registrada para paciente #{$atencion->id_paciente}"
        );

        if ($request->expectsJson()) {
            return response()->json([
                'message' => 'Atención registrada exitosamente.',
                'id' => $atencion->id_atencion,
                'refresh' => route('atenciones.show', $atencion->id_atencion, false),
            ], 201);
        }

        return redirect()->route('atenciones.show', $atencion->id_atencion)
            ->with('success', 'Atención registrada exitosamente.');
    }

    /**
     * CU15: Guarda una atención urgente inmediata sin exigir cita previa.
     */
    public function storeUrgente(Request $request): RedirectResponse
    {
        /** @var Usuario $usuario */
        $usuario = Auth::user();
        abort_unless($usuario->puedeRegistrarUrgencia(), 403);
        $v = $request->validate([
            'id_paciente' => ['required_without:provisional_nombre', 'nullable', 'integer', Rule::exists('pacientes', 'id_paciente')->where('estado', 'ACTIVO')],
            'provisional_id_propietario' => ['nullable', 'prohibits:id_paciente', 'integer', 'exists:propietarios,id_persona'],
            'provisional_nombre' => ['required_without:id_paciente', 'prohibits:id_paciente', 'nullable', 'string', 'max:50'],
            'provisional_id_raza' => ['required_without:id_paciente', 'nullable', 'integer', 'exists:razas,id_raza'],
            'provisional_sexo' => ['required_without:id_paciente', 'nullable', 'in:MACHO,HEMBRA'],
            'id_profesional' => ['required', 'integer', Rule::exists('profesionales', 'id_persona')->where('estado', 'ACTIVO')],
            'id_servicio' => ['required', 'integer', Rule::exists('servicios', 'id_servicio')->where('estado', 'ACTIVO')],
            'motivo_urgencia' => ['required', 'string', 'max:255'],
            'anamnesis' => ['nullable', 'string'], 'sintomas' => ['nullable', 'string'], 'observaciones' => ['nullable', 'string'],
            'peso' => ['nullable', 'numeric', 'min:0'], 'temperatura' => ['nullable', 'numeric', 'between:30,45'],
            'frecuencia_cardiaca' => ['nullable', 'integer', 'min:0'], 'frecuencia_respiratoria' => ['nullable', 'integer', 'min:0'],
        ]);
        if (! $usuario->canWriteClinical() && collect(['anamnesis', 'sintomas', 'observaciones', 'peso', 'temperatura', 'frecuencia_cardiaca', 'frecuencia_respiratoria'])->contains(fn ($k) => filled($v[$k] ?? null))) {
            throw ValidationException::withMessages(['motivo_urgencia' => 'Recepción solo puede registrar el ingreso administrativo.']);
        }
        $atencion = DB::transaction(function () use ($v, $usuario) {
            $paciente = isset($v['id_paciente']) ? Paciente::findOrFail($v['id_paciente']) : Paciente::create([
                'nombre' => $v['provisional_nombre'],
                'id_propietario' => $v['provisional_id_propietario'] ?? null,
                'id_raza' => $v['provisional_id_raza'],
                'sexo' => $v['provisional_sexo'],
                'estado' => 'ACTIVO',
            ]);
            FichaMedica::firstOrCreate(
                ['id_paciente' => $paciente->id_paciente],
                ['fecha_apertura' => now()->toDateString()]
            );
            $servicio = Servicio::findOrFail($v['id_servicio']);
            $servicio->validarEspecie($paciente->especie, 'id_servicio');
            $precio = $servicio->precioParaEspecie($paciente->id_especie);
            $atencion = Atencion::create(['id_paciente' => $paciente->id_paciente, 'id_cita' => null, 'fecha_hora_inicio' => now(), 'estado' => 'EN_CURSO', 'es_urgencia' => true, 'motivo_urgencia' => $v['motivo_urgencia'], 'total_final' => $precio, 'observaciones' => $usuario->canWriteClinical() ? ($v['observaciones'] ?? null) : null]);
            ParticipacionAtencion::create(['id_atencion' => $atencion->id_atencion, 'id_profesional' => $v['id_profesional'], 'rol_atencion' => 'PRINCIPAL']);
            AtencionServicio::create(['id_atencion' => $atencion->id_atencion, 'id_servicio' => $servicio->id_servicio, 'cantidad' => 1, 'precio_unitario' => $precio, 'descuento' => 0]);
            if ($usuario->canWriteClinical()) {
                AtencionVeterinaria::create(['id_atencion' => $atencion->id_atencion, 'motivo_consulta' => $v['motivo_urgencia'], 'tipo' => 'EMERGENCIA', 'anamnesis' => $v['anamnesis'] ?? null, 'sintomas' => $v['sintomas'] ?? null]);
                $signos = array_filter(array_intersect_key($v, array_flip(['peso', 'temperatura', 'frecuencia_cardiaca', 'frecuencia_respiratoria'])), fn ($x) => $x !== null && $x !== '');
                if ($signos) {
                    RegistroSignosVital::create($signos + ['id_atencion' => $atencion->id_atencion, 'fecha_hora' => now()]);
                }
            }
            AuditService::log('REGISTRAR_ATENCION_URGENTE', 'ATENCIONES', ['id_paciente' => $paciente->id_paciente], $atencion);

            return $atencion;
        });
        $ocupado = Cita::where('id_profesional', $v['id_profesional'])->whereNotIn('estado', ['CANCELADA', 'INASISTENCIA', 'NO_ASISTIO'])->where('fecha_hora_inicio', '<=', now())->where('fecha_hora_fin', '>', now())->exists();

        return redirect()->route('atenciones.show', $atencion->id_atencion)->with('success', 'Ingreso urgente registrado sin cita previa.')->with('warning', $ocupado ? 'El profesional tiene actividad coincidente; coordine la atención urgente.' : null);
    }

    public function iniciarClinicaUrgente(int $id): RedirectResponse
    {
        /** @var Usuario|null $usuario */
        $usuario = Auth::user();
        if (! $usuario?->canWriteClinical()) {
            abort(403, 'Solo el personal clínico autorizado puede iniciar la atención médica.');
        }

        DB::transaction(function () use ($id) {
            $atencion = Atencion::whereKey($id)->lockForUpdate()->firstOrFail();
            if ($atencion->estado !== 'EN_CURSO' || ! $atencion->es_urgencia
                || $atencion->atencionVeterinaria()->exists()) {
                throw ValidationException::withMessages(['error' => 'Este ingreso no admite iniciar una atención clínica.']);
            }
            AtencionVeterinaria::create([
                'id_atencion' => $atencion->id_atencion,
                'motivo_consulta' => $atencion->motivo_urgencia ?: $atencion->observaciones,
                'tipo' => 'EMERGENCIA',
            ]);
        });

        return back()->with('success', 'Atención clínica de urgencia iniciada.');
    }

    /**
     * Inicia una atención pendiente sin duplicar su registro.
     */
    public function iniciarPendiente(Request $request, int $id): RedirectResponse
    {
        $datos = $request->validate(['id_profesional_inicio' => ['required', 'integer', 'min:1']]);
        $iniciada = app(IniciarAtencionPendiente::class)->iniciar($id, (int) $datos['id_profesional_inicio'], $request->user());

        return redirect()->route('atenciones.show', $id)->with('success', $iniciada
            ? 'Atención iniciada. Ahora está en curso.'
            : 'La atención ya estaba en curso.');
    }

    /**
     * Muestra la ficha completa y resumen de la atención con todos sus componentes clínicos.
     */
    public function show(int $id): View
    {
        /** @var Usuario $currentUser */
        $currentUser = Auth::user();
        if (! $currentUser->canAccessModule('atenciones')) {
            abort(403);
        }

        $atencion = Atencion::with([
            'paciente.propietario.persona',
            'paciente.raza.especie', 'paciente.especieSinRaza',
            'cita',
            'atencionVeterinaria.diagnosticos',
            'atencionVeterinaria.tratamientos',
            'atencionVeterinaria.procedimientos.estudioLaboratorio',
            'atencionVeterinaria.procedimientos.cirugia',
            'atencionVeterinaria.registrosSignosVitales',
            'atencionEstetica',
            'atencionServicios.ejecutor.persona',
            'participaciones.profesional.persona',
            'atencionServicios.servicio',
            'observacionesRegistros.usuario.persona',
        ])->findOrFail($id);

        $visita = $atencion->cita?->servicioDomicilio;
        if ($visita?->id_planificacion && ! \App\Modulos\ServiciosEspeciales\Models\ServicioDomicilio::administra($currentUser)) {
            abort_unless($visita->planificacion->integrantes()->whereKey($currentUser->id_persona)->exists(), 403);
        }

        $profesionales = Profesional::with('persona')->where('estado', 'ACTIVO')->get();
        $servicios = Servicio::where('estado', 'ACTIVO')->orderBy('nombre')->get();

        $isReadOnly = ! $currentUser->canAccessModule('atenciones', 'write') || $currentUser->hasRole('ADMIN');
        $canClinical = $currentUser->canAccessModule('historial_clinico');

        return view('atenciones.show', [
            'atencion' => $atencion,
            'profesionales' => $profesionales,
            'servicios' => $servicios,
            'isReadOnly' => $isReadOnly,
            'canClinical' => $canClinical,
            'canWriteClinical' => $currentUser->canWriteClinical(),
            'canFinalizar' => $atencion->estado === 'EN_CURSO' && $this->puedeFinalizar($currentUser, $atencion),
            'canIniciarPendiente' => app(IniciarAtencionPendiente::class)->puede($currentUser, $atencion),
            'responsablePendiente' => $atencion->participaciones->firstWhere('rol_atencion', 'PRINCIPAL')?->id_profesional ?? $atencion->cita?->id_profesional,
            'productosConsumo' => $currentUser->canWriteClinical() && $currentUser->canAccessModule('inventario') ? Producto::whereIn('uso_catalogo', ['MEDICO', 'AMBOS'])->where('estado', 'ACTIVO')->orderBy('nombre')->get() : collect(),
        ]);
    }

    /**
     * CU9: Registra un diagnóstico asociado a la atención veterinaria.
     */
    public function storeDiagnostico(Request $request, int $id): RedirectResponse
    {
        /** @var Usuario $currentUser */
        $currentUser = Auth::user();
        if (! $currentUser->canWriteClinical()) {
            abort(403, 'Solo el personal médico veterinario puede registrar diagnósticos.');
        }

        $atencion = Atencion::with('atencionVeterinaria')->findOrFail($id);
        if (! $atencion->atencionVeterinaria) {
            return back()->with('error', 'Solo las atenciones de tipo veterinario admiten diagnósticos clínicos.');
        }

        $validated = $request->validate([
            'nombre' => ['required', 'string', 'max:100'],
            'tipo' => ['required', 'string', 'in:PRESUNTIVO,DEFINITIVO'],
            'descripcion' => ['nullable', 'string'],
            'observaciones' => ['nullable', 'string'],
        ], [
            'nombre.required' => 'El nombre del diagnóstico es obligatorio.',
        ]);

        $diag = Diagnostico::create([
            'id_atencion' => $atencion->id_atencion,
            'nombre' => $validated['nombre'],
            'tipo' => $validated['tipo'],
            'descripcion' => $validated['descripcion'] ?? null,
            'observaciones' => $validated['observaciones'] ?? null,
        ]);

        AuditService::log(
            'REGISTRAR_DIAGNOSTICO',
            'HISTORIAL',
            [
                'id_atencion' => $atencion->id_atencion,
                'id_diagnostico' => $diag->id_diagnostico,
                'nombre' => $diag->nombre,
                'tipo' => $diag->tipo,
            ],
            $diag,
            null,
            'EXITO',
            "Diagnóstico '{$diag->nombre}' registrado en atención #{$atencion->id_atencion}"
        );

        return back()->with('success', 'Diagnóstico registrado exitosamente.');
    }

    /**
     * CU9: Actualiza un diagnóstico existente.
     */
    public function updateDiagnostico(Request $request, int $id, int $idDiagnostico): RedirectResponse
    {
        /** @var Usuario $currentUser */
        $currentUser = Auth::user();
        if (! $currentUser->canWriteClinical()) {
            abort(403, 'Solo el personal médico veterinario puede modificar diagnósticos.');
        }

        $diag = Diagnostico::where('id_atencion', $id)->findOrFail($idDiagnostico);

        $validated = $request->validate([
            'nombre' => ['required', 'string', 'max:100'],
            'tipo' => ['required', 'string', 'in:PRESUNTIVO,DEFINITIVO'],
            'descripcion' => ['nullable', 'string'],
            'observaciones' => ['nullable', 'string'],
        ]);

        $diag->update($validated);

        AuditService::log(
            'MODIFICAR_DIAGNOSTICO',
            'HISTORIAL',
            ['id_diagnostico' => $diag->id_diagnostico, 'nombre' => $diag->nombre],
            $diag,
            null,
            'EXITO',
            "Diagnóstico #{$diag->id_diagnostico} actualizado en atención #{$id}"
        );

        return back()->with('success', 'Diagnóstico actualizado correctamente.');
    }

    /**
     * CU9: Registra un tratamiento asociado al paciente y a la atención.
     */
    public function storeTratamiento(Request $request, int $id): RedirectResponse
    {
        /** @var Usuario $usuario */
        $usuario = Auth::user();
        abort_unless($usuario->canWriteClinical(), 403);
        $vet = AtencionVeterinaria::findOrFail($id);
        $atencion = $vet->atencion;
        $datos = app(DatosTratamiento::class)->validar($request->all());
        DB::transaction(function () use ($datos, $atencion, $vet) {
            $tratamiento = Tratamiento::create($datos + ['id_paciente' => $atencion->id_paciente]);
            $vet->tratamientos()->attach($tratamiento->id_tratamiento, ['tipo_relacion' => 'PRESCRIPCION']);
            AuditService::log('REGISTRAR_TRATAMIENTO', 'HISTORIAL', ['id_atencion' => $atencion->id_atencion], $tratamiento);
        });

        return back()->with('success', 'Tratamiento registrado con todos sus datos.');
    }

    /**
     * CU9: Actualiza un tratamiento indicado.
     */
    public function updateTratamiento(Request $request, int $id, int $idTratamiento): RedirectResponse
    {
        /** @var Usuario $usuario */
        $usuario = Auth::user();
        abort_unless($usuario->canWriteClinical(), 403);
        $vet = AtencionVeterinaria::findOrFail($id);
        $tratamiento = $vet->tratamientos()->where('tratamientos.id_tratamiento', $idTratamiento)->firstOrFail();
        $datos = app(DatosTratamiento::class)->validar($request->all(), $tratamiento);
        $antes = $tratamiento->toArray();
        $tratamiento->update($datos);
        AuditService::log('MODIFICAR_TRATAMIENTO', 'HISTORIAL', ['antes' => $antes, 'id_atencion' => $id], $tratamiento);

        return back()->with('success', 'Tratamiento actualizado.');
    }

    /**
     * CU32: Registra un servicio efectivamente prestado durante la atención.
     */
    public function storeServicio(Request $request, int $id): RedirectResponse
    {
        return app(ControlCaja::class)->ejecutar(function () use ($request, $id) {
            /** @var Usuario $currentUser */
            $currentUser = Auth::user();
            if (! $currentUser->canAccessModule('atenciones')) {
                abort(403);
            }

            $atencion = Atencion::whereKey($id)->lockForUpdate()->firstOrFail();
            if ($atencion->cita?->servicioDomicilio?->id_planificacion) {
                throw ValidationException::withMessages(['servicios' => 'Los servicios registrados para la visita se conservan. Informa una incidencia para revisar una corrección.']);
            }
            if ($atencion->estado !== 'EN_CURSO') {
                return back()->withErrors(['error' => 'No se pueden añadir servicios a una atención que ya ha sido finalizada o cancelada.']);
            }

            $validated = $request->validate([
                'id_servicio' => ['required', 'integer', 'exists:servicios,id_servicio'],
                'cantidad' => ['required', ...ImporteServicioAtencion::CANTIDAD],
                'descuento' => ['nullable', ...ImporteServicioAtencion::IMPORTE],
            ]);

            $cantidad = (int) $validated['cantidad'];
            $servicioModel = app(ServicioParaAtencion::class)->obtenerActivo((int) $validated['id_servicio']);
            $servicioModel->validarEspecie($atencion->paciente?->especie, 'id_servicio');
            $linea = [
                'id_atencion' => $atencion->id_atencion,
                'id_servicio' => $servicioModel->id_servicio,
                'cantidad' => $cantidad,
                'precio_unitario' => $servicioModel->precioParaEspecie($atencion->paciente?->id_especie),
                'descuento' => $validated['descuento'] ?? 0,
            ];
            ImporteServicioAtencion::validar($linea, $currentUser);
            AtencionServicio::create($linea);
            $atencion->update(['total_final' => ImporteServicioAtencion::total($atencion)]);

            AuditService::log(
                'REGISTRAR_SERVICIO_ATENCION',
                'ATENCIONES',
                [
                    'id_atencion' => $atencion->id_atencion,
                    'id_servicio' => $servicioModel->id_servicio,
                    'servicio' => $servicioModel->nombre,
                    'cantidad' => $cantidad,
                ],
                $atencion,
                null,
                'EXITO',
                "Servicio '{$servicioModel->nombre}' agregado a atención #{$atencion->id_atencion}"
            );

            return back()->with('success', "Servicio '{$servicioModel->nombre}' añadido a la atención.");

        });
    }

    /**
     * CU32: Elimina un servicio de la atención.
     */
    public function deleteServicio(int $id, int $idServicio): RedirectResponse
    {
        return app(ControlCaja::class)->ejecutar(function () use ($id, $idServicio) {
            /** @var Usuario $currentUser */
            $currentUser = Auth::user();
            if (! $currentUser->canAccessModule('atenciones')) {
                abort(403);
            }

            $atencion = Atencion::whereKey($id)->lockForUpdate()->firstOrFail();
            if ($atencion->cita?->servicioDomicilio?->id_planificacion) {
                throw ValidationException::withMessages(['servicios' => 'Los servicios registrados para la visita se conservan. Informa una incidencia para revisar una corrección.']);
            }
            if ($atencion->estado !== 'EN_CURSO') {
                return back()->withErrors(['error' => 'No se pueden remover servicios de una atención que ya ha sido finalizada o cancelada.']);
            }

            $item = AtencionServicio::where('id_atencion', $id)
                ->where(function ($q) use ($idServicio) {
                    $q->where('id_atencion_servicio', $idServicio)
                        ->orWhere('id_servicio', $idServicio);
                })->firstOrFail();
            $item->delete();

            $atencion->update(['total_final' => ImporteServicioAtencion::total($atencion)]);

            AuditService::log(
                'ELIMINAR_SERVICIO_ATENCION',
                'ATENCIONES',
                ['id_atencion' => $id, 'id_atencion_servicio' => $idServicio],
                $atencion,
                null,
                'EXITO',
                "Servicio removido de atención #{$id}"
            );

            return back()->with('success', 'Servicio removido de la atención.');

        });
    }

    /**
     * CU33: Asocia un profesional participante a la atención.
     */
    public function storeParticipante(Request $request, int $id): RedirectResponse
    {
        /** @var Usuario $currentUser */
        $currentUser = Auth::user();
        if (! $currentUser->canAccessModule('atenciones')) {
            abort(403);
        }

        $atencion = Atencion::findOrFail($id);
        if ($atencion->estado !== 'EN_CURSO') {
            return back()->withErrors(['error' => 'No se pueden asociar participantes a una atención finalizada o cancelada.']);
        }

        $validated = $request->validate([
            'id_profesional' => ['required', 'integer', 'exists:profesionales,id_persona'],
            'rol_atencion' => ['required', 'string', 'in:PRINCIPAL,ASISTENTE,CIRUJANO,ANESTESISTA,OBSERVADOR,GROOMER'],
            'observaciones' => ['nullable', 'string', 'max:255'],
        ]);

        $profesional = Profesional::with('persona')->findOrFail($validated['id_profesional']);
        if ($profesional->estado !== 'ACTIVO') {
            return back()->withErrors(['id_profesional' => 'El profesional seleccionado no se encuentra habilitado/activo.']);
        }

        ParticipacionAtencion::create([
            'id_atencion' => $atencion->id_atencion,
            'id_profesional' => $profesional->id_persona,
            'rol_atencion' => $validated['rol_atencion'],
            'observaciones' => $validated['observaciones'] ?? null,
        ]);

        AuditService::log(
            'AGREGAR_PROFESIONAL_PARTICIPANTE',
            'ATENCIONES',
            [
                'id_atencion' => $atencion->id_atencion,
                'id_profesional' => $profesional->id_persona,
                'rol_atencion' => $validated['rol_atencion'],
            ],
            $atencion,
            null,
            'EXITO',
            "Profesional {$profesional->persona->nombre} agregado como {$validated['rol_atencion']} en atención #{$atencion->id_atencion}"
        );

        return back()->with('success', 'Profesional participante registrado en la atención.');
    }

    /**
     * CU33: Remueve un profesional participante de la atención.
     */
    public function deleteParticipante(int $id, int $idParticipacion): RedirectResponse
    {
        /** @var Usuario $currentUser */
        $currentUser = Auth::user();
        if (! $currentUser->canAccessModule('atenciones')) {
            abort(403);
        }

        $atencion = Atencion::findOrFail($id);
        if ($atencion->estado !== 'EN_CURSO') {
            return back()->withErrors(['error' => 'No se pueden remover participantes de una atención finalizada o cancelada.']);
        }

        $participacion = ParticipacionAtencion::where('id_atencion', $id)->findOrFail($idParticipacion);
        $participacion->delete();

        return back()->with('success', 'Profesional participante removido.');
    }

    /**
     * CU34: Registra una observación clínica o administrativa vinculada a la atención y mascota.
     */
    public function storeObservacion(Request $request, int $id): RedirectResponse
    {
        /** @var Usuario $currentUser */
        $currentUser = Auth::user();

        $validated = $request->validate([
            'tipo' => ['required', 'string', 'in:CLINICA,ADMINISTRATIVA'],
            'categoria' => ['nullable', 'string', 'max:50'],
            'observacion' => ['required', 'string'],
        ], [
            'observacion.required' => 'Debe ingresar el texto de la observación.',
        ]);

        // Restricción: solo personal clínico puede registrar observaciones clínicas
        if ($validated['tipo'] === 'CLINICA' && ! $currentUser->canWriteClinical()) {
            abort(403, 'No tienes privilegios para registrar observaciones de índole clínica.');
        }

        $atencion = Atencion::findOrFail($id);

        $obs = ObservacionRegistro::create([
            'id_paciente' => $atencion->id_paciente,
            'id_atencion' => $atencion->id_atencion,
            'id_usuario' => $currentUser->id_usuario,
            'tipo' => $validated['tipo'],
            'categoria' => $validated['categoria'] ?? 'GENERAL',
            'observacion' => $validated['observacion'],
            'fecha_hora' => now(),
        ]);

        AuditService::log(
            'REGISTRAR_OBSERVACION',
            'ATENCIONES',
            [
                'id_atencion' => $atencion->id_atencion,
                'id_observacion' => $obs->id_observacion,
                'tipo' => $obs->tipo,
            ],
            $obs,
            null,
            'EXITO',
            "Observación {$obs->tipo} registrada por {$currentUser->nombre_usuario} en atención #{$atencion->id_atencion}"
        );

        return back()->with('success', "Observación {$validated['tipo']} agregada correctamente.");
    }

    /**
     * Finaliza una atención en curso y calcula resumen para pase a Caja.
     */
    public function finalizar(Request $request, int $id): RedirectResponse
    {
        return app(ControlCaja::class)->ejecutar(function () use ($request, $id) {
            /** @var Usuario $currentUser */
            $currentUser = Auth::user();
            $referencia = Atencion::findOrFail($id);
            $cita = $referencia->id_cita ? Cita::whereKey($referencia->id_cita)->lockForUpdate()->first() : null;
            $domicilio = $cita?->servicioDomicilio()->lockForUpdate()->first();
            $atencion = Atencion::with(['atencionServicios', 'atencionVeterinaria', 'atencionEstetica'])
                ->lockForUpdate()->findOrFail($id);

            abort_unless($this->puedeFinalizar($currentUser, $atencion), 403);
            if (in_array($atencion->estado, Atencion::ESTADOS_EN_ESPERA, true)) {
                throw ValidationException::withMessages(['estado' => 'Inicia la atención antes de finalizarla.']);
            }
            if ($atencion->estado !== 'EN_CURSO') {
                throw ValidationException::withMessages(['estado' => 'Solo se puede finalizar una atención en curso.']);
            }
            if ($domicilio?->estado === 'CANCELADO') {
                throw ValidationException::withMessages(['conformidad' => 'La visita a domicilio está cancelada.']);
            }
            if ($domicilio?->id_planificacion) {
                app(\App\Modulos\ServiciosEspeciales\Services\EjecutarRecorrido::class)->autorizarEquipo($domicilio->planificacion, $currentUser);
                if ($domicilio->incidencia || $atencion->atencionServicios->isEmpty()) {
                    throw ValidationException::withMessages(['servicios' => 'Registra los servicios realizados y resuelve las incidencias antes del cierre.']);
                }
            }
            $cierre = $request->validate(['observaciones_cierre' => 'nullable|string|max:2000', 'conformidad' => 'nullable|string|max:2000']);
            app(RealizarSesionSuscripcion::class)->finalizar($cita, $atencion, $currentUser);
            $nuevoTotal = ImporteServicioAtencion::total($atencion);

            $atencion->update([
                'estado' => 'FINALIZADA',
                'fecha_hora_fin' => Carbon::now(),
                'total_final' => $nuevoTotal,
                'observaciones' => $request->input('observaciones', $atencion->observaciones),
                'recomendaciones' => $request->input('recomendaciones', $atencion->recomendaciones),
            ]);
            if (filled($cierre['observaciones_cierre'] ?? null)) {
                $atencion->atencionEstetica()->update(['observaciones_cierre' => $cierre['observaciones_cierre']]);
            }
            if ($cita) {
                $cita->update(['estado' => $domicilio ? 'COMPLETADA' : 'ATENDIDA']);
            }
            if ($domicilio) {
                $domicilio->update(['estado' => 'COMPLETADO', 'conformidad' => $cierre['conformidad'] ?? $domicilio->conformidad]);
            }

            AuditService::log(
                'FINALIZAR_ATENCION',
                'ATENCIONES',
                ['id_atencion' => $atencion->id_atencion, 'total_final' => $nuevoTotal],
                $atencion,
                null,
                'EXITO',
                "Atención #{$atencion->id_atencion} finalizada con total de Bs. {$nuevoTotal}"
            );

            return redirect()->route('atenciones.show', $atencion->id_atencion)
                ->with('success', 'Atención finalizada con éxito. Puede proceder al cobro en Caja.');

        });
    }

    private function puedeFinalizar(Usuario $usuario, Atencion $atencion): bool
    {
        if (! $usuario->canAccessModule('atenciones', 'write') || $usuario->hasRole('ADMIN')) {
            return false;
        }

        $clinica = $atencion->atencionVeterinaria || $atencion->es_urgencia
            || str_starts_with((string) $atencion->observaciones, 'Ingreso de urgencia: ');

        return (! $clinica || $usuario->canWriteClinical())
            && (! $atencion->atencionEstetica || AccesoSuscripciones::registraEstetica($usuario));
    }

    /**
     * Cancela una atención.
     */
    public function cancelar(Request $request, int $id): RedirectResponse
    {
        /** @var Usuario $currentUser */
        $currentUser = Auth::user();
        if (! $currentUser->canAccessModule('atenciones')) {
            abort(403);
        }

        $atencion = Atencion::findOrFail($id);
        $motivo = $request->input('motivo', 'Cancelada por el profesional.');

        $cancelar = function () use ($atencion, $motivo): void {
            $cita = $atencion->id_cita ? Cita::whereKey($atencion->id_cita)->lockForUpdate()->first() : null;
            $domicilio = $cita?->servicioDomicilio()->lockForUpdate()->first();
            if ($domicilio && ($domicilio->estado === 'COMPLETADO' || $atencion->total_pagado > 0)) {
                throw ValidationException::withMessages(['motivo' => 'Revisa el cierre y los pagos de la visita antes de cancelarla.']);
            }
            $atencion->update([
                'estado' => 'CANCELADA',
                'observaciones' => trim(($atencion->observaciones ?? '')." [Cancelada: {$motivo}]"),
            ]);
            if ($domicilio) {
                $domicilio->update(['estado' => 'CANCELADO']);
                $cita->update(['estado' => 'CANCELADA', 'motivo_cancelacion' => $motivo]);
            }
        };
        if ($atencion->id_cita) {
            app(ControlCaja::class)->ejecutar($cancelar);
        } else {
            $cancelar();
        }

        AuditService::log(
            'CANCELAR_ATENCION',
            'ATENCIONES',
            ['id_atencion' => $atencion->id_atencion, 'motivo' => $motivo],
            $atencion,
            null,
            'EXITO',
            "Atención #{$atencion->id_atencion} cancelada: {$motivo}"
        );

        return redirect()->route('atenciones.show', $atencion->id_atencion)
            ->with('success', 'Atención cancelada correctamente.');
    }

    public function storeConsumo(Request $request, int $id): RedirectResponse
    {
        app(MovimientosInventario::class)->consumir(array_merge($request->all(), ['id_atencion' => $id]));

        return back()->with('success', 'Consumo registrado en inventario; no modifica el cobro.');
    }
}
