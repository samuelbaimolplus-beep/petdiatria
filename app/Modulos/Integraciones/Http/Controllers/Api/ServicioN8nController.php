<?php

namespace App\Modulos\Integraciones\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modulos\ServiciosProfesionales\Models\Servicio;
use Illuminate\Http\JsonResponse;

class ServicioN8nController extends Controller
{
    public function index(): JsonResponse
    {
        $servicios = Servicio::query()
            ->where('estado', 'ACTIVO')
            ->select([
                'id_servicio',
                'nombre',
                'categoria',
                'descripcion',
                'precio_base',
                'disponible_domicilio',
            ])
            ->orderBy('categoria')
            ->orderBy('nombre')
            ->get();

        return response()->json([
            'servicios' => $servicios,
        ]);
    }
}
