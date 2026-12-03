<?php

namespace App\Modulos\ServiciosEspeciales\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Modulos\AdministracionSeguridad\Models\Usuario;
use App\Modulos\AgendaAtencion\Models\Atencion;
use App\Modulos\ClientesMascotas\Models\Paciente;
use App\Modulos\InventarioProductos\Services\AccesoInventario;
use App\Modulos\ServiciosEspeciales\Models\Paquete;
use App\Modulos\ServiciosEspeciales\Models\Suscripcion;
use App\Modulos\ServiciosEspeciales\Services\GestionPaquetes;
use App\Modulos\ServiciosProfesionales\Models\Servicio;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class PaqueteWebController extends Controller
{
    /**
     * Catálogo de paquetes con servicios incluidos, precios y KPIs.
     */
    public function index(Request $request): View
    {
        /** @var Usuario $currentUser */
        $currentUser = Auth::user();
        if (! $currentUser->canAccessModule('paquetes')) {
            abort(403, 'No tienes permisos para acceder a paquetes.');
        }

        $query = Paquete::with(['detallePaquetes.servicio', 'suscripciones'])->orderByDesc('id_paquete');

        if ($search = $request->input('search')) {
            $query->where(function ($q) use ($search) {
                $q->whereLike('nombre', "%{$search}%")
                    ->orWhereLike('descripcion', "%{$search}%");
            });
        }

        if ($estado = $request->input('estado')) {
            $query->where('estado', $estado);
        }

        $paquetes = $query->paginate(12)->withQueryString();

        // KPIs
        $totalPaquetes = Paquete::count();
        $paquetesActivos = Paquete::where('estado', 'ACTIVO')->count();
        $suscripcionesActivas = Suscripcion::where('estado', 'ACTIVO')->count();
        $totalPacientesSuscritos = Suscripcion::where('estado', 'ACTIVO')->distinct('id_paciente')->count('id_paciente');

        return view('paquetes.index', compact(
            'paquetes',
            'totalPaquetes',
            'paquetesActivos',
            'suscripcionesActivas',
            'totalPacientesSuscritos'
        ));
    }

    /**
     * Formulario de creación de paquete.
     */
    public function create(): View
    {
        AccesoInventario::admin('paquetes');
        /** @var Usuario $currentUser */
        $currentUser = Auth::user();
        if (! $currentUser->canAccessModule('paquetes')) {
            abort(403, 'No tienes permisos para crear paquetes.');
        }

        $servicios = Servicio::where('estado', 'ACTIVO')->orderBy('nombre')->get();

        return view('paquetes.create', compact('servicios'));
    }

    /**
     * Almacena un paquete con sus servicios incluidos y cantidades.
     */
    public function store(Request $request): RedirectResponse
    {
        $p = app(GestionPaquetes::class)->guardar($request->all());

        return redirect()->route('paquetes.edit', $p->id_paquete)->with('success', 'Paquete guardado.');
    }

    /**
     * Formulario de edición de un paquete.
     */
    public function edit(Paquete $paquete): View
    {
        /** @var Usuario $currentUser */
        $currentUser = Auth::user();
        if (! $currentUser->canAccessModule('paquetes')) {
            abort(403, 'No tienes permisos para editar paquetes.');
        }

        $paquete->load('detallePaquetes.servicio');
        $servicios = Servicio::where(fn ($q) => $q->where('estado', 'ACTIVO')->orWhereIn('id_servicio', $paquete->detallePaquetes->pluck('id_servicio')))->orderBy('nombre')->get();

        return view('paquetes.edit', compact('paquete', 'servicios'));
    }

    /**
     * Actualiza el paquete y sincroniza los servicios incluidos.
     */
    public function update(Request $request, Paquete $paquete): RedirectResponse
    {
        $p = app(GestionPaquetes::class)->guardar($request->all(), $paquete);

        return redirect()->route('paquetes.edit', $p->id_paquete)->with('success', 'Paquete guardado.');
    }

    /**
     * Alterna el estado ACTIVO / INACTIVO de un paquete.
     */
    public function toggleEstado(Paquete $paquete): RedirectResponse
    {
        app(GestionPaquetes::class)->guardar(['estado' => $paquete->estado === 'ACTIVO' ? 'INACTIVO' : 'ACTIVO'], $paquete);

        return back()->with('success', 'Estado del paquete actualizado.');
    }

    /**
     * Listado y gestión de suscripciones de pacientes a planes y paquetes.
     */
    public function suscripciones(Request $request): View
    {
        /** @var Usuario $currentUser */
        $currentUser = Auth::user();
        if (! $currentUser->canAccessModule('paquetes')) {
            abort(403, 'No tienes permisos para ver suscripciones.');
        }

        $query = Suscripcion::with([
            'paciente.propietario.persona',
            'paquete.detallePaquetes.servicio',
        ])->orderByDesc('id_suscripcion');

        if ($search = $request->input('search')) {
            $query->where(function ($q) use ($search) {
                $q->whereHas('paciente', function ($qp) use ($search) {
                    $qp->whereLike('nombre', "%{$search}%")
                        ->orWhereHas('propietario.persona', function ($qpp) use ($search) {
                            $qpp->whereLike('nombre', "%{$search}%")
                                ->orWhereLike('apellido1', "%{$search}%")
                                ->orWhereLike('documento', "%{$search}%");
                        });
                })->orWhereHas('paquete', function ($qp) use ($search) {
                    $qp->whereLike('nombre', "%{$search}%");
                });
            });
        }

        if ($idPaquete = $request->input('id_paquete')) {
            $query->where('id_paquete', $idPaquete);
        }

        if ($estado = $request->input('estado')) {
            $query->where('estado', $estado);
        }

        $suscripciones = $query->paginate(15)->withQueryString();

        // Calcular asistencias consumidas vs total del paquete por suscripción
        $suscripciones->getCollection()->transform(function ($suscripcion) {
            $totalAsistencias = (int) $suscripcion->paquete->detallePaquetes->sum('cantidad_incluida');

            // Calcular atenciones realizadas al paciente durante la vigencia de la suscripción
            $serviciosIds = $suscripcion->paquete->detallePaquetes->pluck('id_servicio')->all();

            $atencionesConsumidas = Atencion::where('id_paciente', $suscripcion->id_paciente)
                ->terminadas()
                ->whereDate('fecha_hora_inicio', '>=', $suscripcion->fecha_inicio)
                ->where(function ($q) use ($suscripcion) {
                    if ($suscripcion->fecha_fin) {
                        $q->whereDate('fecha_hora_inicio', '<=', $suscripcion->fecha_fin);
                    }
                })
                ->whereHas('atencionServicios', function ($q) use ($serviciosIds) {
                    $q->whereIn('atencion_servicios.id_servicio', $serviciosIds);
                })
                ->count();

            $suscripcion->total_asistencias = max($totalAsistencias, 1);
            $suscripcion->asistencias_consumidas = min($atencionesConsumidas, $suscripcion->total_asistencias);
            $suscripcion->porcentaje_consumido = (int) min(100, round(($suscripcion->asistencias_consumidas / $suscripcion->total_asistencias) * 100));

            return $suscripcion;
        });

        $paquetesDisponibles = Paquete::where('estado', 'ACTIVO')->where('es_promocion', false)->orderBy('nombre')->get();
        $pacientesDisponibles = Paciente::with(['propietario.persona', 'raza.especie'])
            ->where('estado', 'VIVO')
            ->orderBy('nombre')
            ->get();

        return view('paquetes.suscripciones', compact(
            'suscripciones',
            'paquetesDisponibles',
            'pacientesDisponibles'
        ));
    }

    /**
     * Registra una nueva suscripción de un paciente a un paquete.
     */
    public function storeSuscripcion(Request $request): RedirectResponse
    {
        /** @var Usuario $currentUser */
        $currentUser = Auth::user();
        if (! $currentUser->canAccessModule('paquetes')) {
            abort(403, 'No tienes permisos para registrar suscripciones.');
        }

        $validated = $request->validate([
            'id_paciente' => ['required', 'integer', 'exists:pacientes,id_paciente'],
            'id_paquete' => ['required', 'integer', 'exists:paquetes,id_paquete'],
            'fecha_inicio' => ['required', 'date'],
            'fecha_fin' => ['nullable', 'date', 'after_or_equal:fecha_inicio'],
        ]);

        $validated['estado'] = 'ACTIVO';
        DB::transaction(function () use ($validated) {
            $p = Paquete::whereKey($validated['id_paquete'])->lockForUpdate()->firstOrFail();
            abort_unless($p->estado === 'ACTIVO' && ! $p->es_promocion, 422, 'Seleccione un paquete activo que admita suscripciones.');
            Suscripcion::create($validated);
        });

        return redirect()->route('paquetes.suscripciones')->with('success', 'Suscripción asignada al paciente exitosamente.');
    }

    /**
     * Cancela o finaliza una suscripción de cliente.
     */
    public function cancelarSuscripcion(Suscripcion $suscripcion): RedirectResponse
    {
        /** @var Usuario $currentUser */
        $currentUser = Auth::user();
        if (! $currentUser->canAccessModule('paquetes')) {
            abort(403, 'No tienes permisos para modificar suscripciones.');
        }

        $suscripcion->update(['estado' => 'CANCELADO']);

        return redirect()->route('paquetes.suscripciones')->with('success', 'Suscripción cancelada.');
    }
}
