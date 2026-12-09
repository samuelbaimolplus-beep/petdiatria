<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Modulos\AdministracionSeguridad\Models\Usuario;
use App\Modulos\AgendaAtencion\Models\Cita;
use App\Modulos\ClientesMascotas\Models\Paciente;
use App\Modulos\ClientesMascotas\Models\Propietario;
use App\Modulos\InventarioProductos\Models\Producto;
use App\Modulos\ServiciosProfesionales\Models\Profesional;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class BuscadorWebController extends Controller
{
    /**
     * Búsqueda global en clientes, mascotas y citas.
     */
    public function buscar(Request $request): JsonResponse
    {
        /** @var Usuario $currentUser */
        $currentUser = Auth::user();
        $termino = trim($request->validate(['q' => 'nullable|string|max:1200'])['q'] ?? '');

        if (strlen($termino) < 2) {
            return response()->json(['clientes' => [], 'mascotas' => [], 'citas' => [], 'profesionales' => [], 'productos' => []]);
        }

        $resultados = [];

        // SEC: Buscar Clientes solo si el usuario tiene permiso al módulo
        if ($currentUser->canAccessModule('clientes')) {
            $clientes = Propietario::with('persona')
                ->whereHas('persona', function ($q) use ($termino) {
                    $q->whereLike('nombre', "%{$termino}%")
                        ->orWhereLike('apellido1', "%{$termino}%")
                        ->orWhereLike('apellido2', "%{$termino}%")
                        ->orWhereLike('documento', "%{$termino}%");
                })
                ->limit(5)
                ->get()
                ->map(function ($prop) {
                    $p = $prop->persona;

                    return [
                        'id' => $prop->id_persona,
                        'nombre' => trim("{$p->nombre} {$p->apellido1} {$p->apellido2}"),
                        'documento' => $p->documento ? substr($p->documento, 0, 3).'****' : null,
                        'telefono' => $p->telefono ? substr($p->telefono, 0, 3).'****' : null,
                        'url' => route('clientes.show', $prop->id_persona),
                    ];
                });
        } else {
            $clientes = collect();
        }
        $resultados['clientes'] = $clientes;

        // SEC-21: Buscar Mascotas / Pacientes solo si tiene acceso a clientes o historial clínico
        $canClientes = $currentUser->canAccessModule('clientes');
        $canHistorial = $currentUser->canAccessModule('historial_clinico');

        if ($canClientes || $canHistorial) {
            $mascotas = Paciente::with(['raza.especie', 'especieSinRaza', 'propietario.persona'])
                ->where(function ($q) use ($termino) {
                    $q->whereLike('nombre', "%{$termino}%")
                        ->orWhereLike('microchip', "%{$termino}%")
                        ->orWhereHas('raza', function ($qr) use ($termino) {
                            $qr->whereLike('nombre', "%{$termino}%");
                        });
                })
                ->limit(5)
                ->get()
                ->map(function ($pac) use ($canClientes, $canHistorial) {
                    $persona = $pac->propietario?->persona;
                    $url = $canClientes
                        ? route('mascotas.show', $pac->id_paciente)
                        : route('historial.show', $pac->id_paciente);

                    return [
                        'id' => $pac->id_paciente,
                        'nombre' => $pac->nombre,
                        'especie' => $pac->especie?->nombre ?? 'S/D',
                        'raza' => $pac->raza?->nombre ?? 'Raza sin determinar',
                        'propietario' => $persona ? trim("{$persona->nombre} {$persona->apellido1}") : 'Sin propietario',
                        'estado' => $pac->estado,
                        'foto' => $pac->foto ? asset('storage/'.$pac->foto) : null,
                        'url' => $url,
                        'historial_url' => $canHistorial ? route('historial.show', $pac->id_paciente) : null,
                        'vacunas_url' => $canClientes ? route('mascotas.carnet.pdf', $pac->id_paciente) : null,
                    ];
                });
        } else {
            $mascotas = collect();
        }
        $resultados['mascotas'] = $mascotas;

        // Buscar Citas (por fecha o nombre de paciente)
        if ($currentUser->canAccessModule('citas')) {
            $citas = Cita::with(['paciente.propietario.persona', 'profesional.persona'])
                ->where(function ($q) use ($termino) {
                    $q->whereHas('paciente', function ($qp) use ($termino) {
                        $qp->whereLike('nombre', "%{$termino}%");
                    })
                        ->orWhereHas('paciente.propietario.persona', function ($qpr) use ($termino) {
                            $qpr->whereLike('nombre', "%{$termino}%")
                                ->orWhereLike('apellido1', "%{$termino}%");
                        });
                })
                ->orderBy('fecha_hora_inicio', 'desc')
                ->limit(5)
                ->get()
                ->map(function ($cita) {
                    return [
                        'id' => $cita->id_cita,
                        'paciente' => $cita->paciente?->nombre ?? 'N/A',
                        'fecha' => $cita->fecha_hora_inicio?->format('d/m/Y H:i'),
                        'estado' => $cita->estado,
                        'profesional' => $cita->profesional?->persona
                            ? trim("{$cita->profesional->persona->nombre} {$cita->profesional->persona->apellido1}")
                            : 'Sin asignar',
                        'url' => route('citas.index'),
                    ];
                });
            $resultados['citas'] = $citas;
        } else {
            $resultados['citas'] = [];
        }

        $extra = [];
        if ($request->boolean('ampliado')) {
            $extra['profesionales'] = $currentUser->canAccessModule('profesionales')
                ? Profesional::with('persona')->whereHas('persona', fn ($q) => $q->whereLike('nombre', "%{$termino}%")->orWhereLike('apellido1', "%{$termino}%"))
                    ->limit(5)->get()->map(fn ($profesional) => [
                        'nombre' => trim($profesional->persona->nombre.' '.$profesional->persona->apellido1),
                        'url' => route('profesionales.show', $profesional->getKey()),
                    ])->all() : [];
            $puedeInventario = $currentUser->canAccessModule('inventario');
            $puedePetshop = $currentUser->canAccessModule('petshop');
            $catalogos = array_merge($puedeInventario ? ['MEDICO', 'AMBOS'] : [], $puedePetshop ? ['PETSHOP', 'AMBOS'] : []);
            $extra['productos'] = $catalogos
                ? Producto::whereIn('uso_catalogo', $catalogos)->whereLike('nombre', "%{$termino}%")->limit(5)->get()
                    ->map(fn ($producto) => [
                        'nombre' => $producto->nombre,
                        'url' => route($puedeInventario && $producto->uso_catalogo !== 'PETSHOP' ? 'inventario.productos.show' : 'petshop.productos.show', $producto->getKey()),
                    ])->all() : [];
        }

        return response()->json([
            'query' => $termino,
            'total' => count($clientes) + count($mascotas) + count($citas),
            'clientes' => $clientes,
            'mascotas' => $mascotas,
            'citas' => $citas,
        ] + $extra);
    }
}
