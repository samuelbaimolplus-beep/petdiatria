<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Modulos\AdministracionSeguridad\Models\Usuario;
use App\Modulos\AdministracionSeguridad\Services\AuditService;
use App\Modulos\AgendaAtencion\Models\Cita;
use App\Modulos\AgendaAtencion\Models\DetalleCita;
use App\Modulos\ClientesMascotas\Models\Paciente;
use App\Modulos\ClientesMascotas\Models\Propietario;
use App\Modulos\ClientesMascotas\Models\Especie;
use App\Modulos\ClientesMascotas\Services\RegistrarMascota;
use App\Modulos\GestionClinica\Models\Receta;
use App\Modulos\ServiciosProfesionales\Models\Profesional;
use App\Modulos\ServiciosProfesionales\Models\Servicio;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class PortalWebController extends Controller
{
    /**
     * Tablero principal de autoservicio para propietarios de mascotas.
     */
    public function index(Request $request): View
    {
        /** @var Usuario $currentUser */
        $currentUser = Auth::user();

        $idPersona = $this->propietario($currentUser)->getKey();

        $pacientes = Paciente::with(['raza.especie'])
            ->where('id_propietario', $idPersona)
            ->where('estado', 'ACTIVO')
            ->orderBy('nombre')
            ->get();

        $pacienteIds = $pacientes->pluck('id_paciente')->toArray();

        // Citas agendadas o pendientes
        $citas = Cita::with(['paciente', 'profesional.persona', 'detalles.servicio'])
            ->whereIn('id_paciente', $pacienteIds)
            ->where('fecha_hora_inicio', '>=', now()->subDay())
            ->orderBy('fecha_hora_inicio', 'asc')
            ->get();

        // Recetas médicas recientes emitidas
        $recetas = Receta::whereHas('atencionVeterinaria.atencion', function ($q) use ($pacienteIds) {
            $q->whereIn('id_paciente', $pacienteIds);
        })
            ->with(['atencionVeterinaria.atencion.paciente', 'detalleRecetas.medicamento'])
            ->latest('fecha_hora')
            ->take(6)
            ->get();

        // Catálogo de servicios disponibles para reserva online
        $servicios = Servicio::where('estado', 'ACTIVO')->orWhereNull('estado')->orderBy('nombre')->get();

        return view('portal.index', [
            'currentUser' => $currentUser,
            'pacientes' => $pacientes,
            'citas' => $citas,
            'recetas' => $recetas,
            'servicios' => $servicios,
        ]);
    }

    /**
     * Ficha de salud y carnet digital de la mascota para el propietario.
     */
    public function mascota(int $id): View
    {
        /** @var Usuario $currentUser */
        $currentUser = Auth::user();

        $paciente = Paciente::with([
            'raza.especie',
            'propietario.persona',
            'atenciones' => function ($q) {
                $q->has('atencionVeterinaria')
                    ->with([
                        'atencionVeterinaria.registrosSignosVitales',
                        'atencionVeterinaria.procedimientos.vacunacion',
                        'atencionVeterinaria.procedimientos.desparasitacion',
                        'atencionVeterinaria.recetas.detalleRecetas.medicamento',
                    ])
                    ->latest('fecha_hora_inicio');
            },
        ])->findOrFail($id);

        abort_unless((int) $paciente->id_propietario === (int) $this->propietario($currentUser)->getKey(), 403);

        // Extraer historial preventivo
        $vacunas = collect();
        $desparasitaciones = collect();
        $recetas = collect();
        $pesos = collect();

        foreach ($paciente->atenciones as $atencion) {
            if ($vet = $atencion->atencionVeterinaria) {
                foreach ($vet->procedimientos as $proc) {
                    if ($proc->vacunacion) {
                        $vacunas->push([
                            'fecha' => $proc->fecha_hora,
                            'vacuna' => $proc->descripcion ?: 'Vacuna',
                            'proxima' => $proc->vacunacion->proxima_dosis,
                            'sitio' => $proc->vacunacion->sitio_aplicacion,
                        ]);
                    }
                    if ($proc->desparasitacion) {
                        $desparasitaciones->push([
                            'fecha' => $proc->fecha_hora,
                            'producto' => $proc->descripcion ?: 'Antiparasitario',
                            'tipo' => $proc->desparasitacion->tipo ?? 'Interno / Externo',
                            'proxima' => $proc->desparasitacion->proxima_dosis,
                        ]);
                    }
                }
                foreach ($vet->recetas as $rec) {
                    $recetas->push($rec);
                }
                foreach ($vet->registrosSignosVitales as $signo) {
                    if ($signo->peso) {
                        $pesos->push([
                            'fecha' => $signo->fecha_hora,
                            'peso' => $signo->peso,
                        ]);
                    }
                }
            }
        }

        return view('portal.mascota', [
            'paciente' => $paciente,
            'vacunas' => $vacunas,
            'desparasitaciones' => $desparasitaciones,
            'recetas' => $recetas,
            'pesos' => $pesos,
        ]);
    }

    /**
     * Permite al cliente solicitar una reserva de cita en línea.
     */
    public function solicitarCita(Request $request): RedirectResponse
    {
        /** @var Usuario $currentUser */
        $currentUser = Auth::user();

        $validated = $request->validate([
            'id_paciente' => ['required', 'exists:pacientes,id_paciente'],
            'id_servicio' => ['required', 'exists:servicios,id_servicio'],
            'fecha_hora_inicio' => ['required', 'date', 'after:now'],
            'motivo' => ['nullable', 'string', 'max:255'],
        ], [
            'id_paciente.required' => 'Debes seleccionar una de tus mascotas.',
            'id_servicio.required' => 'Debes seleccionar el servicio que requieres.',
            'fecha_hora_inicio.required' => 'Debes indicar la fecha y hora deseada.',
            'fecha_hora_inicio.after' => 'La fecha de la cita debe ser posterior al momento actual.',
        ]);

        $paciente = Paciente::findOrFail($validated['id_paciente']);

        abort_unless((int) $paciente->id_propietario === (int) $this->propietario($currentUser)->getKey(), 403);

        $inicio = Carbon::parse($validated['fecha_hora_inicio']);
        $servicio = Servicio::findOrFail($validated['id_servicio']);
        $duracion = app(\App\Modulos\AgendaAtencion\Services\DuracionCita::class)->calcular((int) $paciente->id_paciente, [(int) $servicio->id_servicio])[$servicio->id_servicio];
        $fin = $inicio->copy()->addMinutes($duracion);

        // Asignar al primer veterinario activo disponible por defecto
        $profesional = Profesional::first();

        app(\App\Modulos\AgendaAtencion\Services\AgendaCitas::class)->reservar($profesional?->id_persona, $inicio, $fin, null, function () use ($paciente, $profesional, $inicio, $fin, $servicio, $duracion) {
            $cita = Cita::create([
                'id_paciente' => $paciente->id_paciente,
                'id_profesional' => $profesional?->id_persona,
                'fecha_hora_inicio' => $inicio,
                'fecha_hora_fin' => $fin,
                'estado' => 'PENDIENTE',
                'origen' => 'ONLINE_PORTAL',
            ]);

            DetalleCita::create([
                'id_cita' => $cita->id_cita,
                'id_servicio' => $servicio->id_servicio,
                'costo_estimado' => $servicio->precio_base,
                'tiempo_estimado_minutos' => $duracion,
            ]);

            AuditService::log('SOLICITAR_CITA_PORTAL', 'CITAS', [
                'id_cita' => $cita->id_cita,
                'paciente' => $paciente->nombre,
                'servicio' => $servicio->nombre,
                'fecha_solicitada' => $inicio->toDateTimeString(),
            ], $cita);
        });

        return redirect()->route('portal.index')
            ->with('success', "¡Solicitud de cita para {$paciente->nombre} enviada exitosamente! Duración: {$duracion} minutos. El equipo de recepción revisará tu reserva.");
    }
    public function nuevaMascota(Request $request): View
    {
        $this->propietario($request->user());
        $especies = Especie::with('razas')->orderBy('nombre')->get();

        return view('portal.nueva-mascota', compact('especies'));
    }

    public function registrarMascota(Request $request, RegistrarMascota $registro): RedirectResponse
    {
        $propietario = $this->propietario($request->user());
        $datos = $request->validate([
            'nombre' => ['required', 'string', 'max:50'],
            'id_raza' => ['required', 'integer', 'exists:razas,id_raza'],
            'sexo' => ['required', 'in:MACHO,HEMBRA'],
            'fecha_nacimiento' => ['nullable', 'date', 'before_or_equal:today'],
        ]);
        $paciente = $registro->ejecutar($datos + ['id_propietario' => $propietario->getKey(), 'estado' => 'ACTIVO']);
        AuditService::log('REGISTRAR_MASCOTA_PORTAL', 'CLIENTES', [], $paciente);

        return redirect()->route('portal.mascota', $paciente)->with('success', 'Mascota registrada a tu nombre.');
    }

    private function propietario(Usuario $usuario): Propietario
    {
        abort_unless($usuario->esCliente(), 403, 'Usa una cuenta de cliente para acceder al portal.');
        $propietario = Propietario::find($usuario->id_persona);
        abort_unless($propietario, 403);

        return $propietario;
    }

}
