<?php

namespace App\Modulos\GestionClinica\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Modulos\AdministracionSeguridad\Models\Usuario;
use App\Modulos\AgendaAtencion\Models\Atencion;
use App\Modulos\ClientesMascotas\Models\Paciente;
use App\Modulos\GestionClinica\Models\AtencionVeterinaria;
use App\Modulos\GestionClinica\Models\Diagnostico;
use App\Modulos\GestionClinica\Models\EstudioLaboratorio;
use App\Modulos\GestionClinica\Models\RegistroSignosVital;
use App\Modulos\GestionClinica\Models\Tratamiento;
use App\Modulos\ServiciosEspeciales\Models\Procedimiento;
use App\Modulos\ServiciosProfesionales\Models\Profesional;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

class HistorialClinicoWebController extends Controller
{
    /**
     * Muestra el buscador y directorio general de expedientes clínicos.
     */
    public function index(Request $request): View
    {
        /** @var Usuario $currentUser */
        $currentUser = Auth::user();

        // Control de acceso estricto RBAC
        if (! $currentUser->canAccessModule('historial_clinico')) {
            return view('historial.restringido', [
                'motivo' => 'Tu rol actual no tiene privilegios para visualizar expedientes médicos clínicos.',
            ]);
        }

        $query = Paciente::with([
            'raza.especie',
            'propietario.persona',
            'atenciones' => fn ($q) => $q->has('atencionVeterinaria')->latest('fecha_hora_inicio'),
        ])->orderBy('nombre');

        if ($search = $request->input('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('nombre', 'ilike', "%{$search}%")
                    ->orWhere('microchip', 'ilike', "%{$search}%")
                    ->orWhereHas('propietario.persona', function ($qp) use ($search) {
                        $qp->where('nombre', 'ilike', "%{$search}%")
                            ->orWhere('apellido1', 'ilike', "%{$search}%")
                            ->orWhere('documento', 'ilike', "%{$search}%");
                    })
                    ->orWhereHas('raza', function ($qr) use ($search) {
                        $qr->where('nombre', 'ilike', "%{$search}%");
                    });
            });
        }

        $pacientes = $query->paginate(10)->withQueryString();
        $totalPacientes = Paciente::count();
        $totalAtencionesClinicas = AtencionVeterinaria::count();
        $totalDiagnosticos = Diagnostico::count();
        $totalTratamientosActivos = Tratamiento::where('estado', 'ACTIVO')->count();

