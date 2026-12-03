<?php

namespace App\Modulos\AdministracionSeguridad\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modulos\AdministracionSeguridad\Http\Resources\CargoResource;
use App\Modulos\AdministracionSeguridad\Models\Cargo;
use App\Modulos\CajaPagos\Services\ControlCaja;
use App\Modulos\CajaPagos\Services\DescuentoManual;
use App\Modulos\CajaPagos\Services\Moneda;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\ValidationException;

class CargoController extends Controller
{
    /**
     * Lista de cargos con sus relaciones principales.
     */
    public function index(): AnonymousResourceCollection
    {
        $cargo = Cargo::with('cuenta', 'tratamiento')
            ->orderByDesc('id_cargo')
            ->paginate(15);

        return CargoResource::collection($cargo);
    }

    /**
     * Detalle de un registro.
     */
    public function show(Cargo $cargo): CargoResource
    {
        $cargo->load('cuenta', 'tratamiento', 'aplicacionesPago');

        return new CargoResource($cargo);
    }

    /**
     * Registra un nuevo registro.
     */
    public function store(Request $request): CargoResource
    {
        $validated = $request->validate([
            'id_cuenta' => ['required', 'integer', 'exists:cuentas,id_cuenta'],
            'id_tratamiento' => ['nullable', 'integer', 'exists:tratamientos,id_tratamiento'],
            'fecha_hora' => ['nullable', 'date'],
            'concepto' => ['nullable', 'string', 'max:255'],
            'monto' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:99999999.99'],
            'descuento' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:99999999.99'],
            'estado' => ['nullable', 'string', 'max:20'],
            'observaciones' => ['nullable', 'string'],
        ]);

        $this->validarDescuento($request, $validated, new Cargo);
        $cargo = Cargo::create($validated);

        return new CargoResource($cargo);
    }

    /**
     * Actualiza un registro existente.
     */
    public function update(Request $request, Cargo $cargo): CargoResource
    {
        $validated = $request->validate([
            'id_cuenta' => ['sometimes', 'integer', 'exists:cuentas,id_cuenta'],
            'id_tratamiento' => ['nullable', 'integer', 'exists:tratamientos,id_tratamiento'],
            'fecha_hora' => ['nullable', 'date'],
            'concepto' => ['nullable', 'string', 'max:255'],
            'monto' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:99999999.99'],
            'descuento' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:99999999.99'],
            'estado' => ['nullable', 'string', 'max:20'],
            'observaciones' => ['nullable', 'string'],
        ]);

        $cargo = app(ControlCaja::class)->ejecutar(function () use ($request, $validated, $cargo) {
            $actual = Cargo::whereKey($cargo->getKey())->lockForUpdate()->firstOrFail();
            $this->validarDescuento($request, $validated, $actual);
            $actual->update($validated);

            return $actual;
        });

        return new CargoResource($cargo);
    }

    /**
     * Elimina un registro.
     */
    public function destroy(Cargo $cargo): JsonResponse
    {
        $cargo->delete();

        return response()->json(['message' => 'Cargo eliminado']);
    }

    private function validarDescuento(Request $request, array $cambios, Cargo $cargo): void
    {
        if (! array_key_exists('monto', $cambios) && ! array_key_exists('descuento', $cambios)) {
            return;
        }

        $datos = $cambios + $cargo->getAttributes();
        $descuento = Moneda::centavos($datos['descuento'] ?? 0);
        if ($descuento !== Moneda::centavos($cargo->descuento ?? 0)) {
            DescuentoManual::autorizar($request->user());
        }
        if ($descuento > Moneda::centavos($datos['monto'] ?? 0)) {
            throw ValidationException::withMessages(['descuento' => 'El descuento no puede superar el importe del cargo.']);
        }
    }
}
