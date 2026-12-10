<?php

namespace App\Modulos\AgendaAtencion\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Modulos\AdministracionSeguridad\Models\Usuario;
use App\Modulos\AgendaAtencion\Models\Recordatorio;
use App\Modulos\AgendaAtencion\Services\NotificacionInternaRecordatorio;
use App\Modulos\ClientesMascotas\Models\Paciente;
use App\Modulos\ServiciosProfesionales\Models\Profesional;
use App\Modulos\ServiciosProfesionales\Models\Servicio;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class RecordatorioWebController extends Controller
{
    /**
     * Listado general de recordatorios con KPIs y filtros por tipo y estado.
     */
    public function index(Request $request): View
    {
        /** @var Usuario $currentUser */
        $currentUser = Auth::user();
        if (! $currentUser->canAccessModule('recordatorios')) {
            abort(403, 'No tienes permisos para acceder al módulo de recordatorios.');
        }

        $query = Recordatorio::with([
            'paciente.propietario.persona',
            'servicio',
            'profesional.persona',
            'cita.profesional.persona',
        ])->orderBy('fecha_hora_programada', 'asc');

        if ($request->boolean('asignados')) {
            $query->where('id_profesional', $currentUser->id_persona);
        }
        if ($request->integer('recordatorio')) {
            $query->whereKey($request->integer('recordatorio'));
        }
        if ($search = $request->input('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('mensaje', 'ilike', "%{$search}%")
                    ->orWhereHas('paciente', function ($qp) use ($search) {
                        $qp->where('nombre', 'ilike', "%{$search}%")
                            ->orWhereHas('propietario.persona', function ($qpp) use ($search) {
                                $qpp->where('nombre', 'ilike', "%{$search}%")
                                    ->orWhere('apellido1', 'ilike', "%{$search}%")
                                    ->orWhere('telefono', 'ilike', "%{$search}%");
                            });
                    })
                    ->orWhereHas('profesional.persona', function ($qprof) use ($search) {
                        $qprof->where('nombre', 'ilike', "%{$search}%")
                            ->orWhere('apellido1', 'ilike', "%{$search}%");
                    });
            });
        }

        if ($tipo = $request->input('tipo')) {
            $query->where('tipo', $tipo);
        }

        if ($estado = $request->input('estado')) {
            $query->where('estado', $estado);
        } else {
            // Por defecto mostrar pendientes primero si no se especifica
            if (! $request->has('search')) {
                $query->whereIn('estado', ['PENDIENTE', 'PROGRAMADO', 'CORREO_INTERNO']);
            }
        }

        if ($fecha = $request->input('fecha')) {
            $query->whereDate('fecha_hora_programada', $fecha);
        }

        $recordatorios = $query->paginate(15)->withQueryString();

        // KPIs
        $hoy = Carbon::today();
        $pendientesHoy = Recordatorio::whereIn('estado', ['PENDIENTE', 'PROGRAMADO', 'CORREO_INTERNO'])
            ->whereDate('fecha_hora_programada', $hoy)
            ->count();

        $proximosSieteDias = Recordatorio::whereIn('estado', ['PENDIENTE', 'PROGRAMADO', 'CORREO_INTERNO'])
            ->whereBetween('fecha_hora_programada', [$hoy, Carbon::today()->addDays(7)])
            ->count();

        $enviadosMes = Recordatorio::where('estado', 'CONFIRMADO_MANUAL')
            ->whereMonth('fecha_hora_envio', Carbon::now()->month)
            ->whereYear('fecha_hora_envio', Carbon::now()->year)
            ->count();

        $totalPendientes = Recordatorio::whereIn('estado', ['PENDIENTE', 'PROGRAMADO', 'CORREO_INTERNO'])->count();

        return view('recordatorios.index', compact(
            'recordatorios',
            'pendientesHoy',
            'proximosSieteDias',
            'enviadosMes',
            'totalPendientes'
        ));
    }

    /**
     * Formulario para programar un nuevo recordatorio preventivo.
     */
    public function create(Request $request): View
    {
        /** @var Usuario $currentUser */
        $currentUser = Auth::user();
        if (! $currentUser->canAccessModule('recordatorios')) {
            abort(403, 'No tienes permisos para programar recordatorios.');
        }

        $pacientes = Paciente::with(['propietario.persona', 'raza', 'especieSinRaza'])
            ->whereIn('estado', ['ACTIVO', 'VIVO'])
            ->orderBy('nombre')
            ->get();

        $servicios = Servicio::where('estado', 'ACTIVO')->orderBy('nombre')->get();
        $profesionales = Profesional::with('persona')->where('estado', 'ACTIVO')->get();
        $pacientePreseleccionado = $request->filled('id_paciente') ? (int) $request->input('id_paciente') : null;

        return view('recordatorios.create', compact('pacientes', 'servicios', 'profesionales', 'pacientePreseleccionado'));
    }

    /**
     * Guarda el recordatorio programado.
     */
    public function store(Request $request): RedirectResponse
    {
        /** @var Usuario $currentUser */
        $currentUser = Auth::user();
        if (! $currentUser->canAccessModule('recordatorios')) {
            abort(403, 'No tienes permisos para programar recordatorios.');
        }

        $validated = $request->validate([
            'id_paciente' => ['required', 'integer', 'exists:pacientes,id_paciente'],
            'id_profesional' => ['nullable', 'integer', 'exists:profesionales,id_persona'],
            'tipo' => ['required', 'string', 'in:VACUNA,DESPARASITACION,CONTROL,CITA,OTRO'],
            'id_servicio' => ['nullable', 'integer', 'exists:servicios,id_servicio'],
            'fecha_programada' => ['required', 'date'],
            'hora_programada' => ['nullable', 'date_format:H:i'],
            'medio_envio' => ['required', 'string', 'in:WHATSAPP,SMS,EMAIL'],
            'mensaje' => ['nullable', 'string', 'max:500'],
        ]);

        $hora = $validated['hora_programada'] ?? '09:00';
        $fechaHora = Carbon::parse("{$validated['fecha_programada']} {$hora}");

        // Si no hay mensaje, generar una nota clínica preventiva
        $paciente = Paciente::with('propietario.persona')->find($validated['id_paciente']);
        $mensaje = $validated['mensaje'] ?? null;
        if (empty($mensaje)) {
            $nombreMascota = $paciente->nombre;
            $tipoTexto = strtolower($validated['tipo']);
            $mensaje = "Alerta clínica: Seguimiento preventivo ({$tipoTexto}) programado para {$nombreMascota}. Coordinar preparación y atención oportuna.";
        }

        Recordatorio::create([
            'id_paciente' => $validated['id_paciente'],
            'id_profesional' => $validated['id_profesional'] ?? null,
            'tipo' => $validated['tipo'],
            'id_servicio' => $validated['id_servicio'] ?? null,
            'fecha_hora_programada' => $fechaHora,
            'medio_envio' => $validated['medio_envio'],
            'mensaje' => $mensaje,
            'estado' => 'PENDIENTE',
        ]);

        return redirect()->route('recordatorios.index')->with('success', 'Recordatorio programado con éxito para el equipo veterinario.');
    }

    /**
     * Envía un aviso interno al profesional o correo configurado de la clínica.
     */
    public function marcarEnviado(Recordatorio $recordatorio): RedirectResponse
    {
        /** @var Usuario $currentUser */
        $currentUser = Auth::user();
        if (! $currentUser->canAccessModule('recordatorios')) {
            abort(403, 'No tienes permisos para actualizar recordatorios.');
        }

        if (! in_array($recordatorio->estado, ['PENDIENTE', 'PROGRAMADO'], true)) {
            return back()->withErrors(['recordatorio' => 'Este recordatorio ya fue procesado o cancelado.']);
        }

        if (! app(NotificacionInternaRecordatorio::class)->enviar($recordatorio)) {
            return back()->withErrors(['recordatorio' => 'No se pudo enviar el correo interno. El recordatorio sigue pendiente para reintentar.']);
        }

        return redirect()->route('recordatorios.index')->with('success', 'Correo interno enviado al profesional o a la clínica. No confirma contacto con el tutor.');
    }

    public function edit(Recordatorio $recordatorio): View
    {
        abort_unless(Auth::user()->canAccessModule('recordatorios', 'write'), 403);
        abort_unless(in_array($recordatorio->estado, ['PENDIENTE', 'PROGRAMADO'], true), 409);

        $pacientes = Paciente::with(['propietario.persona', 'raza', 'especieSinRaza'])
            ->whereIn('estado', ['ACTIVO', 'VIVO'])->orWhere('id_paciente', $recordatorio->id_paciente)->orderBy('nombre')->get();

        return view('recordatorios.edit', compact('recordatorio', 'pacientes'));
    }

    public function update(Request $request, Recordatorio $recordatorio): RedirectResponse
    {
        abort_unless(Auth::user()->canAccessModule('recordatorios', 'write'), 403);
        $datos = $request->validate([
            'id_paciente' => ['sometimes', 'required', 'integer', 'exists:pacientes,id_paciente'],
            'tipo' => ['sometimes', 'required', 'in:VACUNA,DESPARASITACION,CONTROL,CITA,OTRO'],
            'fecha_hora_programada' => ['required', 'date_format:Y-m-d\TH:i'],
            'medio_envio' => ['required', 'in:EMAIL,WHATSAPP,SMS'],
            'mensaje' => ['required', 'string', 'max:500'],
        ]);
        $datos['fecha_hora_programada'] = Carbon::parse($datos['fecha_hora_programada']);
        if ($recordatorio->id_atencion_origen || $recordatorio->id_cita) {
            unset($datos['id_paciente'], $datos['tipo']);
        }
        abort_unless(Recordatorio::whereKey($recordatorio->getKey())
            ->whereIn('estado', ['PENDIENTE', 'PROGRAMADO'])->update($datos), 409);

        return redirect()->route('recordatorios.index')->with('success', 'Recordatorio actualizado.');
    }

    public function confirmarManual(Recordatorio $recordatorio): RedirectResponse
    {
        if (! Auth::user()?->canAccessModule('recordatorios')) {
            abort(403);
        }
        if (! in_array($recordatorio->estado, ['PENDIENTE', 'PROGRAMADO', 'CORREO_INTERNO'], true)) {
            return back()->withErrors(['recordatorio' => 'Este recordatorio ya fue confirmado o cancelado.']);
        }
        $recordatorio->update(['estado' => 'CONFIRMADO_MANUAL', 'fecha_hora_envio' => now()]);

        return redirect()->route('recordatorios.index')->with('success', 'Contacto manual confirmado.');
    }

    /**
     * Cancela o descarta un recordatorio.
     */
    public function cancelar(Recordatorio $recordatorio): RedirectResponse
    {
        /** @var Usuario $currentUser */
        $currentUser = Auth::user();
        if (! $currentUser->canAccessModule('recordatorios')) {
            abort(403, 'No tienes permisos para cancelar recordatorios.');
        }

        $recordatorio->update([
            'estado' => 'CANCELADO',
        ]);

        return redirect()->route('recordatorios.index')->with('success', 'Recordatorio cancelado.');
    }
}
