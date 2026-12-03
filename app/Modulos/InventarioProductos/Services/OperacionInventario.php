<?php

namespace App\Modulos\InventarioProductos\Services;

use App\Modulos\AdministracionSeguridad\Models\Usuario;
use App\Modulos\CajaPagos\Services\Moneda;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class OperacionInventario
{
    public function ejecutar(string $tipo, array $datos, callable $guardar): array
    {
        $clave = $datos['clave_operacion'] ?? request()->header('Idempotency-Key') ?? (string) Str::uuid();
        Validator::make(['clave_operacion' => $clave], ['clave_operacion' => ['required', 'uuid']])->validate();
        unset($datos['clave_operacion']);
        $huella = hash('sha256', json_encode([$tipo, $this->ordenar($datos)]));
        try {
            return DB::transaction(function () use ($tipo, $clave, $huella, $guardar) {
                Usuario::whereKey(Auth::id())->lockForUpdate()->firstOrFail();
                $previa = DB::table('operaciones_inventario')->where('clave', $clave)->first();
                if ($previa) {
                    if ((int) $previa->id_usuario !== (int) Auth::id() || $previa->tipo !== $tipo || ! hash_equals($previa->huella, $huella)) {
                        throw ValidationException::withMessages(['clave_operacion' => 'La clave ya se utilizó con otra operación o datos.']);
                    }

                    return json_decode($previa->resultado, true, 512, JSON_THROW_ON_ERROR);
                }
                $id = DB::table('operaciones_inventario')->insertGetId(['clave' => $clave, 'id_usuario' => Auth::id(), 'tipo' => $tipo, 'huella' => $huella, 'fecha_hora' => now()], 'id_operacion');
                $resultado = $guardar($id);
                DB::table('operaciones_inventario')->where('id_operacion', $id)->update(['resultado' => json_encode($resultado)]);

                return $resultado;
            }, 3);
        } catch (QueryException $e) {
            $previa = DB::table('operaciones_inventario')->where('clave', $clave)->first();
            if (! $previa) {
                throw $e;
            }
            if ((int) $previa->id_usuario === (int) Auth::id() && $previa->tipo === $tipo && hash_equals($previa->huella, $huella)) {
                return json_decode($previa->resultado, true, 512, JSON_THROW_ON_ERROR);
            }
            throw ValidationException::withMessages(['clave_operacion' => 'La clave corresponde a otra operación o usuario.']);
        }
    }

    private function ordenar(array $datos): array
    {
        if (! array_is_list($datos)) {
            ksort($datos);
        }
        foreach ($datos as $clave => &$valor) {
            if (is_array($valor)) {
                $valor = $this->ordenar($valor);
            } elseif (is_string($clave) && is_numeric($valor)) {
                if (in_array($clave, ['cantidad', 'stock_inicial', 'stock_minimo', 'precio_compra', 'precio_venta', 'precio_unitario', 'precio_base', 'descuento', 'descuento_general'], true)) {
                    $valor = Moneda::decimal(Moneda::centavos($valor));
                } elseif (str_starts_with($clave, 'id_')) {
                    $valor = (int) $valor;
                }
            }
        }

        return $datos;
    }
}
