<?php

namespace App\Modulos\ClientesMascotas\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Modulos\AdministracionSeguridad\Models\Usuario;
use App\Modulos\AdministracionSeguridad\Services\ActivarCuentaCliente;
use App\Modulos\ClientesMascotas\Models\Especie;
use App\Modulos\ClientesMascotas\Models\Paciente;
use App\Modulos\ClientesMascotas\Models\Persona;
use App\Modulos\ClientesMascotas\Models\Propietario;
use App\Modulos\ClientesMascotas\Models\Raza;
use App\Modulos\ClientesMascotas\Services\DocumentoPersona;
use App\Modulos\ClientesMascotas\Services\RegistrarCuentaCliente;
use App\Modulos\ClientesMascotas\Services\RegistrarPropietario;
use App\Modulos\ClientesMascotas\Services\RegistrarMascota;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ClienteWebController extends Controller
{
    /**
     * Muestra el listado de propietarios con buscador y métricas.
     */
    public function index(Request $request): View
    {
        /** @var Usuario $currentUser */
        $currentUser = Auth::user();
        if (! $currentUser->canAccessModule('clientes')) {
            abort(403, 'Acceso denegado a este módulo.');
        }

        $query = Propietario::with(['persona', 'pacientes.raza.especie'])
            ->orderBy('id_persona', 'desc');

        // Buscador por nombre, documento (CI), teléfono de la persona o nombre de la mascota
        if ($search = $request->input('search')) {
            $query->where(function ($q) use ($search) {
                $q->whereHas('persona', function ($qp) use ($search) {
                    $qp->where('nombre', 'ilike', "%{$search}%")
                        ->orWhere('apellido1', 'ilike', "%{$search}%")
                        ->orWhere('apellido2', 'ilike', "%{$search}%")
                        ->orWhere('documento', 'ilike', "%{$search}%")
                        ->orWhere('telefono', 'ilike', "%{$search}%");
                })->orWhereHas('pacientes', function ($qpac) use ($search) {
                    $qpac->where('nombre', 'ilike', "%{$search}%");
                });
            });
        }

        // Filtro por posesión de mascotas
        if ($filtroMascotas = $request->input('con_mascotas')) {
            if ($filtroMascotas === 'si') {
                $query->has('pacientes');
            } elseif ($filtroMascotas === 'no') {
                $query->doesntHave('pacientes');
            }
        }

        $propietarios = $query->paginate(10)->withQueryString();
        $totalPropietarios = Propietario::count();
        $totalMascotas = Paciente::count();
        $mascotasActivas = Paciente::where('estado', 'ACTIVO')->count();
        $totalEspecies = Especie::count();

        $especies = Especie::with('razas')->orderBy('nombre')->get();
        $canWrite = $currentUser->hasRole(['SUPER_ADMIN', 'ADMIN', 'RECEPCION']);

        return view('clientes.index', [
            'datosIdentidad' => $this->datosSeleccionAnterior($request),
            'propietarios' => $propietarios,
            'totalPropietarios' => $totalPropietarios,
            'totalMascotas' => $totalMascotas,
            'mascotasActivas' => $mascotasActivas,
            'totalEspecies' => $totalEspecies,
            'especies' => $especies,
            'canWrite' => $canWrite,
            'filters' => [
                'search' => $request->input('search'),
                'con_mascotas' => $request->input('con_mascotas'),
            ],
        ]);
    }

    /**
     * Registra un nuevo propietario.
     */
    public function store(Request $request, RegistrarCuentaCliente $registro, ActivarCuentaCliente $activacion): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor->hasRole(['SUPER_ADMIN', 'ADMIN', 'RECEPCION']) && $actor->canAccessModule('clientes', 'write'), 403);

        $origen = $request->validate([
            'seleccion' => ['nullable', 'string', 'max:2000'],
            'documento' => ['required', 'string', 'max:20'],
        ]);
        $seleccion = isset($origen['seleccion']) ? $registro->seleccion($actor, $origen['seleccion']) : null;
        $crearCuenta = $seleccion !== null || $request->boolean('crear_cuenta');
        abort_if($crearCuenta && ! Usuario::tiposDisponibles(), 403);

        if (! $seleccion) {
            $existente = Persona::where('documento', $origen['documento'])->first();
            if ($existente) {
                $mensaje = DocumentoPersona::DUPLICADO;
                if ($existente->usuarios()->internas()->exists()) {
                    $mensaje = RegistrarCuentaCliente::REQUIERE_ADMIN;
                }
                if ($actor->isAdministrator() && Usuario::tiposDisponibles()
                    && $existente->usuarios()->where('tipo_cuenta', Usuario::CLIENTE)->exists()) {
                    $mensaje = RegistrarCuentaCliente::DUPLICADA;
                }
                throw ValidationException::withMessages(['documento' => $mensaje]);
            }
        }

        $documentoUnico = Rule::unique('personas', 'documento');
        if ($seleccion) {
            $documentoUnico->ignore($seleccion['persona'], 'id_persona');
        }
        $validado = $request->validate([
            'documento' => ['required', 'string', 'max:20', $documentoUnico],
            'nombre' => ['required', 'string', 'max:50'],
            'apellido1' => ['required', 'string', 'max:50'],
            'apellido2' => ['nullable', 'string', 'max:50'],
            'telefono' => $seleccion ? ['nullable', 'string', 'max:20', 'regex:/\A[+0-9(). -]+\z/'] : ['nullable', 'string', 'max:20'],
            'email' => [$crearCuenta ? 'required' : 'nullable', 'email', 'max:100'],
            'direccion' => ['nullable', 'string', 'max:200'],
            'nombre_usuario' => $crearCuenta ? ['required', 'string', 'max:50', 'alpha_dash:ascii', 'unique:usuarios,nombre_usuario'] : ['exclude'],
            'confirmar_cambios' => ['nullable', 'boolean'],
        ], ['documento.unique' => DocumentoPersona::DUPLICADO]);

        if (! $crearCuenta) {
            $propietario = app(RegistrarPropietario::class)->ejecutar(array_intersect_key($validado, array_flip(RegistrarCuentaCliente::CAMPOS)));

            return redirect()->route('clientes.show', $propietario)->with('success', 'Cliente registrado. Ahora puedes asociar sus mascotas.');
        }

        $cliente = $registro->ejecutar($actor, $validado, $seleccion);
        $enviado = $activacion->enviar($cliente);

        return redirect()->route('clientes.show', $cliente->id_persona)->with(
            $enviado ? 'success' : 'warning',
            $enviado ? 'Cuenta CLIENTE pendiente de activación. Se envió el enlace al correo del cliente.'
                : 'Cuenta CLIENTE pendiente de activación. El envío del enlace no está disponible para este destinatario.',
        );
    }

    public function buscarPersona(Request $request, RegistrarCuentaCliente $registro): JsonResponse
    {
        abort_unless($registro->puedeReutilizar($request->user()), 403);
        $datos = $request->validate(['documento' => ['required', 'string', 'max:20']]);

        return response()->json($registro->buscar($request->user(), $datos['documento']))->header('Cache-Control', 'private, no-store');
    }

    private function datosSeleccionAnterior(Request $request): array
    {
        $registro = app(RegistrarCuentaCliente::class);
        if (! $request->old('seleccion') || ! $registro->puedeReutilizar($request->user())) {
            return [];
        }
        try {
            $seleccion = $registro->seleccion($request->user(), $request->old('seleccion'));

            return Persona::find($seleccion['persona'])?->only(RegistrarCuentaCliente::CAMPOS) ?? [];
        } catch (ValidationException) {
            return [];
        }
    }

    /**
     * Muestra la ficha de un propietario con sus mascotas asociadas.
     */
    public function show(int $id): View
    {
        /** @var Usuario $currentUser */
        $currentUser = Auth::user();
        if (! $currentUser->canAccessModule('clientes')) {
            abort(403, 'Acceso denegado.');
        }

        $propietario = Propietario::with([
            'persona',
            'pacientes.raza.especie',
            'pacientes.citas' => fn ($q) => $q->latest('fecha_hora_inicio')->limit(3),
            'cuenta',
        ])->findOrFail($id);

        $especies = Especie::with('razas')->orderBy('nombre')->get();
        $canWrite = $currentUser->hasRole(['SUPER_ADMIN', 'ADMIN', 'RECEPCION']);

        return view('clientes.show', [
            'propietario' => $propietario,
            'especies' => $especies,
            'canWrite' => $canWrite,
        ]);
    }

    /**
     * Actualiza los datos personales del propietario.
     */
    public function update(Request $request, int $id): RedirectResponse|JsonResponse
    {
        /** @var Usuario $currentUser */
        $currentUser = Auth::user();
        if (! $currentUser->hasRole(['SUPER_ADMIN', 'ADMIN', 'RECEPCION'])) {
            abort(403, 'No tienes permisos de edición.');
        }

        $propietario = Propietario::with('persona')->findOrFail($id);
        $persona = $propietario->persona;

        $validated = $request->validate([
            'documento' => ['required', 'string', 'max:20', Rule::unique('personas', 'documento')->ignore($persona->id_persona, 'id_persona')],
            'nombre' => ['required', 'string', 'max:50'],
            'apellido1' => ['required', 'string', 'max:50'],
            'apellido2' => ['nullable', 'string', 'max:50'],
            'telefono' => ['nullable', 'string', 'max:20'],
            'email' => ['nullable', 'email', 'max:100'],
            'direccion' => ['nullable', 'string', 'max:200'],
        ], ['documento.unique' => DocumentoPersona::DUPLICADO]);

        // SEC-02: Si la persona está vinculada a un usuario, no permitir modificar su correo desde clientes
        if ($persona->usuarios()->exists()) {
            unset($validated['email']);
        }

        DocumentoPersona::guardar(fn () => $persona->update($validated));

        if ($request->expectsJson()) {
            return response()->json(['message' => 'Datos del propietario actualizados correctamente.', 'id' => $propietario->getKey()]);
        }

        return back()->with('success', 'Datos del propietario actualizados correctamente.');
    }

    /**
     * Registra una nueva mascota para el propietario.
     */
    public function createMascotaProvisional(): View
    {
        abort_unless(Auth::user()->hasRole(['SUPER_ADMIN', 'ADMIN', 'RECEPCION']), 403);

        return view('clientes.mascota-provisional', [
            'razas' => Raza::with('especie')->orderBy('nombre')->get(),
            'pendientes' => Paciente::whereNull('id_propietario')->orderBy('nombre')->paginate(12),
        ]);
    }

    public function storeMascota(Request $request, ?int $id = null): RedirectResponse
    {
        /** @var Usuario $currentUser */
        $currentUser = Auth::user();
        if (! $currentUser->hasRole(['SUPER_ADMIN', 'ADMIN', 'RECEPCION'])) {
            abort(403, 'No tienes permisos para registrar mascotas.');
        }

        $propietario = $id === null ? null : Propietario::findOrFail($id);

        $validated = $request->validate([
            'nombre' => ['required', 'string', 'max:50'],
            'id_raza' => ['required', 'integer', 'exists:razas,id_raza'],
            'sexo' => ['required', 'string', 'in:MACHO,HEMBRA'],
            'fecha_nacimiento' => ['nullable', 'date'],
            'tamanio' => ['nullable', 'string', 'in:PEQUEÑO,MEDIANO,GRANDE,GIGANTE'],
            'condicion_reproductiva' => ['nullable', 'string', 'in:INTACTO,CASTRADO'],
            'color' => ['nullable', 'string', 'max:50'],
            'microchip' => ['nullable', 'string', 'max:50'],
            'fecha_implantacion' => ['nullable', 'date'],
            'tipo_pelaje' => ['nullable', 'string', 'max:50'],
            'caract_particulares' => ['nullable', 'string'],
            'comportamiento_normal' => ['nullable', 'string'],
            'recomendaciones' => ['nullable', 'string'],
            'autorizacion_redes' => ['nullable', 'boolean'],
            'estado' => ['required', 'string', 'in:ACTIVO,INACTIVO,FALLECIDO'],
            'foto' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ]);

        $validated['id_propietario'] = $propietario?->id_persona;
        $validated['autorizacion_redes'] = $request->boolean('autorizacion_redes');

        if ($request->hasFile('foto')) {
            $validated['foto'] = $request->file('foto')->store('mascotas', 'public');
        }
        $paciente = app(RegistrarMascota::class)->ejecutar($validated);

        if ($id === null) {
            return redirect()->route('mascotas.show', $paciente)->with('success', 'Mascota registrada con propietario pendiente.');
        }

        return back()->with('success', "Mascota '{$validated['nombre']}' agregada correctamente.");
    }

    /**
     * Muestra la ficha detallada de una mascota.
     */
    public function showMascota(int $id): View
    {
        /** @var Usuario $currentUser */
        $currentUser = Auth::user();
        if (! $currentUser->canAccessModule('clientes')) {
            abort(403, 'Acceso denegado.');
        }

        $paciente = Paciente::with([
            'raza.especie',
            'especieSinRaza',
            'datosReserva.raza',
            'propietario.persona',
            'citas.detalles.servicio',
            'citas.profesional.persona',
            'atenciones.atencionVeterinaria',
            'atenciones.atencionEstetica',
            'atenciones.cita.servicioDomicilio',
            'atenciones.atencionServicios.servicio',
            'atenciones.profesionales.persona',
            'recordatorios',
            'fichaMedica',
        ])->findOrFail($id);

        $especies = Especie::with('razas')->orderBy('nombre')->get();
        $propietarios = Propietario::with('persona')->get();
        $canWrite = $currentUser->hasRole(['SUPER_ADMIN', 'ADMIN', 'RECEPCION']);
        $canAccessClinico = $currentUser->canAccessModule('historial_clinico');

        return view('clientes.mascota', [
            'paciente' => $paciente,
            'especies' => $especies,
            'propietarios' => $propietarios,
            'canWrite' => $canWrite,
            'canAccessClinico' => $canAccessClinico,
        ]);
    }

    /**
     * Actualiza los datos de una mascota.
     */
    public function updateMascota(Request $request, int $id): RedirectResponse
    {
        /** @var Usuario $currentUser */
        $currentUser = Auth::user();
        if (! $currentUser->hasRole(['SUPER_ADMIN', 'ADMIN', 'RECEPCION'])) {
            abort(403, 'No tienes permisos de edición.');
        }

        $paciente = Paciente::findOrFail($id);

        $permiteRazaDesconocida = $paciente->pendiente_validacion || $paciente->id_raza === null;
        $validated = $request->validate([
            'nombre' => ['required', 'string', 'max:50'],
            'id_propietario' => ['nullable', 'integer', 'exists:propietarios,id_persona'],
            'id_especie' => [$permiteRazaDesconocida ? 'required' : 'nullable', 'integer', 'exists:especies,id_especie'],
            'id_raza' => [$permiteRazaDesconocida ? 'nullable' : 'required', 'integer', 'exists:razas,id_raza'],
            'sexo' => [$paciente->pendiente_validacion || $paciente->sexo === null ? 'nullable' : 'required', 'string', 'in:MACHO,HEMBRA'],
            'validar_ficha' => ['sometimes', 'boolean'],
            'peso_declarado_kg' => ['sometimes', 'nullable', 'numeric', 'decimal:0,3', 'between:0.001,9999.999'],
            'fecha_nacimiento' => ['nullable', 'date'],
            'tamanio' => ['nullable', 'string', 'in:PEQUEÑO,MEDIANO,GRANDE,GIGANTE'],
            'condicion_reproductiva' => ['nullable', 'string', 'in:INTACTO,CASTRADO'],
            'color' => ['nullable', 'string', 'max:50'],
            'microchip' => ['nullable', 'string', 'max:50', Rule::unique('pacientes', 'microchip')->ignore($paciente->getKey(), 'id_paciente')],
            'fecha_implantacion' => ['nullable', 'date'],
            'tipo_pelaje' => ['nullable', 'string', 'max:50'],
            'caract_particulares' => ['nullable', 'string'],
            'comportamiento_normal' => ['nullable', 'string'],
            'recomendaciones' => ['nullable', 'string'],
            'autorizacion_redes' => ['nullable', 'boolean'],
            'estado' => ['required', 'string', 'in:ACTIVO,INACTIVO,FALLECIDO'],
            'foto' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ]);

        $especie = $validated['id_especie'] ?? null;
        $raza = isset($validated['id_raza']) ? Raza::findOrFail($validated['id_raza']) : null;
        if ($raza && $especie !== null && $raza->id_especie !== (int) $especie) {
            throw ValidationException::withMessages(['id_raza' => 'Selecciona una raza de la especie elegida.']);
        }

        $validada = $paciente->pendiente_validacion && $request->boolean('validar_ficha');
        $correccion = array_intersect_key($validated, ['peso_declarado_kg' => true]);
        unset($validated['id_especie'], $validated['validar_ficha'], $validated['peso_declarado_kg']);
        $paciente->id_especie_sin_raza = $raza ? null : $especie;
        if ($validada) {
            $paciente->pendiente_validacion = false;
        }
        if ($paciente->getOriginal('pendiente_validacion')) {
            unset($validated['id_propietario']);
        }

        $validated['autorizacion_redes'] = $request->boolean('autorizacion_redes');

        // Subir foto si fue proporcionada
        if ($request->hasFile('foto')) {
            // Borrar foto anterior si existe
            if ($paciente->foto) {
                Storage::disk('public')->delete($paciente->foto);
            }
            $validated['foto'] = $request->file('foto')->store('mascotas', 'public');
        }

        DB::transaction(function () use ($paciente, $validated, $correccion): void {
            Paciente::whereKey($paciente->getKey())->lockForUpdate()->firstOrFail();
            $paciente->update($validated);
            if ($correccion !== []) {
                $paciente->datosReserva()->updateOrCreate([], ['peso_kg' => $correccion['peso_declarado_kg']]);
            }
        });

        return back()->with('success', $validada ? 'Ficha de la mascota validada.' : "Datos de la mascota '{$paciente->nombre}' actualizados correctamente.");
    }

    /**
     * Gestión del catálogo de especies y razas.
     */
    public function catalogoEspeciesRazas(Request $request): View
    {
        /** @var Usuario $currentUser */
        $currentUser = Auth::user();
        if (! $currentUser->canAccessModule('clientes')) {
            abort(403, 'Acceso denegado.');
        }

        $especies = Especie::with(['razas' => fn ($q) => $q->withCount('pacientes')])
            ->orderBy('nombre')
            ->get();

        $canWrite = $currentUser->hasRole(['SUPER_ADMIN', 'ADMIN', 'RECEPCION']);

        return view('clientes.catalogo', [
            'especies' => $especies,
            'canWrite' => $canWrite,
        ]);
    }

    /**
     * Registra una nueva especie.
     */
    public function storeEspecie(Request $request): RedirectResponse
    {
        /** @var Usuario $currentUser */
        $currentUser = Auth::user();
        if (! $currentUser->hasRole(['SUPER_ADMIN', 'ADMIN', 'RECEPCION'])) {
            abort(403, 'No autorizado.');
        }

        $validated = $request->validate([
            'nombre' => ['required', 'string', 'max:50', 'unique:especies,nombre'],
        ], [
            'nombre.required' => 'El nombre de la especie es obligatorio.',
            'nombre.unique' => 'Esta especie ya se encuentra registrada.',
        ]);

        Especie::create([
            'nombre' => ucfirst(trim($validated['nombre'])),
        ]);

        return redirect()->route('catalogo.especies-razas')
            ->with('success', 'Especie registrada correctamente.');
    }

    /**
     * Actualiza una especie existente.
     */
    public function updateEspecie(Request $request, int $id): RedirectResponse
    {
        /** @var Usuario $currentUser */
        $currentUser = Auth::user();
        if (! $currentUser->hasRole(['SUPER_ADMIN', 'ADMIN', 'RECEPCION'])) {
            abort(403, 'No autorizado.');
        }

        $especie = Especie::findOrFail($id);

        $validated = $request->validate([
            'nombre' => ['required', 'string', 'max:50', Rule::unique('especies', 'nombre')->ignore($especie->id_especie, 'id_especie')],
        ]);

        $especie->update([
            'nombre' => ucfirst(trim($validated['nombre'])),
        ]);

        return redirect()->route('catalogo.especies-razas')
            ->with('success', 'Especie actualizada exitosamente.');
    }

    /**
     * Registra una nueva raza asociada a una especie.
     */
    public function storeRaza(Request $request): RedirectResponse
    {
        /** @var Usuario $currentUser */
        $currentUser = Auth::user();
        if (! $currentUser->hasRole(['SUPER_ADMIN', 'ADMIN', 'RECEPCION'])) {
            abort(403, 'No autorizado.');
        }

        $validated = $request->validate([
            'id_especie' => ['required', 'integer', 'exists:especies,id_especie'],
            'nombre' => ['required', 'string', 'max:50'],
        ], [
            'id_especie.required' => 'Debe seleccionar una especie.',
            'nombre.required' => 'El nombre de la raza es obligatorio.',
        ]);

        Raza::create([
            'id_especie' => $validated['id_especie'],
            'nombre' => ucfirst(trim($validated['nombre'])),
        ]);

        return redirect()->route('catalogo.especies-razas')
            ->with('success', 'Raza registrada correctamente.');
    }

    /**
     * Actualiza una raza.
     */
    public function updateRaza(Request $request, int $id): RedirectResponse
    {
        /** @var Usuario $currentUser */
        $currentUser = Auth::user();
        if (! $currentUser->hasRole(['SUPER_ADMIN', 'ADMIN', 'RECEPCION'])) {
            abort(403, 'No autorizado.');
        }

        $raza = Raza::findOrFail($id);

        $validated = $request->validate([
            'id_especie' => ['required', 'integer', 'exists:especies,id_especie'],
            'nombre' => ['required', 'string', 'max:50'],
        ]);

        $raza->update([
            'id_especie' => $validated['id_especie'],
            'nombre' => ucfirst(trim($validated['nombre'])),
        ]);

        return redirect()->route('catalogo.especies-razas')
            ->with('success', 'Raza actualizada correctamente.');
    }

    /**
     * Retorna las razas de una especie en formato JSON para selects dependientes.
     */
    public function getRazasByEspecie(int $idEspecie): JsonResponse
    {
        $razas = Raza::where('id_especie', $idEspecie)
            ->orderBy('nombre')
            ->get(['id_raza', 'nombre']);

        return response()->json($razas);
    }
}
