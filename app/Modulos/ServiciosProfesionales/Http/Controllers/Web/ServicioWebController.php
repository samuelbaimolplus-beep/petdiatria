<?php

namespace App\Modulos\ServiciosProfesionales\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Modulos\AdministracionSeguridad\Models\Usuario;
use App\Modulos\ClientesMascotas\Models\Especie;
use App\Modulos\ClientesMascotas\Models\Raza;
use App\Modulos\InventarioProductos\Services\AccesoInventario;
use App\Modulos\ServiciosProfesionales\Models\Servicio;
use App\Modulos\ServiciosProfesionales\Models\TiempoEstimado;
use App\Modulos\ServiciosProfesionales\Services\GestionServicios;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class ServicioWebController extends Controller
{
    /**
     * Catálogo general de servicios con KPIs, filtros y estados.
     */
    public function index(Request $request): View
    {
        /** @var Usuario $currentUser */
        $currentUser = Auth::user();
        if (! $currentUser->canAccessModule('servicios')) {
            abort(403, 'No tienes permisos para acceder al catálogo de servicios.');
        }

        $query = Servicio::with(['tiemposEstimados.especie'])->orderBy('nombre');

        // Búsqueda por nombre o descripción
        if ($search = $request->input('buscar', $request->input('search'))) {
            $query->where(function ($q) use ($search) {
                $q->whereLike('nombre', "%{$search}%")
                    ->orWhereLike('descripcion', "%{$search}%")
                    ->orWhereLike('observaciones', "%{$search}%");
            });
        }

        // Filtro por Categoría
        if ($categoria = $request->input('categoria')) {
            $query->where('categoria', $categoria);
        }

        // Filtro por Estado
        if ($estado = $request->input('estado')) {
            $query->where('estado', $estado);
        }

        // Filtro por Disponibilidad a Domicilio
        if ($request->has('domicilio') && $request->input('domicilio') !== '') {
            $query->where('disponible_domicilio', (bool) $request->input('domicilio'));
        }

        $servicios = $query->paginate(15)->withQueryString();

        // Categorías existentes para filtro
        $categorias = Servicio::whereNotNull('categoria')
            ->distinct()
            ->pluck('categoria')
            ->sort()
            ->values();

        // KPIs
        $totalServicios = Servicio::count();
        $serviciosVeterinarios = Servicio::where('categoria', 'VETERINARIA')->count();
        $serviciosEstetica = Servicio::where('categoria', 'ESTETICA')->count();
        $disponiblesDomicilio = Servicio::where('disponible_domicilio', true)->count();

        return view('servicios.index', compact(
            'servicios',
            'categorias',
            'totalServicios',
            'serviciosVeterinarios',
            'serviciosEstetica',
            'disponiblesDomicilio'
        ));
    }

    /**
     * Formulario de creación de servicio.
     */
    public function create(): View
    {
        AccesoInventario::admin('servicios');
        /** @var Usuario $currentUser */
        $currentUser = Auth::user();
        if (! $currentUser->canAccessModule('servicios')) {
            abort(403, 'No tienes permisos para acceder al catálogo de servicios.');
        }

        $especies = Especie::orderBy('nombre')->get();

        return view('servicios.create', compact('especies'));
    }

    /**
     * Almacena un nuevo servicio en el catálogo.
     */
    public function store(Request $request): RedirectResponse
    {
        $s = app(GestionServicios::class)->guardar($request->all());

        return redirect()->route('servicios.edit', $s->id_servicio)->with('success', 'Servicio guardado.');
    }

    /**
     * Formulario de edición de servicio y configuración de tiempos estimados por especie/peso/raza.
     */
    public function edit(Servicio $servicio): View
    {
        /** @var Usuario $currentUser */
        $currentUser = Auth::user();
        if (! $currentUser->canAccessModule('servicios')) {
            abort(403, 'No tienes permisos para acceder al catálogo de servicios.');
        }

        $servicio->load(['tiemposEstimados.especie', 'tiemposEstimados.ajustesTiempoRaza.raza']);
        $especies = Especie::with('razas')->get();

        return view('servicios.edit', compact('servicio', 'especies'));
    }

    /**
     * Actualiza los datos generales de un servicio.
     */
    public function update(Request $request, Servicio $servicio): RedirectResponse
    {
        $s = app(GestionServicios::class)->guardar($request->all(), $servicio);

        return redirect()->route('servicios.edit', $s->id_servicio)->with('success', 'Servicio guardado.');
    }

    /**
     * Switch rápido de activación / desactivación.
     */
    public function toggleEstado(Servicio $servicio): RedirectResponse
    {
        app(GestionServicios::class)->guardar(['estado' => $servicio->estado === 'ACTIVO' ? 'INACTIVO' : 'ACTIVO'], $servicio);

        return back()->with('success', 'Estado del servicio actualizado.');
    }

    /**
     * Agrega una regla de duración estimada para el servicio según especie y rango de peso.
     */
    public function guardarTarifa(Request $request, Servicio $servicio, Especie $especie): RedirectResponse
    {
        \App\Modulos\InventarioProductos\Services\AccesoInventario::admin('servicios');
        $datos = $request->validate(['precio' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:99999999.99']]);
        $clave = ['id_servicio' => $servicio->getKey(), 'id_especie' => $especie->getKey()];
        $tabla = \Illuminate\Support\Facades\DB::table('tarifas_servicio_especie');
        if (isset($datos['precio'])) {
            $tabla->upsert([$clave + ['precio' => $datos['precio']]], array_keys($clave), ['precio']);
        } else {
            $tabla->where($clave)->delete();
        }

        return back()->with('success', 'Tarifa de '.$especie->nombre.' actualizada.');
    }

    public function storeTiempoEstimado(Request $request, Servicio $servicio): RedirectResponse
    {
        app(GestionServicios::class)->regla($servicio, $request->all());

        return back()->with('success', 'Duración registrada.');
    }

    /**
     * Elimina una regla de tiempo estimado.
     */
    public function deleteTiempoEstimado(TiempoEstimado $tiempo): RedirectResponse
    {
        app(GestionServicios::class)->eliminar($tiempo);

        return back()->with('success', 'Duración retirada; citas existentes conservadas.');
    }

    public function updateTiempoEstimado(Request $request, TiempoEstimado $tiempo): RedirectResponse
    {
        app(GestionServicios::class)->regla($tiempo->servicio, $request->all(), $tiempo);

        return back()->with('success', 'Duración actualizada.');
    }
}
