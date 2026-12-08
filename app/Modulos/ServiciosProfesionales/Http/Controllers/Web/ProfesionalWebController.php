<?php

namespace App\Modulos\ServiciosProfesionales\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Mail\VerifyEmailMailable;
use App\Modulos\AdministracionSeguridad\Models\Rol;
use App\Modulos\AdministracionSeguridad\Models\Usuario;
use App\Modulos\AdministracionSeguridad\Services\AuditService;
use App\Modulos\AgendaAtencion\Services\GestionAgenda;
use App\Modulos\ClientesMascotas\Models\Paciente;
use App\Modulos\ClientesMascotas\Models\Persona;
use App\Modulos\ServiciosEspeciales\Models\Paquete;
use App\Modulos\ServiciosProfesionales\Models\HorarioProfesional;
use App\Modulos\ServiciosProfesionales\Models\Profesional;
use App\Modulos\ServiciosProfesionales\Models\Servicio;
use App\Modulos\ServiciosProfesionales\Services\HabilitarServiciosEstetica;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ProfesionalWebController extends Controller
{
    public function compatibles(Request $request): JsonResponse
    {
        $contexto = $request->validate(['contexto' => ['required', Rule::in(['citas', 'atenciones', 'servicio_domicilio'])]])['contexto'];
        /** @var Usuario $usuario */
        $usuario = $request->user();
        abort_unless($usuario->canAccessModule($contexto), 403);
        $datos = $request->validate([
            'id_paciente' => ['required', 'integer', 'exists:pacientes,id_paciente'],
            'servicios' => ['nullable', 'array', 'max:30'],
            'servicios.*' => ['integer', 'distinct', 'exists:servicios,id_servicio'],
            'tipo' => ['nullable', Rule::in(['ESTETICA', 'VETERINARIA'])],
            'domicilio' => ['nullable', 'boolean'],
            'id_promocion' => ['nullable', 'integer', 'exists:paquetes,id_paquete'],
        ]);
        $paciente = Paciente::with('raza.especie')->findOrFail($datos['id_paciente']);
        $especie = $paciente->raza?->id_especie;
        $servicios = $datos['servicios'] ?? [];
        if (! empty($datos['id_promocion'])) {
            $promocion = Paquete::with('detallePaquetes')->findOrFail($datos['id_promocion']);
            $servicios = $promocion->detallePaquetes->pluck('id_servicio')->all();
            if ($promocion->id_especie_promocion && (int) $promocion->id_especie_promocion !== (int) $especie) {
                return response()->json(['profesionales' => [], 'mensaje' => 'La promoción no corresponde a la especie de esta mascota.'])
                    ->header('Cache-Control', 'private, no-store');
            }
        }
        $domicilio = $contexto === 'servicio_domicilio' || $request->boolean('domicilio');
        $tipo = $domicilio ? 'ESTETICA' : ($datos['tipo'] ?? null);
        $admiteEstetica = $paciente->raza?->especie?->admiteEstetica() ?? false;
        if (! $admiteEstetica && ($tipo === 'ESTETICA' || Servicio::whereIn('id_servicio', $servicios)->where('categoria', 'ESTETICA')->exists())) {
            return response()->json(['profesionales' => [], 'mensaje' => 'Los servicios de estética solo están disponibles para perros y gatos, de cualquier raza.'])
                ->header('Cache-Control', 'private, no-store');
        }
        $compatible = function ($query) use ($especie, $tipo, $domicilio, $admiteEstetica) {
            $query->where('servicios.estado', 'ACTIVO')
                ->where(fn ($q) => $q->whereNull('profesional_servicio.estado')->orWhere('profesional_servicio.estado', '!=', 'INACTIVO'))
                ->where(fn ($q) => $q->where('categoria', 'ESTETICA')
                    ->orWhereHas('tiemposEstimados', fn ($tiempo) => $tiempo->where('id_especie', $especie)->where('duracion_minutos', '>', 0)));
            if (! $admiteEstetica) {
                $query->where('categoria', '!=', 'ESTETICA');
            }
            if ($tipo) {
                $query->where('categoria', $tipo);
            }
            if ($domicilio) {
                $query->where('disponible_domicilio', true);
            }
        };
        $query = Profesional::with('persona')->where('estado', 'ACTIVO')->whereHas('servicios', $compatible);
        foreach ($servicios as $servicio) {
            $query->whereHas('servicios', function ($q) use ($servicio, $compatible) {
                $compatible($q);
                $q->where('servicios.id_servicio', $servicio);
            });
        }
        $profesionales = $query->orderBy('id_persona')->get()
            ->filter(fn ($profesional) => $profesional->atiendeEspecie($paciente->raza?->especie?->nombre ?? ''))
            ->values()->map(fn ($profesional) => [
                'id' => $profesional->getKey(),
                'nombre' => trim($profesional->persona->nombre.' '.$profesional->persona->apellido1),
                'especialidad' => $profesional->especialidad,
            ]);

        return response()->json([
            'profesionales' => $profesionales,
            'mensaje' => $profesionales->isEmpty() ? 'No hay profesionales habilitados para esta mascota y los servicios seleccionados. Revisa las asignaciones y las especies de los servicios.' : null,
        ])->header('Cache-Control', 'private, no-store');
    }

    /**
     * Listado general de profesionales con filtros y métricas.
     */
    public function index(Request $request): View
    {
        /** @var Usuario $currentUser */
        $currentUser = Auth::user();
        if (! $currentUser->canAccessModule('profesionales')) {
            abort(403, 'No tienes permisos para ver el personal profesional.');
        }

        $query = Profesional::with(['persona', 'usuario.roles', 'servicios', 'horarios', 'bloqueosAgenda']);

        // Búsqueda por nombre, apellido, CI o registro profesional
        if ($search = $request->input('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('registro_profesional', 'ilike', "%{$search}%")
                    ->orWhere('especialidad', 'ilike', "%{$search}%")
                    ->orWhereHas('persona', function ($qp) use ($search) {
                        $qp->where('nombre', 'ilike', "%{$search}%")
                            ->orWhere('apellido1', 'ilike', "%{$search}%")
                            ->orWhere('documento', 'ilike', "%{$search}%");
                    });
            });
        }

        // Filtro por especialidad
        if ($especialidad = $request->input('especialidad')) {
            $query->where('especialidad', $especialidad);
        }

        // Filtro por estado
        if ($estado = $request->input('estado')) {
            $query->where('estado', $estado);
        }

        $profesionales = $query->orderBy('id_persona', 'desc')->paginate(12)->withQueryString();

        // Métricas
        $totalCount = Profesional::count();
        $activosCount = Profesional::where('estado', 'ACTIVO')->count();
        $especialidades = Profesional::distinct()->pluck('especialidad')->filter()->values();
        $serviciosDisponibles = Servicio::where('estado', 'ACTIVO')->orderBy('nombre')->get();

        // Usuarios del sistema que aún no son profesionales (para vincular sin reescribir datos)
        $profesionalesPersonaIds = Profesional::pluck('id_persona')->toArray();
        $usuariosDisponibles = Usuario::with(['persona', 'roles'])
            ->whereNotIn('id_persona', $profesionalesPersonaIds)
            ->where('estado', 'ACTIVO')
            ->orderBy('nombre_usuario')
            ->get();

        $rolesDisponibles = Rol::orderBy('nombre')->get();

        $normalize = fn ($str) => strtoupper(str_replace(['á', 'é', 'í', 'ó', 'ú', 'Á', 'É', 'Í', 'Ó', 'Ú', '-', ' '], ['a', 'e', 'i', 'o', 'u', 'A', 'E', 'I', 'O', 'U', '_', '_'], $str));
        $userRoles = $currentUser->roles->pluck('nombre')->map($normalize)->all();
        $isReadOnly = ! $currentUser->canAccessModule('profesionales', 'write');

        return view('profesionales.index', [
            'profesionales' => $profesionales,
            'especialidades' => $especialidades,
            'serviciosDisponibles' => $serviciosDisponibles,
            'usuariosDisponibles' => $usuariosDisponibles,
            'rolesDisponibles' => $rolesDisponibles,
            'isReadOnly' => $isReadOnly,
            'metrics' => [
                'total' => $totalCount,
                'activos' => $activosCount,
                'especialidades_count' => $especialidades->count(),
            ],
            'filters' => [
                'search' => $search,
                'especialidad' => $especialidad,
                'estado' => $estado,
            ],
        ]);
    }

    /**
     * Registra un nuevo profesional con opción de vincular usuario existente o crear nuevo usuario en 1 solo paso.
     */
    public function store(Request $request): RedirectResponse
    {
        /** @var Usuario $currentUser */
        $currentUser = Auth::user();
        if (! $currentUser->canAccessModule('profesionales')) {
            abort(403);
        }

        $validated = $request->validate([
            'id_usuario_existente' => ['nullable', 'integer', 'exists:usuarios,id_usuario'],
            'documento' => ['required_without:id_usuario_existente', 'nullable', 'string', 'max:20'],
            'nombre' => ['required_without:id_usuario_existente', 'nullable', 'string', 'max:50'],
            'apellido1' => ['required_without:id_usuario_existente', 'nullable', 'string', 'max:50'],
            'apellido2' => ['nullable', 'string', 'max:50'],
            'telefono' => ['nullable', 'string', 'max:20'],
            'email' => ['required_without:id_usuario_existente', 'nullable', 'email', 'max:100'],
            'direccion' => ['nullable', 'string', 'max:200'],
            'especialidad' => ['required', 'string', 'max:100'],
            'registro_profesional' => ['required', 'string', 'max:50', 'unique:profesionales,registro_profesional'],
            'estado' => ['required', 'string', 'in:ACTIVO,INACTIVO'],
            'servicios' => ['nullable', 'array'],
            'servicios.*' => ['integer', 'exists:servicios,id_servicio'],

            // Datos para creación simultánea de cuenta de usuario
            'crear_usuario' => ['nullable'],
            'nombre_usuario' => ['required_if:crear_usuario,1,true,on', 'nullable', 'string', 'max:50', 'unique:usuarios,nombre_usuario'],
            'id_rol' => ['required_if:crear_usuario,1,true,on', 'nullable', 'integer', 'exists:roles,id_rol'],
        ], [
            'email.required_without' => 'El correo electrónico es obligatorio para el registro del profesional.',
            'nombre_usuario.required_if' => 'El nombre de usuario es requerido para habilitar el acceso al sistema.',
            'nombre_usuario.unique' => 'Este nombre de usuario ya está en uso.',
            'registro_profesional.unique' => 'Ya existe un profesional con este número de registro.',
        ]);

        $crearCuenta = $request->boolean('crear_usuario') || $request->input('crear_usuario') === '1' || $request->input('crear_usuario') === 'on';

        // SEC-01: Solo usuarios con permiso en el módulo de usuarios pueden crear cuentas y asignar roles
        if ($crearCuenta) {
            if (! $currentUser->canAccessModule('usuarios')) {
                abort(403, 'No tienes permisos para crear cuentas de usuario en el sistema.');
            }

            // SEC-01: Jerarquía de roles — solo un SUPER_ADMIN puede asignar SUPER_ADMIN
            $rolAsignar = Rol::findOrFail($validated['id_rol']);
            if ($rolAsignar->isSuperAdmin() && ! $currentUser->hasRole('SUPER_ADMIN')) {
                abort(403, 'Solo un Super Administrador puede asignar el rol Super Administrador.');
            }
        }

        $activationOtp = $crearCuenta ? sprintf('%06d', random_int(100000, 999999)) : null;

        $resultado = DB::transaction(function () use ($validated, $crearCuenta, $activationOtp) {
            $nuevoUsuario = null;
            $usuarioVinculado = null;

            if (! empty($validated['id_usuario_existente'])) {
                $usuarioVinculado = Usuario::with('persona')->findOrFail($validated['id_usuario_existente']);

                if (Profesional::where('id_persona', $usuarioVinculado->id_persona)->exists()) {
                    abort(422, 'El usuario seleccionado ya está registrado como profesional.');
                }

                $persona = $usuarioVinculado->persona;
                if (! $persona) {
                    $persona = Persona::create([
                        'nombre' => $usuarioVinculado->nombre_usuario,
                        'apellido1' => 'Profesional',
                        'documento' => 'CI-USR-'.$usuarioVinculado->id_usuario,
                        'email' => $validated['email'] ?? null,
                        'telefono' => $validated['telefono'] ?? null,
                    ]);
                    $usuarioVinculado->update(['id_persona' => $persona->id_persona]);
                } else {
                    // SEC-02: Proteger email de recuperación de usuarios existentes frente a modificación por roles no autorizados
                    if (! empty($validated['email']) && $persona->email !== $validated['email'] && ! $currentUser->canAccessModule('usuarios')) {
                        abort(403, 'No tienes permisos para modificar el correo de acceso de este usuario.');
                    }
                    if (! empty($validated['telefono']) || (! empty($validated['email']) && $currentUser->canAccessModule('usuarios')) || ! empty($validated['direccion'])) {
                        $persona->update(array_filter([
                            'telefono' => $validated['telefono'] ?? null,
                            'email' => $currentUser->canAccessModule('usuarios') ? ($validated['email'] ?? null) : $persona->email,
                            'direccion' => $validated['direccion'] ?? null,
                        ]));
                    }
                }
            } else {
                $persona = Persona::firstOrCreate(
                    ['documento' => $validated['documento']],
                    [
                        'nombre' => $validated['nombre'],
                        'apellido1' => $validated['apellido1'],
                        'apellido2' => $validated['apellido2'] ?? null,
                        'telefono' => $validated['telefono'] ?? null,
                        'email' => $validated['email'] ?? null,
                        'direccion' => $validated['direccion'] ?? null,
                    ]
                );

                if ($crearCuenta && $persona->email !== ($validated['email'] ?? null)) {
                    $persona->update(['email' => $validated['email']]);
                }

                if (Profesional::where('id_persona', $persona->id_persona)->exists()) {
                    abort(422, 'Ya existe un profesional registrado con este documento de identidad.');
                }

                if ($crearCuenta && ! empty($validated['nombre_usuario'])) {
                    $nuevoUsuario = Usuario::create([
                        'id_persona' => $persona->id_persona,
                        'nombre_usuario' => $validated['nombre_usuario'],
                        'password_hash' => Hash::make(Str::random(40)),
                        'estado' => 'ACTIVO',
                        'email_verified_at' => null,
                        'email_verification_token' => $activationOtp,
                        'email_verification_expires_at' => now()->addHours(24),
                    ]);

                    if (! empty($validated['id_rol'])) {
                        $nuevoUsuario->roles()->sync([$validated['id_rol']]);
                    }
                }
            }

            $profesional = Profesional::create([
                'id_persona' => $persona->id_persona,
                'especialidad' => $validated['especialidad'],
                'registro_profesional' => $validated['registro_profesional'],
                'estado' => $validated['estado'],
            ]);

            app(HabilitarServiciosEstetica::class)->sincronizar($profesional, $validated['servicios'] ?? []);
            app(HabilitarServiciosEstetica::class)->sincronizar($profesional);

            // Horarios semanales por defecto (Lunes a Viernes de 8:00 a 16:00)
            $dias = [1, 2, 3, 4, 5];
            foreach ($dias as $diaNum) {
                HorarioProfesional::create([
                    'id_profesional' => $profesional->id_persona,
                    'dia_semana' => $diaNum,
                    'hora_inicio' => '08:00:00',
                    'hora_fin' => '16:00:00',
                    'estado' => 'ACTIVO',
                ]);
            }

            AuditService::log('REGISTRAR_PROFESIONAL', 'PROFESIONALES', [
                'id_persona' => $profesional->id_persona,
                'especialidad' => $profesional->especialidad,
                'registro' => $profesional->registro_profesional,
                'usuario_creado' => $nuevoUsuario?->nombre_usuario,
                'usuario_vinculado' => $usuarioVinculado?->nombre_usuario,
            ], $profesional);

            return [
                'profesional' => $profesional,
                'usuario' => $nuevoUsuario ?? $usuarioVinculado,
                'fue_creado' => (bool) $nuevoUsuario,
                'email' => $nuevoUsuario ? $persona->email : null,
                'activation_otp' => $nuevoUsuario ? $activationOtp : null,
                'nombre_persona' => $nuevoUsuario ? trim($persona->nombre.' '.$persona->apellido1) : null,
            ];
        });

        $msg = 'Profesional registrado exitosamente.';
        if ($resultado['fue_creado']) {
            try {
                Mail::to($resultado['email'])->send(new VerifyEmailMailable(
                    $resultado['activation_otp'],
                    $resultado['usuario']->nombre_usuario,
                    $resultado['nombre_persona'],
                    24
                ));
                $msg = "Profesional y cuenta '{$resultado['usuario']->nombre_usuario}' creados. Se envió el código OTP a {$resultado['email']}; debe ingresarlo para activar el acceso.";
            } catch (\Throwable $e) {
                report($e);
                $msg = "Profesional y cuenta '{$resultado['usuario']->nombre_usuario}' creados, pero no se pudo enviar el código OTP. Revisa el correo de la cuenta y la configuración de correo antes de permitir el acceso.";
            }
        } elseif ($resultado['usuario']) {
            $msg = "¡Profesional registrado y vinculado a la cuenta existente '{$resultado['usuario']->nombre_usuario}'!";
        }

        return redirect()->route('profesionales.show', $resultado['profesional']->id_persona)
            ->with('success', $msg);
    }

    /**
     * Muestra la ficha detallada del profesional con horarios, servicios y bloqueos.
     */
    public function show(int $id): View
    {
        /** @var Usuario $currentUser */
        $currentUser = Auth::user();
        if (! $currentUser->canAccessModule('profesionales')) {
            abort(403);
        }

        $profesional = Profesional::with([
            'persona',
            'usuario.roles',
            'servicios',
            'horarios' => fn ($q) => $q->orderBy('id_horario'),
            'bloqueosAgenda' => fn ($q) => $q->orderBy('fecha_hora_inicio', 'desc'),
        ])->findOrFail($id);

        $todosServicios = Servicio::where('estado', 'ACTIVO')->orWhereIn('id_servicio', $profesional->servicios->pluck('id_servicio'))->orderBy('nombre')->get();
        $rolesDisponibles = Rol::orderBy('nombre')->get();

        $normalize = fn ($str) => strtoupper(str_replace(['á', 'é', 'í', 'ó', 'ú', 'Á', 'É', 'Í', 'Ó', 'Ú', '-', ' '], ['a', 'e', 'i', 'o', 'u', 'A', 'E', 'I', 'O', 'U', '_', '_'], $str));
        $userRoles = $currentUser->roles->pluck('nombre')->map($normalize)->all();
        $isReadOnly = ! $currentUser->canAccessModule('profesionales', 'write');

        return view('profesionales.show', [
            'currentUser' => $currentUser,
            'profesional' => $profesional,
            'todosServicios' => $todosServicios,
            'rolesDisponibles' => $rolesDisponibles,
            'isReadOnly' => $isReadOnly,
        ]);
    }

    /**
     * Crea y vincula una cuenta de usuario para un profesional que aún no la tenga.
     */
    public function storeUsuario(Request $request, int $id): RedirectResponse
    {
        /** @var Usuario $currentUser */
        $currentUser = Auth::user();
        // SEC-01: Exigir obligatoriamente acceso al módulo de usuarios para crear cuentas
        if (! $currentUser->canAccessModule('usuarios')) {
            abort(403, 'No tienes permisos para crear cuentas de usuario en el sistema.');
        }

        $profesional = Profesional::with('persona')->findOrFail($id);

        $email = $profesional->persona?->email;
        if (! $email || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return back()->withErrors([
                'usuario' => 'Registra un correo electrónico válido para este profesional antes de crear su cuenta; el acceso se activará con un código OTP enviado a ese correo.',
            ]);
        }

        if (Usuario::where('id_persona', $profesional->id_persona)->exists()) {
            return back()->withErrors(['usuario' => 'Este profesional ya cuenta con una cuenta de usuario en el sistema.']);
        }

        $validated = $request->validate([
            'nombre_usuario' => ['required', 'string', 'max:50', 'unique:usuarios,nombre_usuario'],
            'id_rol' => ['required', 'integer', 'exists:roles,id_rol'],
        ], [
            'nombre_usuario.required' => 'El nombre de usuario es obligatorio.',
            'nombre_usuario.unique' => 'Este nombre de usuario ya está en uso.',
            'id_rol.required' => 'Debes asignar un rol al usuario.',
        ]);

        // SEC-01: Jerarquía de roles en creación individual de usuario profesional
        $rolAsignar = Rol::findOrFail($validated['id_rol']);
        if ($rolAsignar->isSuperAdmin() && ! $currentUser->hasRole('SUPER_ADMIN')) {
            abort(403, 'Solo un Super Administrador puede asignar el rol Super Administrador.');
        }

        $activationOtp = sprintf('%06d', random_int(100000, 999999));

        $usuario = Usuario::create([
            'id_persona' => $profesional->id_persona,
            'nombre_usuario' => $validated['nombre_usuario'],
            'password_hash' => Hash::make(Str::random(40)),
            'estado' => 'ACTIVO',
            'email_verified_at' => null,
            'email_verification_token' => $activationOtp,
            'email_verification_expires_at' => now()->addHours(24),
        ]);

        $usuario->roles()->sync([$validated['id_rol']]);

        AuditService::log('CREAR_USUARIO_PROFESIONAL', 'PROFESIONALES', [
            'id_persona' => $profesional->id_persona,
            'profesional' => $profesional->persona->nombre.' '.$profesional->persona->apellido1,
            'nombre_usuario' => $usuario->nombre_usuario,
        ], $usuario);

        try {
            Mail::to($email)->send(new VerifyEmailMailable(
                $activationOtp,
                $usuario->nombre_usuario,
                trim($profesional->persona->nombre.' '.$profesional->persona->apellido1),
                24
            ));

            return back()->with('success', "Cuenta '{$usuario->nombre_usuario}' creada. Se envió el código OTP a {$email}; debe ingresarlo para activar el acceso.");
        } catch (\Throwable $e) {
            report($e);

            return back()->with('error', "Cuenta '{$usuario->nombre_usuario}' creada, pero no se pudo enviar el código OTP. Revisa la configuración de correo; el usuario no podrá ingresar hasta verificarlo.");
        }
    }

    /**
     * Actualiza datos personales y profesionales.
     */
    public function update(Request $request, int $id): RedirectResponse
    {
        /** @var Usuario $currentUser */
        $currentUser = Auth::user();
        if (! $currentUser->canAccessModule('profesionales')) {
            abort(403);
        }

        $profesional = Profesional::with('persona')->findOrFail($id);

        $validated = $request->validate([
            'nombre' => ['required', 'string', 'max:50'],
            'apellido1' => ['required', 'string', 'max:50'],
            'apellido2' => ['nullable', 'string', 'max:50'],
            'telefono' => ['nullable', 'string', 'max:20'],
            'email' => ['required', 'email', 'max:100'],
            'direccion' => ['nullable', 'string', 'max:200'],
            'especialidad' => ['required', 'string', 'max:100'],
            'registro_profesional' => ['required', 'string', 'max:50', Rule::unique('profesionales', 'registro_profesional')->ignore($profesional->id_persona, 'id_persona')],
            'estado' => ['required', 'string', 'in:ACTIVO,INACTIVO'],
        ], [
            'email.required' => 'El correo electrónico es obligatorio para vincular al profesional con su cuenta y permitir recuperación de acceso.',
        ]);

        DB::transaction(function () use ($profesional, $validated) {
            $profesional->persona->update([
                'nombre' => $validated['nombre'],
                'apellido1' => $validated['apellido1'],
                'apellido2' => $validated['apellido2'] ?? null,
                'telefono' => $validated['telefono'] ?? null,
                'email' => $validated['email'] ?? null,
                'direccion' => $validated['direccion'] ?? null,
            ]);

            $profesional->update([
                'especialidad' => $validated['especialidad'],
                'registro_profesional' => $validated['registro_profesional'],
                'estado' => $validated['estado'],
            ]);
        });

        return back()->with('success', 'Ficha del profesional actualizada correctamente.');
    }

    /**
     * Sincroniza los servicios que el profesional está habilitado para realizar.
     */
    public function updateServicios(Request $request, int $id): RedirectResponse
    {
        /** @var Usuario $currentUser */
        $currentUser = Auth::user();
        if (! $currentUser->canAccessModule('profesionales', 'write')) {
            abort(403);
        }

        $profesional = Profesional::findOrFail($id);
        // Los formularios HTML no envían el campo cuando no hay casillas marcadas.
        $validated = $request->validate([
            'servicios' => ['sometimes', 'array', 'list'],
            'servicios.*' => ['required', 'integer', Rule::exists('servicios', 'id_servicio')],
        ], [
            'servicios.array' => 'Los servicios seleccionados deben formar una lista.',
            'servicios.list' => 'Los servicios seleccionados deben formar una lista.',
            'servicios.*.required' => 'Cada servicio seleccionado debe ser válido.',
            'servicios.*.integer' => 'Cada servicio seleccionado debe ser válido.',
            'servicios.*.exists' => 'Uno o más servicios seleccionados no existen. Las asignaciones anteriores se conservan.',
        ]);

        DB::transaction(function () use ($profesional, $validated) {
            Profesional::whereKey($profesional->id_persona)->lockForUpdate()->firstOrFail();
            $antes = $profesional->servicios()->pluck('servicios.id_servicio')->all();
            app(HabilitarServiciosEstetica::class)->sincronizar($profesional, $validated['servicios'] ?? []);
            AuditService::log('ASIGNAR_SERVICIOS', 'PROFESIONALES', ['antes' => $antes, 'despues' => $validated['servicios'] ?? []], $profesional);
        });

        return back()->with('success', 'Servicios habilitados actualizados.');
    }

    /**
     * Actualiza o agrega un turno en el horario semanal de trabajo.
     */
    public function storeHorario(Request $request, int $id): RedirectResponse
    {
        abort_unless(Auth::user()->canAccessModule('profesionales', 'write'), 403);
        app(GestionAgenda::class)->horario($request->only(['dia_semana', 'hora_inicio', 'hora_fin', 'estado']) + ['id_profesional' => $id]);

        return back()->with('success', 'Horario guardado.');
    }

    public function updateHorario(Request $request, int $id): RedirectResponse
    {
        abort_unless(Auth::user()->canAccessModule('profesionales', 'write'), 403);
        $horario = HorarioProfesional::findOrFail($id);
        app(GestionAgenda::class)->horario(array_merge($horario->only(['id_profesional', 'dia_semana', 'hora_inicio', 'hora_fin', 'estado']), $request->only(['dia_semana', 'hora_inicio', 'hora_fin', 'estado'])), $horario);

        return back()->with('success', 'Horario actualizado.');
    }

    /**
     * Elimina un turno del horario semanal.
     */
    public function deleteHorario(int $id): RedirectResponse
    {
        abort_unless(Auth::user()->canAccessModule('profesionales', 'write'), 403);
        $horario = HorarioProfesional::findOrFail($id);
        app(GestionAgenda::class)->horario($horario->toArray(), $horario, true);

        return back()->with('success', 'Turno eliminado.');
    }

    /**
     * Baja lógica del profesional (Activar / Desactivar).
     */
    public function toggleEstado(int $id): RedirectResponse
    {
        /** @var Usuario $currentUser */
        $currentUser = Auth::user();
        if (! $currentUser->canAccessModule('profesionales')) {
            abort(403);
        }

        $profesional = Profesional::findOrFail($id);
        $nuevo = $profesional->estado === 'ACTIVO' ? 'INACTIVO' : 'ACTIVO';
        $profesional->update(['estado' => $nuevo]);

        $accion = $nuevo === 'ACTIVO' ? 'activado' : 'desactivado (baja lógica)';

        return back()->with('success', "Profesional {$accion} correctamente.");
    }
}
