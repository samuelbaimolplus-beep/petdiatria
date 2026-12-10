<?php

namespace App\Modulos\ServiciosEspeciales\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Modulos\ClientesMascotas\Models\Paciente;
use App\Modulos\ServiciosEspeciales\Models\Paquete;
use App\Modulos\ServiciosEspeciales\Models\Suscripcion;
use App\Modulos\ServiciosEspeciales\Services\AccesoSuscripciones;
use App\Modulos\ServiciosEspeciales\Services\ConsumoSuscripcion;
use App\Modulos\ServiciosEspeciales\Services\GestionPaquetes;
use App\Modulos\ServiciosEspeciales\Services\PrecioPaqueteBanios;
use App\Modulos\ServiciosEspeciales\Services\ProponerSuscripcion;
use App\Modulos\ServiciosProfesionales\Models\Servicio;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

class PaqueteWebController extends Controller
{
    /**
     * Catálogo de paquetes con servicios incluidos, precios y KPIs.
     */
    public function index(Request $request): View
    {
        abort_unless(AccesoSuscripciones::configuraPaquetes($request->user()), 403);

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
        $suscripcionesActivas = Suscripcion::whereIn('estado', ['ACTIVO', 'ACTIVA'])->count();
        $totalPacientesSuscritos = Suscripcion::whereIn('estado', ['ACTIVO', 'ACTIVA'])->distinct('id_paciente')->count('id_paciente');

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
        abort_unless(AccesoSuscripciones::configuraPaquetes(Auth::user(), 'write'), 403);
        $servicios = Servicio::with('tarifasEspecie')->where('estado', 'ACTIVO')->orderBy('nombre')->get();

        return view('paquetes.create', ['servicios' => $servicios, 'configuraBanios' => Schema::hasColumn('paquetes', 'tipo_paquete')]);
    }

    /**
     * Almacena un paquete con sus servicios incluidos y cantidades.
     */
    public function store(Request $request): RedirectResponse
    {
        $desdeSuscripciones = $request->boolean('desde_suscripciones');
        if ($desdeSuscripciones) {
            abort_unless(AccesoSuscripciones::configuraPaquetes($request->user(), 'write'), 403);
            $request->validate(['tipo_paquete' => ['required']]);
        }

        $paquete = app(GestionPaquetes::class)->guardar($request->all());
        if ($desdeSuscripciones && ProponerSuscripcion::ofertaDisponible($paquete) && AccesoSuscripciones::recepcion($request->user())) {
            return redirect()->route('paquetes.suscripciones', ['nuevo_paquete' => $paquete->getKey()])
                ->with('success', 'Plan guardado. Ya puedes seleccionarlo en una propuesta.');
        }

        return redirect()->route('paquetes.edit', $paquete)->with('success', 'Paquete guardado.');
    }

    /**
     * Formulario de edición de un paquete.
     */
    public function edit(Paquete $paquete): View
    {
        abort_unless(AccesoSuscripciones::configuraPaquetes(Auth::user(), 'write'), 403);

        $paquete->load('detallePaquetes.servicio');
        $servicios = Servicio::with('tarifasEspecie')->where(fn ($q) => $q->where('estado', 'ACTIVO')->orWhereIn('id_servicio', $paquete->detallePaquetes->pluck('id_servicio')))->orderBy('nombre')->get();

        return view('paquetes.edit', compact('paquete', 'servicios') + ['configuraBanios' => Schema::hasColumn('paquetes', 'tipo_paquete')]);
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
        $recepcion = AccesoSuscripciones::recepcion($request->user());
        $admin = AccesoSuscripciones::configuraPaquetes($request->user());
        abort_unless(AccesoSuscripciones::consultaSesiones($request->user()) || $admin, 403);
        $imp01 = ProponerSuscripcion::disponible();
        if (! $recepcion && ! $admin) {
            $sesiones = $imp01 ? DB::table('sesiones_suscripcion as sesion')
                ->join('suscripciones', 'suscripciones.id_suscripcion', '=', 'sesion.id_suscripcion')
                ->join('servicios', 'servicios.id_servicio', '=', 'sesion.id_servicio')
                ->join('pacientes', 'pacientes.id_paciente', '=', 'suscripciones.id_paciente')
                ->leftJoin('citas', 'citas.id_cita', '=', 'sesion.id_cita')
                ->whereNotNull('suscripciones.fecha_pago')
                ->whereRaw('coalesce(citas.id_profesional, sesion.id_profesional_propuesto) = ?', [$request->user()->id_persona])
                ->orderByDesc('sesion.fecha_programada_original')->orderByDesc('sesion.id_sesion')
                ->paginate(20, ['sesion.id_sesion', 'sesion.estado', 'sesion.fecha_programada_original',
                    'citas.fecha_hora_inicio', 'pacientes.nombre as mascota', 'servicios.nombre as servicio', 'sesion.id_atencion', 'sesion.id_cita'])
                : null;

            return view('paquetes.sesiones', compact('sesiones'));
        }
        $puedeProponer = $recepcion && $imp01;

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
            $estado === 'ACTIVO' ? $query->whereIn('estado', ['ACTIVO', 'ACTIVA']) : $query->where('estado', $estado);
        }

