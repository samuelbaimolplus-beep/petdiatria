<?php

namespace App\Modulos\Integraciones\Services;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class EntregasTelegramN8n
{
    public function reclamar(string $tabla, string $id, Builder $autorizadas): array
    {
        return DB::transaction(function () use ($tabla, $id, $autorizadas): array {
            // Si se perdió la confirmación del transporte, un nuevo envío podría duplicar el mensaje.
            DB::table($tabla)->where('estado', 'RECLAMADO')->where('reclamado_en', '<=', now()->subMinutes(15))
                ->update(['estado' => 'INCIERTO', 'updated_at' => now()]);

            $entregas = (clone $autorizadas)->where("$tabla.estado", 'PENDIENTE')->where("$tabla.disponible_en", '<=', now())
                ->orderBy("$tabla.$id")->limit(10)->lockForUpdate()
                ->get(["$tabla.$id as id_entrega", 'canal.canal_id', "$tabla.texto"]);
            $reclamo = (string) Str::uuid();

            DB::table($tabla)->whereIn($id, $entregas->pluck('id_entrega'))->update([
                'estado' => 'RECLAMADO', 'reclamo' => $reclamo, 'reclamado_en' => now(),
                'intentos' => DB::raw('intentos + 1'), 'updated_at' => now(),
            ]);

            return $entregas->map(fn ($e) => [
                'id_entrega' => $e->id_entrega, 'reclamo' => $reclamo,
                'chat_id' => substr($e->canal_id, strlen('telegram:')), 'texto' => $e->texto,
            ])->all();
        }, 3);
    }

    public function resultado(string $tabla, string $columna, int $id, string $reclamo, string $resultado, int $espera): void
    {
        DB::transaction(function () use ($tabla, $columna, $id, $reclamo, $resultado, $espera): void {
            $consulta = DB::table($tabla)->where($columna, $id)->where('reclamo', $reclamo);
            $entrega = $consulta->lockForUpdate()->first();
            if (! $entrega || ! in_array($entrega->estado, ['RECLAMADO', 'INCIERTO'], true)) {
                return;
            }

            $consulta->update([
                'estado' => $resultado === 'REINTENTAR' ? 'PENDIENTE' : $resultado,
                'disponible_en' => now()->addSeconds(max($espera, min(3600, 60 * 2 ** min(6, $entrega->intentos - 1)))),
                'updated_at' => now(),
            ]);
        }, 3);
    }
}
