<?php

namespace App\Modulos\ClientesMascotas\Http\Controllers\Web;

use App\Modulos\ClientesMascotas\Services\SelectorPacientes;
use App\Modulos\ServiciosEspeciales\Models\ServicioDomicilio;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SelectorPacientesController
{
    public function __invoke(Request $request, string $contexto, SelectorPacientes $selector): JsonResponse
    {
        $usuario = $request->user();
        abort_if($usuario->esCliente(), 403);
        abort_unless(match ($contexto) {
            'citas' => $usuario->canAccessModule('citas', 'write'),
            'disponibilidad' => $usuario->canAccessModule('citas'),
            'atenciones' => $usuario->canAccessModule('atenciones'),
            'urgencia' => $usuario->puedeRegistrarUrgencia(),
            'domicilios' => $usuario->canAccessModule('servicio_domicilio', 'write') && ServicioDomicilio::administra($usuario),
            default => false,
        }, 403);

        $datos = $request->validate(['q' => ['nullable','string','max:100'], 'pagina' => ['nullable','integer','between:1,250']]);
        $pagina = $selector->buscar(trim($datos['q'] ?? ''), $contexto === 'domicilios')
            ->simplePaginate(15, ['*'], 'pagina', $datos['pagina'] ?? 1);

        return response()->json([
            'resultados' => $pagina->getCollection()->map($selector->datos(...))->values(),
            'mas' => $pagina->hasMorePages() && $pagina->currentPage() < 250,
        ])->header('Cache-Control', 'private, no-store');
    }
}