        $suscripciones = $query->paginate(15)->withQueryString();

        $consumo = app(ConsumoSuscripcion::class);
        $suscripciones->getCollection()->transform(function ($suscripcion) use ($consumo) {
            $datos = $suscripcion->arquitectura_imp01 ? $consumo->detalle($suscripcion) : $consumo->consultar($suscripcion);
            $suscripcion->total_asistencias = $datos['contratadas'];
            $suscripcion->asistencias_consumidas = $datos['utilizadas'];
            $suscripcion->porcentaje_consumido = (int) round(100 * $datos['utilizadas'] / max(1, $datos['contratadas']));

            return $suscripcion;
        });

        $paquetesDisponibles = collect();
        if ($imp01) {
            $paquetesDisponibles = Paquete::with('detallePaquetes.servicio.tarifasEspecie')
                ->where('estado', 'ACTIVO')->whereNotNull('tipo_paquete')->orderBy('nombre')->get()
                ->filter(fn (Paquete $paquete) => ProponerSuscripcion::ofertaDisponible($paquete) !== null)
                ->keyBy('id_paquete');
        }
        $paquetesFiltro = Paquete::where(fn ($q) => $q->whereHas('suscripciones')
            ->orWhereIn('id_paquete', $paquetesDisponibles->keys()))->orderBy('nombre')->get(['id_paquete', 'nombre']);
        $pacientes = $puedeProponer
            ? Paciente::with(['propietario.persona', 'raza.especie', 'especieSinRaza'])->whereHas('propietario.persona')->orderBy('nombre')->get()
            : collect();
        $propietarios = $pacientes->groupBy('id_propietario')->map(function ($mascotas) {
            $persona = $mascotas->first()->propietario->persona;

            return [
                'nombre' => trim($persona->nombre.' '.$persona->apellido1.' '.$persona->apellido2),
                'mascotas' => $mascotas->map(fn ($mascota) => [
                    'id' => (string) $mascota->getKey(), 'nombre' => $mascota->nombre,
                    'especie' => $mascota->id_especie, 'impedimento' => ProponerSuscripcion::impedimento($mascota),
                    'ficha' => route('mascotas.show', $mascota),
                ])->values(),
            ];
        })->sortBy('nombre');
        $planes = $paquetesDisponibles->mapWithKeys(function (Paquete $paquete) {
            $detalle = $paquete->detallePaquetes->first();

            return [$paquete->getKey() => [
                'sesiones' => (int) $detalle->cantidad_incluida,
                'descuento' => $paquete->descuento_porcentaje,
                'tarifas' => PrecioPaqueteBanios::tarifas($detalle->servicio),
                'servicio' => $detalle->id_servicio,
            ]];
        });
        $renovacion = $puedeProponer && $request->filled('renovar')
            ? Suscripcion::whereNotNull('fecha_pago')->findOrFail($request->integer('renovar')) : null;

        $propuestaAnterior = $puedeProponer && $request->filled('replanificar')
            ? Suscripcion::where('arquitectura_imp01', true)->where('estado', 'PENDIENTE_PAGO')
                ->whereNull('fecha_pago')->findOrFail($request->integer('replanificar')) : null;
        $nuevoPaquete = $puedeProponer ? $paquetesDisponibles->get($request->integer('nuevo_paquete')) : null;
        $puedeConfigurarPlan = $imp01 && AccesoSuscripciones::configuraPaquetes($request->user(), 'write');

        return view('paquetes.suscripciones', compact(
            'suscripciones', 'paquetesDisponibles', 'paquetesFiltro', 'propietarios', 'planes', 'puedeProponer', 'admin',
            'renovacion', 'propuestaAnterior', 'nuevoPaquete', 'puedeConfigurarPlan'
        ));
    }

    public function consultarAgenda(Request $request, ProponerSuscripcion $propuestas): \Illuminate\Http\JsonResponse
    {
        return response()->json($propuestas->consultarAgenda($request->all()));
    }

    public function storeSuscripcion(Request $request, ProponerSuscripcion $propuestas): RedirectResponse
    {
        abort_unless(AccesoSuscripciones::recepcion($request->user()), 403);
        $propuestas->guardar($request->all());

        return redirect()->route('paquetes.suscripciones')->with('success', 'Propuesta registrada, pendiente de pago.');
    }

    /**
     * Cancela o finaliza una suscripción de cliente.
     */
    public function cancelarSuscripcion(Suscripcion $suscripcion): RedirectResponse
    {
        abort_unless(AccesoSuscripciones::configuraPaquetes(Auth::user(), 'write'), 403);
        abort_if($suscripcion->arquitectura_imp01, 403);

        $suscripcion->update(['estado' => 'CANCELADO']);

        return redirect()->route('paquetes.suscripciones')->with('success', 'Suscripción cancelada.');
    }
}
