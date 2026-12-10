<?php

namespace App\Modulos\AdministracionSeguridad\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Mail\VerifyEmailMailable;
use App\Modulos\AdministracionSeguridad\Models\Permiso;
use App\Modulos\AdministracionSeguridad\Models\RegistroAcceso;
use App\Modulos\AdministracionSeguridad\Models\Rol;
use App\Modulos\AdministracionSeguridad\Models\Usuario;
use App\Modulos\AdministracionSeguridad\Services\AuditService;
use App\Modulos\AdministracionSeguridad\Services\PermisosSistema;
use App\Modulos\ClientesMascotas\Models\Persona;
use App\Modulos\GestionClinica\Models\ObservacionRegistro;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class UsuarioWebController extends Controller
{
    /**
     * Muestra el listado de usuarios con filtros y la matriz de permisos.
     */
    public function index(Request $request): View
    {
        /** @var Usuario $currentUser */
        $currentUser = Auth::user();

        // Verificamos permiso de acceso al módulo según la matriz del Paso 2 (Solo Super-Admin)
        if (! $currentUser->canAccessModule('usuarios')) {
            abort(403, 'Acceso restringido. Este módulo está reservado exclusivamente para Super-Admin.');
        }

        $query = Usuario::with(['persona', 'roles'])->orderBy('id_usuario', 'desc');

        // Filtro por término de búsqueda (nombre_usuario, nombre, apellido o documento)
        if ($search = $request->input('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('nombre_usuario', 'ilike', "%{$search}%")
                    ->orWhereHas('persona', function ($qp) use ($search) {
                        $qp->where('nombre', 'ilike', "%{$search}%")
                            ->orWhere('apellido1', 'ilike', "%{$search}%")
                            ->orWhere('apellido2', 'ilike', "%{$search}%")
                            ->orWhere('documento', 'ilike', "%{$search}%");
                    });
            });
        }

        // Filtro por Rol
        if ($rolId = $request->input('rol')) {
            $query->whereHas('roles', function ($q) use ($rolId) {
                $q->where('roles.id_rol', $rolId);
            });
        }

        // Filtro por Estado (ACTIVO / INACTIVO)
        if ($estado = $request->input('estado')) {
            $query->where('estado', $estado);
        }

        if (Usuario::tiposDisponibles() && in_array($request->input('tipo_cuenta'), [Usuario::INTERNO, Usuario::CLIENTE], true)) {
            $query->where('tipo_cuenta', $request->input('tipo_cuenta'));
        }
        $usuarios = $query->paginate(10)->withQueryString();
        $roles = Rol::orderBy('nombre')->get();
        $permisos = Permiso::orderBy('nombre')->get();
        $rolesConPermisos = Rol::with('permisos')->orderBy('id_rol')->get();

        return view('usuarios.index', [
            'usuarios' => $usuarios,
            'roles' => $roles,
            'permisos' => $permisos,
            'rolesConPermisos' => $rolesConPermisos,
            'activeTab' => $request->input('tab', 'usuarios'),
            'filters' => [
                'search' => $request->input('search'),
                'rol' => $request->input('rol'),
                'estado' => $request->input('estado'),
                'tipo_cuenta' => $request->input('tipo_cuenta'),
            ],
        ]);
    }

    /**
     * Registra un nuevo usuario y su persona vinculada.
     */
    public function store(Request $request): RedirectResponse
    {
        /** @var Usuario $currentUser */
        $currentUser = Auth::user();
        if (! $currentUser->canAccessModule('usuarios')) {
            abort(403, 'No autorizado.');
        }

        $validated = $request->validate([
            'documento' => ['required', 'string', 'max:20'],
            'nombre' => ['required', 'string', 'max:50'],
            'apellido1' => ['required', 'string', 'max:50'],
            'apellido2' => ['nullable', 'string', 'max:50'],
            'telefono' => ['nullable', 'string', 'max:20'],
            'email' => ['required', 'email', 'max:100'],
            'direccion' => ['nullable', 'string', 'max:200'],
            'nombre_usuario' => ['required', 'string', 'max:50', 'unique:usuarios,nombre_usuario'],
            'id_rol' => ['required', 'integer', 'exists:roles,id_rol'],
            'estado' => ['required', 'string', 'in:ACTIVO,INACTIVO'],
        ], [
            'email.required' => 'El correo electrónico es obligatorio para enviar el código OTP de activación.',
            'nombre_usuario.unique' => 'Este nombre de usuario ya está en uso.',
        ]);

        // SEC-01: Jerarquía de roles en creación de usuario
        $rolAsignar = Rol::findOrFail($validated['id_rol']);
        if ($rolAsignar->isSuperAdmin() && ! $currentUser->hasRole('SUPER_ADMIN')) {
            abort(403, 'Solo un Super Administrador puede crear usuarios con el rol Super Administrador.');
        }

        $existingPersona = Persona::where('documento', $validated['documento'])->first();
        if ($existingPersona && Usuario::where('id_persona', $existingPersona->id_persona)->exists()) {
            return back()->withErrors(['documento' => 'Ya existe un usuario con este documento de identidad.'])->withInput();
        }

        $activationOtp = sprintf('%06d', random_int(100000, 999999));
        $emailSent = false;

        DB::transaction(function () use ($validated, $existingPersona, $activationOtp, &$emailSent) {
            if ($existingPersona) {
                $existingPersona->update([
                    'nombre' => $validated['nombre'],
                    'apellido1' => $validated['apellido1'],
                    'apellido2' => $validated['apellido2'] ?? null,
                    'telefono' => $validated['telefono'] ?? null,
                    'email' => $validated['email'] ?? null,
                    'direccion' => $validated['direccion'] ?? null,
                ]);
                $persona = $existingPersona;
            } else {
                $persona = Persona::create([
                    'documento' => $validated['documento'],
                    'nombre' => $validated['nombre'],
                    'apellido1' => $validated['apellido1'],
                    'apellido2' => $validated['apellido2'] ?? null,
                    'telefono' => $validated['telefono'] ?? null,
                    'email' => $validated['email'] ?? null,
                    'direccion' => $validated['direccion'] ?? null,
                ]);
            }

            $usuario = Usuario::create([
                'id_persona' => $persona->id_persona,
                'nombre_usuario' => $validated['nombre_usuario'],
                // Clave temporal inaccesible hasta que el usuario configure su propia contraseña con el OTP
                'password_hash' => Hash::make(Str::random(40)),
                'estado' => $validated['estado'],
                // La cuenta permanece sin verificar hasta que el usuario ingrese el OTP y defina su contraseña.
                'email_verified_at' => null,
                'email_verification_token' => $activationOtp,
                'email_verification_expires_at' => now()->addHours(24),
            ]);

            $usuario->roles()->attach($validated['id_rol']);

            // Enviar correo con código OTP de activación de 6 dígitos (válido por 24h)
            if (! empty($validated['email'])) {
                try {
                    Mail::to($validated['email'])->send(new VerifyEmailMailable(
                        $activationOtp,
                        $usuario->nombre_usuario,
                        $persona->nombre.' '.$persona->apellido1,
                        24
                    ));
                    $emailSent = true;
                } catch (\Throwable $e) {
                    report($e);
                }
            }
        });

        return redirect()->route('usuarios.index')
            ->with('success', $emailSent
                ? "Usuario '{$validated['nombre_usuario']}' registrado exitosamente. Se envió el código OTP de activación al correo {$validated['email']} para que el usuario defina su contraseña."
                : "Usuario '{$validated['nombre_usuario']}' registrado. Código de activación generado: {$activationOtp} (válido por 24 horas)."
            );
    }

    /**
     * Actualiza los datos de un usuario existente.
     */
    public function update(Request $request, int $id): RedirectResponse
    {
        /** @var Usuario $currentUser */
        $currentUser = Auth::user();
        if (! $currentUser->canAccessModule('usuarios')) {
            abort(403, 'No autorizado.');
        }

        $usuario = Usuario::with('persona')->findOrFail($id);
        abort_if($usuario->esCliente(), 403, 'La cuenta de cliente administra su propia contraseña y no admite roles internos.');
        $persona = $usuario->persona;

        $validated = $request->validate([
            'documento' => ['required', 'string', 'max:20', Rule::unique('personas', 'documento')->ignore($persona->id_persona, 'id_persona')],
            'nombre' => ['required', 'string', 'max:50'],
            'apellido1' => ['required', 'string', 'max:50'],
            'apellido2' => ['nullable', 'string', 'max:50'],
            'telefono' => ['nullable', 'string', 'max:20'],
            'email' => ['required', 'email', 'max:100'],
            'direccion' => ['nullable', 'string', 'max:200'],
            'nombre_usuario' => ['required', 'string', 'max:50', Rule::unique('usuarios', 'nombre_usuario')->ignore($usuario->id_usuario, 'id_usuario')],
            'password' => ['nullable', 'string', 'confirmed', Password::defaults()],
            'id_rol' => ['required', 'integer', 'exists:roles,id_rol'],
            'estado' => ['required', 'string', 'in:ACTIVO,INACTIVO'],
        ], [
            'email.required' => 'El correo electrónico es obligatorio para vincular la cuenta y permitir la recuperación por OTP.',
            'documento.unique' => 'Ya existe una persona registrada con este documento.',
            'nombre_usuario.unique' => 'Este nombre de usuario ya está en uso.',
            'password.confirmed' => 'La confirmación de contraseña no coincide.',
        ]);

        // SEC-01: Jerarquía de roles en modificación de usuario
        $targetRol = Rol::findOrFail($validated['id_rol']);
        if ($targetRol->isSuperAdmin() && ! $currentUser->hasRole('SUPER_ADMIN')) {
            abort(403, 'Solo un Super Administrador puede asignar el rol Super Administrador.');
        }
        if ($usuario->hasRole('SUPER_ADMIN') && ! $currentUser->hasRole('SUPER_ADMIN')) {
            abort(403, 'Solo un Super Administrador puede modificar la cuenta de un Super Administrador.');
        }

        DB::transaction(function () use ($usuario, $persona, $validated) {
            $persona = Persona::whereKey($persona->getKey())->lockForUpdate()->firstOrFail();
            $emailCambia = $persona->email !== $validated['email'];
            if ($emailCambia && $persona->usuarios()->count() > 1) {
                throw \Illuminate\Validation\ValidationException::withMessages(['email' => 'El correo de contacto es compartido. Revisa la modificación de identidad con administración.']);
            }
            $persona->update([
                'documento' => $validated['documento'],
                'nombre' => $validated['nombre'],
                'apellido1' => $validated['apellido1'],
                'apellido2' => $validated['apellido2'] ?? null,
                'telefono' => $validated['telefono'] ?? null,
                'email' => $validated['email'] ?? null,
                'direccion' => $validated['direccion'] ?? null,
            ]);

            $userData = [
                'nombre_usuario' => $validated['nombre_usuario'],
                'estado' => $validated['estado'],
            ];

            if ($emailCambia && Usuario::tiposDisponibles()) {
                $userData['correo_seguridad'] = $validated['email'];
            }
            if (! empty($validated['password'])) {
                $userData['password_hash'] = Hash::make($validated['password']);
            }

            $usuario->update($userData);
            $usuario->roles()->sync(array_unique([$validated['id_rol'], ...$usuario->roles()->where('nombre', 'TRANSPORTE')->pluck('roles.id_rol')->all()]));

            AuditService::log('MODIFICAR_USUARIO', 'USUARIOS', [
                'usuario' => $usuario->nombre_usuario,
                'id_rol' => $validated['id_rol'],
                'estado' => $validated['estado'],
            ], $usuario);
        });

        return redirect()->route('usuarios.index')
            ->with('success', 'Usuario actualizado correctamente.');
    }

    /**
     * Elimina permanentemente a un usuario del sistema (Acción reservada exclusivamente para Super-Admin).
     */
    public function destroy(int $id): RedirectResponse
    {
        /** @var Usuario $currentUser */
        $currentUser = Auth::user();

        // 1. Autorización estricta: Solo Super-Admin puede eliminar usuarios físicamente
        if (! $currentUser->hasRole('SUPER_ADMIN')) {
            abort(403, 'Solo un Super Administrador tiene autorización para eliminar permanentemente cuentas de usuario.');
        }

        $usuario = Usuario::with(['persona', 'roles'])->findOrFail($id);

        // 2. Prevenir auto-eliminación de la cuenta en sesión activa
        if ($usuario->id_usuario === $currentUser->id_usuario) {
            return back()->with('error', 'No puedes eliminar tu propia cuenta mientras estás en sesión activa.');
        }

        // 3. Prevenir eliminar al único Super Administrador del sistema
        if ($usuario->hasRole('SUPER_ADMIN')) {
            $superAdminRol = Rol::where('nombre', 'SUPER_ADMIN')->first();
            $superAdminsTotales = Usuario::whereHas('roles', fn ($q) => $q->where('roles.id_rol', $superAdminRol?->id_rol))->count();
            if ($superAdminsTotales <= 1) {
                return back()->with('error', 'No se puede eliminar al único Super Administrador registrado en el sistema.');
            }
        }

        // 4. Integridad contable y financiera: No eliminar si tiene transacciones históricas
        $tieneVentas = $usuario->ventas()->exists();
        $tieneCierresCaja = $usuario->cierresCaja()->exists();
        $tieneMovimientosInv = $usuario->movimientoInventarios()->exists();
        $tieneDevoluciones = $usuario->devolucionesPago()->exists();
        $tieneEgresos = DB::table('egresos_caja')->where('id_usuario', $usuario->id_usuario)->exists();

        if ($tieneVentas || $tieneCierresCaja || $tieneMovimientosInv || $tieneDevoluciones || $tieneEgresos) {
            return back()->with('error', "No se puede eliminar permanentemente al usuario '{$usuario->nombre_usuario}' porque cuenta con registros contables o transaccionales históricos (ventas, cierres de caja o movimientos). Desactívelo (baja lógica) para revocar su acceso sin comprometer la trazabilidad fiscal.");
        }

        // 5. Proceso seguro de eliminación atómica
        DB::transaction(function () use ($usuario, $currentUser) {
            $nombreUsuario = $usuario->nombre_usuario;
            $idUsuario = $usuario->id_usuario;
            $persona = $usuario->persona;

            // Revocar y limpiar accesos y sesiones
            RegistroAcceso::where('id_usuario', $idUsuario)->delete();
            if (Schema::hasTable('sessions')) {
                DB::table('sessions')->where('user_id', $idUsuario)->delete();
            }

            // Desvincular de observaciones clínicas
            ObservacionRegistro::where('id_usuario', $idUsuario)->update(['id_usuario' => null]);

            // Preservar bitácora histórica desvinculando la clave foránea
            DB::table('auditoria_logs')->where('id_usuario', $idUsuario)->update(['id_usuario' => null]);

            // Desvincular roles
            $usuario->roles()->detach();

            // Eliminar registro del usuario
            $usuario->delete();

            // Si la persona vinculada no tiene otra cuenta, ni es propietario ni profesional, eliminarla
            if ($persona) {
                $otroUsuario = Usuario::where('id_persona', $persona->id_persona)->exists();
                $esPropietario = DB::table('propietarios')->where('id_persona', $persona->id_persona)->exists();
                $esProfesional = DB::table('profesionales')->where('id_persona', $persona->id_persona)->exists();
                if (! $otroUsuario && ! $esPropietario && ! $esProfesional) {
                    $persona->delete();
                }
            }

            AuditService::log(
                'ELIMINAR_USUARIO',
                'USUARIOS',
                [
                    'usuario_eliminado' => $nombreUsuario,
                    'id_usuario' => $idUsuario,
                    'eliminado_por' => $currentUser->nombre_usuario,
                ],
                null,
                $currentUser->id_usuario,
                'EXITO',
                "El Super Administrador eliminó permanentemente la cuenta de usuario {$nombreUsuario}"
            );
        });

        return redirect()->route('usuarios.index')
            ->with('success', "El usuario '{$usuario->nombre_usuario}' ha sido eliminado definitivamente del sistema.");
    }

    /**
     * Acción de baja lógica: alterna entre ACTIVO e INACTIVO sin eliminar el registro.
     */
    public function toggleEstado(int $id): RedirectResponse
    {
        /** @var Usuario $currentUser */
        $currentUser = Auth::user();
        if (! $currentUser->canAccessModule('usuarios')) {
            abort(403, 'No autorizado.');
        }

        $usuario = Usuario::findOrFail($id);
        if ($usuario->esCliente() && ! $usuario->hasVerifiedEmail()) {
            return back()->withErrors(['usuario' => 'La cuenta CLIENTE debe completar la activación mediante su enlace.']);
        }


        // Prevenir desactivarse a sí mismo
        if ($usuario->id_usuario === $currentUser->id_usuario) {
            return back()->with('error', 'No puedes desactivar tu propia cuenta activa.');
        }

        // Prevenir desactivar al último Super Admin
        if ($usuario->hasRole('SUPER_ADMIN')) {
            if (! $currentUser->hasRole('SUPER_ADMIN')) {
                abort(403, 'Solo un Super Administrador puede desactivar la cuenta de un Super Administrador.');
            }
            $superAdminRol = Rol::where('nombre', 'SUPER_ADMIN')->first();
            $superAdminsActivos = Usuario::where('estado', 'ACTIVO')
                ->whereHas('roles', fn ($q) => $q->where('roles.id_rol', $superAdminRol?->id_rol))
                ->count();
            if ($superAdminsActivos <= 1 && $usuario->estado === 'ACTIVO') {
                return back()->with('error', 'No se puede desactivar al único Super Administrador activo del sistema.');
            }
        }

        $nuevoEstado = $usuario->estado === 'ACTIVO' ? 'INACTIVO' : 'ACTIVO';
        $usuario->update(['estado' => $nuevoEstado]);

        // SEC-09: Si el usuario es desactivado, revocar de inmediato sus registros de sesión activos
        if ($nuevoEstado === 'INACTIVO') {
            RegistroAcceso::where('id_usuario', $usuario->id_usuario)
                ->where('estado', 'ACTIVA')
                ->update(['estado' => 'REVOCADA', 'fecha_hora_cierre' => now()]);
        }

        AuditService::log('CAMBIO_ESTADO_USUARIO', 'USUARIOS', [
            'usuario' => $usuario->nombre_usuario,
            'nuevo_estado' => $nuevoEstado,
        ], $usuario);

        $accion = $nuevoEstado === 'ACTIVO' ? 'activado' : 'desactivado (baja lógica)';

        return redirect()->route('usuarios.index')
            ->with('success', "Usuario {$usuario->nombre_usuario} {$accion} correctamente.");
    }

    /**
     * Actualiza la matriz de permisos por rol.
     */
    public function updatePermisos(Request $request): RedirectResponse
    {
        $currentUser = Auth::user();
        abort_unless($currentUser->hasRole('SUPER_ADMIN'), 403);
        $data = $request->validate([
            'roles_incluidos' => ['required', 'array', 'min:1'],
            'roles_incluidos.*' => ['required', 'integer', 'distinct', 'exists:roles,id_rol'],
            'permisos' => ['sometimes', 'array'], 'permisos.*' => ['array'],
            'permisos.*.*' => ['integer', 'exists:permisos,id_permiso'],
        ]);
        $seleccion = $data['permisos'] ?? [];
        foreach (array_keys($seleccion) as $rolId) {
            if (! in_array((string) $rolId, array_map('strval', $data['roles_incluidos']), true)) {
                throw ValidationException::withMessages(['permisos' => 'El rol no está incluido en la matriz enviada.']);
            }
        }
        DB::transaction(function () use ($data, $seleccion, $currentUser) {
            foreach (Rol::whereIn('id_rol', $data['roles_incluidos'])->lockForUpdate()->get() as $rol) {
                if ($rol->isSuperAdmin()) {
                    continue;
                }
                $antes = $rol->permisos()->pluck('permisos.id_permiso')->all();
                $despues = array_values(array_unique($seleccion[$rol->id_rol] ?? []));
                $rol->permisos()->sync($despues);
                $rol->update(['permisos_configurados' => true]);
                AuditService::log('ACTUALIZAR_MATRIZ_PERMISOS', 'USUARIOS', ['antes' => $antes, 'despues' => $despues], $rol, $currentUser->id_usuario);
            }
        });

        return redirect()->route('usuarios.index', ['tab' => 'roles'])->with('success', 'Permisos guardados. Los accesos retirados ya no están disponibles.');
    }

    /**
     * Registra un nuevo rol institucional en el sistema.
     */
    public function storeRol(Request $request): RedirectResponse
    {
        /** @var Usuario $currentUser */
        $currentUser = Auth::user();
        if (! $currentUser->canAccessModule('usuarios')) {
            abort(403, 'No autorizado.');
        }

        $request->merge(['nombre' => PermisosSistema::nombre((string) $request->input('nombre'))]);
        $validated = $request->validate([
            'nombre' => ['required', 'string', 'max:50', 'unique:roles,nombre'],
            'descripcion' => ['nullable', 'string', 'max:255'],
        ], [
            'nombre.required' => 'El nombre del rol es obligatorio.',
            'nombre.unique' => 'Ya existe un rol registrado con este nombre.',
        ]);

        $nombre = strtoupper(trim(str_replace(' ', '_', $validated['nombre'])));

        $rol = Rol::create([
            'nombre' => $nombre,
            'descripcion' => $validated['descripcion'] ?? null,
            'estado' => 'ACTIVO', 'permisos_configurados' => true,
        ]);

        AuditService::log(
            'CREAR_ROL',
            'USUARIOS',
            ['nombre' => $nombre, 'descripcion' => $validated['descripcion'] ?? null],
            (string) $rol->id_rol,
            $currentUser->id_usuario,
            'EXITO',
            "Nuevo grupo de rol creado: {$nombre}"
        );

        return redirect()->route('usuarios.index', ['tab' => 'roles'])
            ->with('success', "Rol '{$nombre}' creado exitosamente.");
    }

    /**
     * Actualiza los datos de un rol institucional existente.
     */
    public function updateRol(Request $request, int $id): RedirectResponse
    {
        /** @var Usuario $currentUser */
        $currentUser = Auth::user();
        if (! $currentUser->canAccessModule('usuarios')) {
            abort(403, 'No autorizado.');
        }

        $rol = Rol::findOrFail($id);

        $request->merge(['nombre' => PermisosSistema::nombre((string) $request->input('nombre'))]);
        $validated = $request->validate([
            'nombre' => ['required', 'string', 'max:50', Rule::unique('roles', 'nombre')->ignore($rol->id_rol, 'id_rol')],
            'descripcion' => ['nullable', 'string', 'max:255'],
        ], [
            'nombre.required' => 'El nombre del rol es obligatorio.',
            'nombre.unique' => 'Ya existe un rol con este nombre.',
        ]);

        $nombre = strtoupper(trim(str_replace(' ', '_', $validated['nombre'])));

        if (in_array($rol->nombre, ['SUPER_ADMIN', 'ADMIN', 'ADMINISTRADOR', 'VETERINARIO', 'RECEPCION', 'SPA', 'ESTETICO', 'TRANSPORTE'], true) && $nombre !== $rol->nombre) {
            throw ValidationException::withMessages(['nombre' => 'El identificador de un rol del sistema no puede cambiarse; puede editar su descripción.']);
        }
        $rol->update([
            'nombre' => $nombre,
            'descripcion' => $validated['descripcion'] ?? null,
        ]);

        AuditService::log(
            'MODIFICAR_ROL',
            'USUARIOS',
            ['id_rol' => $rol->id_rol, 'nuevo_nombre' => $nombre],
            (string) $rol->id_rol,
            $currentUser->id_usuario,
            'EXITO',
            "Grupo de rol #{$rol->id_rol} actualizado a: {$nombre}"
        );

        return redirect()->route('usuarios.index', ['tab' => 'roles'])
            ->with('success', "Rol '{$nombre}' actualizado correctamente.");
    }

    /**
     * Activa o desactiva un rol/grupo (baja lógica de grupo).
     */
    public function toggleRolEstado(int $id): RedirectResponse
    {
        /** @var Usuario $currentUser */
        $currentUser = Auth::user();
        if (! $currentUser->canAccessModule('usuarios')) {
            abort(403, 'No tienes privilegios para administrar grupos de roles.');
        }

        $rol = Rol::findOrFail($id);

        if ($rol->isSuperAdmin()) {
            return redirect()->route('usuarios.index', ['tab' => 'roles'])
                ->with('error', 'El grupo SUPER_ADMIN es vital para el sistema y no puede ser desactivado.');
        }

        $nuevoEstado = $rol->estado === 'ACTIVO' ? 'INACTIVO' : 'ACTIVO';
        $rol->update(['estado' => $nuevoEstado]);

        AuditService::log(
            'CAMBIO_ESTADO_ROL',
            'USUARIOS',
            ['id_rol' => $rol->id_rol, 'nombre' => $rol->nombre, 'nuevo_estado' => $nuevoEstado],
            (string) $rol->id_rol,
            $currentUser->id_usuario,
            'EXITO',
            "Estado del grupo {$rol->nombre} cambiado a {$nuevoEstado}"
        );

        return redirect()->route('usuarios.index', ['tab' => 'roles'])
            ->with('success', "Grupo {$rol->nombre} marcado como {$nuevoEstado}.");
    }

    /**
     * Muestra la bitácora y registro de accesos (sesiones) para el Super-Administrador.
     */
    public function accesos(Request $request): View
    {
        /** @var Usuario $currentUser */
        $currentUser = Auth::user();
        if (! $currentUser->canAccessModule('usuarios')) {
            abort(403, 'Acceso restringido. Este módulo está reservado exclusivamente para Super-Admin.');
        }

        $query = RegistroAcceso::with('usuario.persona')->orderBy('id_acceso', 'desc');

        if ($search = $request->input('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('nombre_usuario', 'ilike', "%{$search}%")
                    ->orWhere('rol', 'ilike', "%{$search}%")
                    ->orWhere('ip_address', 'ilike', "%{$search}%");
            });
        }

        if ($rol = $request->input('rol')) {
            $query->where('rol', $rol);
        }

        if ($fecha = $request->input('fecha')) {
            $query->whereDate('fecha_ingreso', $fecha);
        }

        if ($estado = $request->input('estado')) {
            $query->where('estado', $estado);
        }

        $accesos = $query->paginate(15)->withQueryString();
        $totalAccesos = RegistroAcceso::count();
        $sesionesActivas = RegistroAcceso::where('estado', 'ACTIVA')->count();
        $accesosHoy = RegistroAcceso::whereDate('fecha_ingreso', today())->count();

        return view('usuarios.accesos', [
            'accesos' => $accesos,
            'totalAccesos' => $totalAccesos,
            'sesionesActivas' => $sesionesActivas,
            'accesosHoy' => $accesosHoy,
            'filters' => [
                'search' => $request->input('search'),
                'rol' => $request->input('rol'),
                'fecha' => $request->input('fecha'),
                'estado' => $request->input('estado'),
            ],
        ]);
    }
}