        return view('historial.index', [
            'pacientes' => $pacientes,
            'totalPacientes' => $totalPacientes,
            'totalAtencionesClinicas' => $totalAtencionesClinicas,
            'totalDiagnosticos' => $totalDiagnosticos,
            'totalTratamientosActivos' => $totalTratamientosActivos,
            'filters' => [
                'search' => $request->input('search'),
            ],
        ]);
    }

    /**
     * Muestra el expediente clínico completo y cronológico de una mascota.
     */
    public function show(int $id, Request $request): View
    {
        /** @var Usuario $currentUser */
        $currentUser = Auth::user();

        $paciente = Paciente::with([
            'raza.especie',
            'propietario.persona',
            'fichaMedica',
            'atenciones' => function ($q) {
                $q->has('atencionVeterinaria')
                    ->with([
                        'atencionVeterinaria.registrosSignosVitales',
                        'atencionVeterinaria.diagnosticos',
                        'atencionVeterinaria.tratamientos',
                        'atencionVeterinaria.procedimientos.estudioLaboratorio',
                        'atencionVeterinaria.procedimientos.cirugia',
                        'atencionVeterinaria.procedimientos.vacunacion',
                        'atencionVeterinaria.procedimientos.desparasitacion',
                        'atencionVeterinaria.internacion',
                        'atencionVeterinaria.recetas',
                        'participaciones.profesional.persona',
                    ])
                    ->orderBy('fecha_hora_inicio', 'desc');
            },
        ])->findOrFail($id);

        // Indicador visual claro de información médica restringida para roles sin acceso
        if (! $currentUser->canAccessModule('historial_clinico')) {
            return view('historial.restringido', [
                'paciente' => $paciente,
                'motivo' => 'Los registros clínicos, diagnósticos, tratamientos y notas médicas están restringidos exclusivamente al personal Veterinario y Super-Admin.',
            ]);
        }

        // Extracción de colecciones para las pestañas especializadas
        $atenciones = $paciente->atenciones;
        $diagnosticos = $atenciones->flatMap(fn ($a) => $a->atencionVeterinaria?->diagnosticos ?? collect());
        $tratamientos = $atenciones->flatMap(fn ($a) => $a->atencionVeterinaria?->tratamientos ?? collect());
        $procedimientos = $atenciones->flatMap(fn ($a) => $a->atencionVeterinaria?->procedimientos ?? collect());
        $estudios = $procedimientos->filter(fn ($p) => $p->estudioLaboratorio !== null);
        $cirugias = $procedimientos->filter(fn ($p) => $p->cirugia !== null);
        $vacunaciones = $procedimientos->filter(fn ($p) => $p->vacunacion !== null);
        $desparasitaciones = $procedimientos->filter(fn ($p) => $p->desparasitacion !== null);
        $recetas = $atenciones->flatMap(fn ($a) => $a->atencionVeterinaria?->recetas ?? collect());
        $internaciones = $atenciones->map(fn ($a) => $a->atencionVeterinaria?->internacion)->filter();

        // Solo el rol Veterinario (o Super-Admin) puede escribir
        $canWrite = $currentUser->canWriteClinical();

        return view('historial.show', [
            'paciente' => $paciente,
            'atenciones' => $atenciones,
            'diagnosticos' => $diagnosticos,
            'tratamientos' => $tratamientos,
            'estudios' => $estudios,
            'cirugias' => $cirugias,
            'vacunaciones' => $vacunaciones,
            'desparasitaciones' => $desparasitaciones,
            'recetas' => $recetas,
            'internaciones' => $internaciones,
            'canWrite' => $canWrite,
            'activeTab' => $request->input('tab', 'timeline'),
        ]);
    }

    /**
     * Registra una nueva entrada clínica completa para el paciente.
     */
    public function storeEntradaClinica(Request $request, int $id): RedirectResponse
    {
        /** @var Usuario $currentUser */
        $currentUser = Auth::user();

        // Solo Veterinario o Super-Admin pueden crear entradas clínicas
        if (! $currentUser->canWriteClinical()) {
            abort(403, 'Solo el personal médico veterinario tiene permiso para redactar notas clínicas.');
        }

        $paciente = Paciente::findOrFail($id);

        $validated = $request->validate([
            'motivo_consulta' => ['required', 'string', 'max:200'],
            'tipo' => ['required', 'string', 'in:CONSULTA,EMERGENCIA,CONTROL,CIRUGIA,INTERNACION'],
            'anamnesis' => ['required', 'string'],
            'sintomas' => ['nullable', 'string'],
            'examen_fisico' => ['nullable', 'string'],
            'conclusion' => ['nullable', 'string'],
            'fecha_reconsulta' => ['nullable', 'date'],
            'observaciones_clinicas' => ['nullable', 'string'],
            // Signos vitales
            'peso' => ['nullable', 'numeric', 'min:0'],
            'temperatura' => ['nullable', 'numeric', 'min:30', 'max:45'],
            'frecuencia_cardiaca' => ['nullable', 'integer', 'min:0'],
            'frecuencia_respiratoria' => ['nullable', 'integer', 'min:0'],
            // Diagnóstico inicial
            'diagnostico_nombre' => ['nullable', 'string', 'max:100'],
            'diagnostico_tipo' => ['nullable', 'string', 'in:PRESUNTIVO,DEFINITIVO'],
            'diagnostico_descripcion' => ['nullable', 'string'],
            // Tratamiento
            'tratamiento_descripcion' => ['nullable', 'string'],
            'tratamiento_indicaciones' => ['nullable', 'string'],
        ], [
            'motivo_consulta.required' => 'El motivo de consulta es obligatorio.',
            'anamnesis.required' => 'La anamnesis / antecedentes actuales son obligatorios.',
        ]);

        DB::transaction(function () use ($validated, $paciente, $currentUser) {
            // 1. Crear registro maestro de atención
            $atencion = Atencion::create([
                'id_paciente' => $paciente->id_paciente,
                'fecha_hora_inicio' => now(),
                'fecha_hora_fin' => now(),
                'estado' => 'COMPLETADA',
                'observaciones' => $validated['observaciones_clinicas'] ?? null,
                'recomendaciones' => $validated['conclusion'] ?? null,
            ]);

            // 2. Asociar el profesional médico logueado si existe
            $profesional = Profesional::where('id_persona', $currentUser->id_persona)->first();
            if ($profesional) {
                DB::table('participacion_atencions')->insert([
                    'id_atencion' => $atencion->id_atencion,
                    'id_profesional' => $profesional->id_persona,
                    'rol_atencion' => 'VETERINARIO',
                    'observaciones' => 'Médico tratante principal',
                ]);
            }

            // 3. Crear registro de atención veterinaria
            $atencionVet = AtencionVeterinaria::create([
                'id_atencion' => $atencion->id_atencion,
                'motivo_consulta' => $validated['motivo_consulta'],
                'tipo' => $validated['tipo'],
                'anamnesis' => $validated['anamnesis'],
                'sintomas' => $validated['sintomas'] ?? null,
                'examen_fisico' => $validated['examen_fisico'] ?? null,
                'conclusion' => $validated['conclusion'] ?? null,
                'fecha_reconsulta' => $validated['fecha_reconsulta'] ?? null,
                'observaciones_clinicas' => $validated['observaciones_clinicas'] ?? null,
            ]);

            \App\Modulos\AgendaAtencion\Services\SeguimientoClinico::sincronizar($atencionVet, $atencion);

            // 4. Registrar signos vitales si fueron ingresados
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

            // 5. Registrar diagnóstico si fue ingresado
            if (! empty($validated['diagnostico_nombre'])) {
                Diagnostico::create([
                    'id_atencion' => $atencion->id_atencion,
                    'nombre' => $validated['diagnostico_nombre'],
                    'tipo' => $validated['diagnostico_tipo'] ?? 'PRESUNTIVO',
                    'descripcion' => $validated['diagnostico_descripcion'] ?? null,
                ]);
            }

            // 6. Registrar tratamiento si fue ingresado
            if (! empty($validated['tratamiento_descripcion'])) {
                $tratamiento = Tratamiento::create([
                    'id_paciente' => $paciente->id_paciente,
                    'descripcion' => $validated['tratamiento_descripcion'],
                    'indicaciones' => $validated['tratamiento_indicaciones'] ?? null,
                    'fecha_inicio' => now()->toDateString(),
                    'estado' => 'ACTIVO',
                ]);

                DB::table('atencion_tratamiento')->insert([
                    'id_atencion' => $atencion->id_atencion,
                    'id_tratamiento' => $tratamiento->id_tratamiento,
                    'tipo_relacion' => 'INICIO',
                ]);
            }
        });

        return redirect()->route('historial.show', $paciente->id_paciente)
            ->with('success', 'Entrada clínica registrada exitosamente en el expediente.');
    }

    /**
     * Retorna entradas clínicas paginadas para el timeline con scroll infinito (Mejora 6.1).
     */
    private const SIGNOS = [
        'peso' => ['nullable', 'numeric', 'min:0'],
        'temperatura' => ['nullable', 'numeric', 'between:30,45'],
        'frecuencia_cardiaca' => ['nullable', 'integer', 'min:0'],
        'frecuencia_respiratoria' => ['nullable', 'integer', 'min:0'],
    ];

    private function entradaEditable(int $id, int $atencion): Atencion
    {
        abort_unless(Auth::user()->canWriteClinical(), 403);

        return Atencion::where('id_paciente', $id)->has('atencionVeterinaria')->findOrFail($atencion);
    }

    public function editEntrada(int $id, int $atencion): View
    {
        $entrada = $this->entradaEditable($id, $atencion);
        $vet = $entrada->atencionVeterinaria;
        $signos = $vet->registrosSignosVitales()->latest('fecha_hora')->latest('id_registro_signos')->first();

        return view('historial.editar-entrada', compact('entrada', 'vet', 'signos'));
    }

    public function updateEntrada(Request $request, int $id, int $atencion): RedirectResponse
    {
        $entrada = $this->entradaEditable($id, $atencion);
        $datos = $request->validate([
            'motivo_consulta' => ['required', 'string', 'max:200'],
            'anamnesis' => ['present', 'nullable', 'string'],
            'sintomas' => ['present', 'nullable', 'string'],
            'examen_fisico' => ['present', 'nullable', 'string'],
            'conclusion' => ['present', 'nullable', 'string'],
            'observaciones_clinicas' => ['present', 'nullable', 'string'],
            'fecha_reconsulta' => ['present', 'nullable', 'date_format:Y-m-d'],
        ] + self::SIGNOS);

        DB::transaction(function () use ($entrada, $datos) {
            $entrada = Atencion::whereKey($entrada->getKey())->lockForUpdate()->firstOrFail();
            $vet = $entrada->atencionVeterinaria;
            $vet->update(array_diff_key($datos, self::SIGNOS));
            $valores = array_intersect_key($datos, self::SIGNOS);
            $ultimo = $vet->registrosSignosVitales()->latest('fecha_hora')->latest('id_registro_signos')->first();
            if ($ultimo) {
                $ultimo->update($valores);
            } elseif (collect($valores)->contains(fn ($valor) => $valor !== null)) {
                $vet->registrosSignosVitales()->create($valores + ['fecha_hora' => now()]);
            }
            \App\Modulos\AgendaAtencion\Services\SeguimientoClinico::sincronizar($vet, $entrada);
            \App\Modulos\AdministracionSeguridad\Services\AuditService::log('EDITAR_ENTRADA_CLINICA', 'HISTORIAL_CLINICO', ['campos' => array_keys($datos)], $entrada);
        });

        return redirect()->route('historial.show', $id)->with('success', 'Entrada clínica actualizada.');
    }

    public function storeProcedimiento(Request $request, int $id, int $atencion): RedirectResponse
    {
        $entrada = $this->entradaEditable($id, $atencion);
        $datos = $request->validate([
            'descripcion' => ['required', 'string', 'max:255'],
            'fecha_hora' => ['required', 'date'],
            'observaciones' => ['nullable', 'string'],
        ]);
        Procedimiento::create($datos + ['id_atencion' => $entrada->getKey()]);

        return redirect()->route('historial.show', $id)->with('success', 'Procedimiento registrado en la entrada clínica.');
    }

    public function entradas(int $id, Request $request): JsonResponse
    {
        /** @var Usuario $currentUser */
        $currentUser = Auth::user();
        if (! $currentUser->canAccessModule('historial_clinico')) {
            abort(403, 'Acceso restringido.');
        }

        $paciente = Paciente::findOrFail($id);

        $atenciones = $paciente->atenciones()
            ->has('atencionVeterinaria')
            ->with([
                'atencionVeterinaria.registrosSignosVitales',
                'atencionVeterinaria.diagnosticos',
                'atencionVeterinaria.tratamientos',
                'atencionVeterinaria.procedimientos.estudioLaboratorio',
                'atencionVeterinaria.procedimientos.cirugia',
                'atencionVeterinaria.procedimientos.vacunacion',
                'atencionVeterinaria.procedimientos.desparasitacion',
                'atencionVeterinaria.internacion',
                'atencionVeterinaria.recetas',
                'participaciones.profesional.persona',
            ])
            ->orderBy('fecha_hora_inicio', 'desc')
            ->paginate(5);

        $html = view('historial._timeline_items', ['atenciones' => $atenciones])->render();

        return response()->json([
            'html' => $html,
            'has_more' => $atenciones->hasMorePages(),
            'current_page' => $atenciones->currentPage(),
            'total' => $atenciones->total(),
        ]);
    }

    /**
     * Sube y registra un estudio de laboratorio o imagen médica complementaria.
     */
    public function storeEstudio(Request $request, int $id): RedirectResponse
    {
        /** @var Usuario $currentUser */
        $currentUser = Auth::user();

        if (! $currentUser->canWriteClinical()) {
            abort(403, 'Solo el personal médico veterinario tiene permiso para adjuntar estudios clínicos.');
        }

        $paciente = Paciente::findOrFail($id);

        $validated = $request->validate([
            'tipo_estudio' => ['required', 'string', 'max:50'],
            'fecha_resultado' => ['nullable', 'date'],
            'resultado' => ['nullable', 'string', 'max:500'],
            'interpretacion' => ['nullable', 'string'],
            'id_atencion' => ['nullable', 'integer', Rule::exists('atencion_veterinarias', 'id_atencion')->where(fn ($query) => $query->whereIn('id_atencion', Atencion::where('id_paciente', $id)->select('id_atencion')))],
            'archivo' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png,webp', 'max:10240'],
        ], [
            'tipo_estudio.required' => 'El tipo de estudio es obligatorio.',
            'archivo.required' => 'Debes adjuntar un archivo (PDF o Imagen).',
            'archivo.mimes' => 'El formato del archivo debe ser PDF, JPG, PNG o WEBP.',
            'archivo.max' => 'El archivo no debe pesar más de 10 MB.',
        ]);

        $file = $request->file('archivo');
        $originalName = $file->getClientOriginalName();
        $path = $file->store("estudios/{$paciente->id_paciente}", 'local');
        if (! $path) {
            throw ValidationException::withMessages(['archivo' => 'No se pudo guardar el archivo. Intenta nuevamente o informa al administrador.']);
        }

        try {
            DB::transaction(function () use ($validated, $paciente, $path, $originalName) {
                // Buscar o crear la atención asociada
                $atencion = null;
                if (! empty($validated['id_atencion'])) {
                    $atencion = Atencion::where('id_paciente', $paciente->id_paciente)->find($validated['id_atencion']);
                }
                if (! $atencion) {
                    $atencion = $paciente->atenciones()->has('atencionVeterinaria')->latest('fecha_hora_inicio')->first();
                }

                if (! $atencion) {
                    $atencion = Atencion::create([
                        'id_paciente' => $paciente->id_paciente,
                        'fecha_hora_inicio' => now(),
                        'fecha_hora_fin' => now(),
                        'estado' => 'COMPLETADA',
                        'observaciones' => 'Registro de estudios complementarios de laboratorio e imágenes diagnósticas.',
                    ]);
                    AtencionVeterinaria::create([
                        'id_atencion' => $atencion->id_atencion,
                        'motivo_consulta' => 'Estudios Auxiliares / Laboratorio',
                        'tipo' => 'CONTROL',
                        'anamnesis' => 'Incorporación y archivo de exámenes complementarios de diagnóstico.',
                    ]);
                }

                $fechaResultado = ! empty($validated['fecha_resultado']) ? $validated['fecha_resultado'].' 12:00:00' : now();

                // Crear Procedimiento general
                $procedimiento = Procedimiento::create([
                    'id_atencion' => $atencion->id_atencion,
                    'fecha_hora' => $fechaResultado,
                    'descripcion' => 'Estudio de Laboratorio: '.$validated['tipo_estudio'],
                    'observaciones' => $validated['interpretacion'] ?? $validated['resultado'] ?? null,
                ]);

                // Crear EstudioLaboratorio vinculado al procedimiento
                EstudioLaboratorio::create([
                    'id_procedimiento' => $procedimiento->id_procedimiento,
                    'tipo_estudio' => $validated['tipo_estudio'],
                    'fecha_resultado' => $fechaResultado,
                    'resultado' => $validated['resultado'] ?? null,
                    'interpretacion' => $validated['interpretacion'] ?? null,
                    'archivo_adjunto' => $path,
                    'nombre_archivo_original' => $originalName,
                ]);
            });
        } catch (\Throwable $exception) {
            Storage::disk('local')->delete($path);
            throw $exception;
        }

        return redirect()->route('historial.show', ['id' => $paciente->id_paciente, 'tab' => 'estudios'])
            ->with('success', 'Estudio de laboratorio / imagen diagnóstica adjuntado exitosamente al expediente.');
    }

    /**
     * SEC-11 & OBS-05: Transmite de forma segura el archivo adjunto de un estudio clínico
     * verificando permisos de acceso al historial clínico y pertenencia al paciente.
     */
    public function verArchivoEstudio(int $id, int $idProcedimiento): Response
    {
        /** @var Usuario $currentUser */
        $currentUser = Auth::user();

        if (! $currentUser || ! $currentUser->canAccessModule('historial_clinico')) {
            abort(403, 'No tienes privilegios para visualizar archivos del expediente clínico.');
        }

        $paciente = Paciente::findOrFail($id);

        $estudio = EstudioLaboratorio::where('id_procedimiento', $idProcedimiento)
            ->whereHas('procedimiento.atencion', function ($q) use ($paciente) {
                $q->where('id_paciente', $paciente->id_paciente);
            })
            ->firstOrFail();

        if (! $estudio->archivo_adjunto) {
            abort(404, 'El estudio no posee ningún archivo adjunto.');
        }

        $disk = null;
        if (Storage::disk('local')->exists($estudio->archivo_adjunto)) {
            $disk = 'local';
        } elseif (Storage::disk('public')->exists($estudio->archivo_adjunto)) {
            $disk = 'public';
        }

        if (! $disk) {
            abort(404, 'El archivo adjunto no fue encontrado en el servidor de almacenamiento.');
        }

        $mimeType = Storage::disk($disk)->mimeType($estudio->archivo_adjunto) ?: 'application/octet-stream';
        $filename = $estudio->nombre_archivo_original ?: basename($estudio->archivo_adjunto);

        return Storage::disk($disk)->response($estudio->archivo_adjunto, $filename, [
            'Content-Type' => $mimeType,
            'Content-Disposition' => 'inline; filename="'.addslashes($filename).'"',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * Elimina un estudio adjunto verificando estrictamente la pertenencia al paciente (SEC-11).
     */
    public function destroyEstudio(int $id, int $idProcedimiento): RedirectResponse
    {
        /** @var Usuario $currentUser */
        $currentUser = Auth::user();

        if (! $currentUser->canWriteClinical()) {
            abort(403, 'No tienes privilegios para eliminar estudios médicos.');
        }

        $paciente = Paciente::findOrFail($id);
        $estudio = EstudioLaboratorio::where('id_procedimiento', $idProcedimiento)
            ->whereHas('procedimiento.atencion', function ($q) use ($paciente) {
                $q->where('id_paciente', $paciente->id_paciente);
            })
            ->firstOrFail();

        if ($estudio->archivo_adjunto) {
            if (Storage::disk('local')->exists($estudio->archivo_adjunto)) {
                Storage::disk('local')->delete($estudio->archivo_adjunto);
            } elseif (Storage::disk('public')->exists($estudio->archivo_adjunto)) {
                Storage::disk('public')->delete($estudio->archivo_adjunto);
            }
        }

        $estudio->delete();
        Procedimiento::where('id_procedimiento', $idProcedimiento)->delete();

        return redirect()->route('historial.show', ['id' => $paciente->id_paciente, 'tab' => 'estudios'])
            ->with('success', 'Estudio eliminado correctamente.');
    }
}
