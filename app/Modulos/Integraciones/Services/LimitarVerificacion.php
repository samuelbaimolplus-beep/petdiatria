<?php

namespace App\Modulos\Integraciones\Services;

use Illuminate\Support\Facades\DB;

class LimitarVerificacion
{
    /**
     * @param  array<string, int>  $limites
     */
    public function consumir(string $operacion, array $limites, int $espera = 0): bool
    {
        $ahora = now();
        $vence = $ahora->copy()->addHour();
        $consumos = [];

        ksort($limites);

        foreach ($limites as $dimension => $maximo) {
            $clave = hash_hmac('sha256', $operacion.':'.$dimension, config('app.key'));
            $consulta = DB::table('n8n_limites_verificacion')->where('clave', $clave);
            DB::table('n8n_limites_verificacion')->insertOrIgnore([
                'clave' => $clave,
                'solicitudes' => 0,
                'vence_en' => $vence,
            ]);

            $registro = $consulta->lockForUpdate()->first();
            $vigente = $ahora->lt($registro->vence_en);
            $solicitudes = $vigente ? $registro->solicitudes : 0;

            if ($solicitudes >= $maximo || ($registro->ultima_solicitud
                && $ahora->copy()->subSeconds($espera)->lt($registro->ultima_solicitud))) {
                return false;
            }

            $consumos[$clave] = [
                'solicitudes' => $solicitudes + 1,
                'vence_en' => $vigente ? $registro->vence_en : $vence,
                'ultima_solicitud' => $ahora,
            ];
        }

        foreach ($consumos as $clave => $consumo) {
            DB::table('n8n_limites_verificacion')->where('clave', $clave)->update($consumo);
        }

        return true;
    }
}
